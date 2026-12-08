<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Slug changes and their redirects must commit in the same transaction.
        DB::statement('ALTER TABLE `pages` ENGINE=InnoDB');

        Schema::create('encyclopedia_slug_redirects', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->string('slug')->charset('ascii')->collation('ascii_bin')->primary();
            $table->integer('page_id');
            $table->foreign('page_id')->references('id')->on('pages')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encyclopedia_slug_redirects');

        DB::statement('ALTER TABLE `pages` ENGINE=MyISAM');
    }
};
