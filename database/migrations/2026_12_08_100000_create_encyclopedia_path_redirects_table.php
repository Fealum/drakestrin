<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('encyclopedia_path_redirects', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->string('book_slug')->charset('ascii')->collation('ascii_bin');
            $table->string('article_slug')->charset('ascii')->collation('ascii_bin')->default('');
            $table->primary(['book_slug', 'article_slug'], 'encyclopedia_path_redirects_primary');
            $table->integer('page_id');
            $table->foreign('page_id')->references('id')->on('pages')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encyclopedia_path_redirects');
    }
};
