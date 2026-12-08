<?php

use App\Support\LibrarySlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $pages = DB::table('pages')->select('id', 'name', 'slug')->orderBy('id')->get();
        [$withSlugs, $withoutSlugs] = $pages->partition(fn ($page) => trim($page->slug) !== '');

        $assigned = [];
        foreach ($withSlugs->concat($withoutSlugs) as $page) {
            $existingSlug = trim($page->slug);
            $base = LibrarySlug::fromName($existingSlug === '' ? $page->name : $existingSlug);
            $slug = LibrarySlug::available($base, fn ($candidate) => isset($assigned[$candidate]));
            if ($page->slug !== $slug) {
                DB::table('pages')->where('id', $page->id)->update(['slug' => $slug]);
            }
            $assigned[$slug] = true;
        }

        Schema::table('pages', function (Blueprint $table) {
            // The ASCII column also fits MyISAM's index size on legacy databases.
            $table->string('slug')->charset('ascii')->collation('ascii_bin')->change();
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropUnique(['slug']);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->string('slug')->charset('utf8mb4')->collation('utf8mb4_unicode_ci')->change();
        });
    }
};
