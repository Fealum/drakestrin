<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->string('people_key', 32)->nullable();
            $table->unsignedInteger('origin_territory_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropIndex(['origin_territory_id']);
            $table->dropColumn(['people_key', 'origin_territory_id']);
        });
    }
};
