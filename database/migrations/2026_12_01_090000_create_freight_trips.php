<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('freight_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_site_id')->nullable()->constrained('company_sites')->nullOnDelete();
            $table->unsignedBigInteger('worker_id');
            $table->string('worker_name');
            $table->string('status');
            $table->boolean('wait_for_return_cargo');
            $table->index(['worker_id', 'status']);
        });

        Schema::create('freight_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('freight_trip_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('origin_site_id')->nullable()->constrained('company_sites')->nullOnDelete();
            $table->foreignId('destination_site_id')->nullable()->constrained('company_sites')->nullOnDelete();
            $table->bigInteger('departed_at');
            $table->bigInteger('due_at');
            $table->bigInteger('arrived_at')->nullable();
            $table->index(['arrived_at', 'due_at', 'id']);
            $table->unique(['freight_trip_id', 'position']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Freight trips contain economic history; restore a compatible backup instead.');
    }
};
