<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('economy_calendar_state', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->string('status')->default('inactive');
            $table->bigInteger('cutoff')->nullable();
        });
        DB::table('economy_calendar_state')->insert(['id' => 1, 'status' => 'inactive']);
        Schema::create('company_site_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_site_id');
            $table->date('effective_date');
            $table->unsignedTinyInteger('start_hour');
            $table->bigInteger('created_at');
            $table->unique(['company_site_id', 'effective_date']);
        });
        Schema::table('labour_actives', function (Blueprint $table) {
            $table->boolean('uses_work_calendar')->default(false);
            $table->bigInteger('waiting_since')->nullable();
        });
        Schema::table('production_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('required_work_seconds')->nullable();
            $table->unsignedBigInteger('worked_seconds')->default(0);
            $table->bigInteger('progress_at')->nullable();
            $table->bigInteger('recorded_at')->nullable();
            $table->index(['company_site_id', 'recorded_at', 'id']);
        });
        Schema::create('company_site_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('company_site_id');
            $table->unsignedBigInteger('worker_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('kind');
            $table->string('operation_key')->unique();
            $table->bigInteger('effective_at');
            $table->bigInteger('recorded_at');
            $table->json('data');
            $table->index(['company_site_id', 'recorded_at', 'id']);
        });
        Schema::create('company_payroll_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_site_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('amount');
            $table->bigInteger('paid_at');
            $table->index(['company_site_id', 'paid_at']);
        });
        Schema::create('company_payroll_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('worker_id');
            $table->string('worker_name');
            $table->unsignedInteger('periods');
            $table->unsignedBigInteger('amount');
            $table->bigInteger('covered_from');
            $table->bigInteger('covered_until');
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        throw new LogicException('Site operations contain economic history; restore a compatible backup instead.');
    }
};
