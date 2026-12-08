<?php

namespace Tests\Feature;

use App\Models\Library\Page;
use App\Models\User;
use App\Support\LibrarySlug;
use App\Support\PermissionEntityType;
use App\Support\PublicAsset;
use App\Support\Seo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    public function test_book_and_article_use_canonical_urls_and_legacy_id_links_redirect(): void
    {
        $book = $this->makePage('Testkompendium');
        $chapter = $this->makePage('Bevölkerung', parent: $book);
        $article = $this->makePage('Testvampire', 'Die Geschichte der Vampire.', $chapter);
        $bookPath = '/bibliothek/'.$book->slug;
        $chapterPath = $bookPath.'/'.$chapter->slug;
        $articlePath = $bookPath.'/'.$article->slug;

        $this->get('/encyclopedia')->assertStatus(301)->assertRedirect('/bibliothek');
        $this->get('/kompendium/'.$article->slug)->assertNotFound();
        $this->get('/bibliothek')->assertOk()->assertSee($bookPath, false)->assertDontSee($articlePath, false);
        $this->get($bookPath)->assertOk()->assertSee('Inhaltsverzeichnis')->assertSee($articlePath, false)
            ->assertSee('class="library-vignette"', false)
            ->assertSee('class="library-vignette-placeholder"', false);
        $this->get($chapterPath)->assertOk()->assertSee('Unterseiten')
            ->assertDontSee('class="library-vignette"', false);
        $this->get('/encyclopedia/view/'.$book->id)->assertStatus(301)->assertRedirect($bookPath);
        $this->get('/encyclopedia/view/'.$article->id)->assertStatus(301)->assertRedirect($articlePath);
        $this->get('/encyclopedia/view/2147483647')->assertNotFound();
        $this->get('/bibliothek/'.$chapter->slug.'/'.$article->slug)->assertNotFound();

        $response = $this->get($articlePath)->assertOk();
        $response->assertSee('rel="canonical" href="'.rtrim(config('app.url'), '/').$articlePath.'"', false);
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches));
        $breadcrumbs = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('BreadcrumbList', $breadcrumbs['@type']);
        $items = array_column($breadcrumbs['itemListElement'], 'item');
        $this->assertSame([config('app.name'), 'Bibliothek', $book->name, $chapter->name, $article->name], array_column($items, 'name'));
        $this->assertSame(url($chapterPath), $items[3]['@id']);
        $this->assertSame(url($articlePath), $items[4]['@id']);
    }

    public function test_books_and_chapters_share_images_assigned_by_page_id(): void
    {
        $book = $this->makePage('Bebilderter Band', 'Ein lesbarer Text.');
        $chapter = $this->makePage('Bebildertes Kapitel', 'Ein lesbarer Text.', $book);
        $originalPublicPath = public_path();
        $publicPath = sys_get_temp_dir().'/library-images-'.bin2hex(random_bytes(5));
        $bookImage = 'images/encyclopedia/thumb-'.$book->id.'.jpg';
        $chapterImage = 'img/encyclopedia/thumb-'.$chapter->id.'.svg';

        try {
            File::ensureDirectoryExists($publicPath.'/images/encyclopedia');
            File::ensureDirectoryExists($publicPath.'/img/encyclopedia');
            $legacyImage = $originalPublicPath.'/css/img/drachenstein-preview.jpg';
            File::copy($legacyImage, $publicPath.'/'.$bookImage);
            File::copy($legacyImage, $publicPath.'/images/encyclopedia/thumb-'.$chapter->id.'.jpg');
            File::put($publicPath.'/'.$chapterImage, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path d="M0 0h1v1H0z"/></svg>');
            $this->app->usePublicPath($publicPath);

            $this->get('/bibliothek')->assertOk()->assertSee('src="'.PublicAsset::url($bookImage).'"', false);
            $this->get($book->libraryUrl())->assertOk()->assertSee('src="'.PublicAsset::url($chapterImage).'"', false)
                ->assertDontSee('images/encyclopedia/thumb-'.$chapter->id.'.jpg', false);

            $chapter->update(['page_id' => 0, 'slug' => $chapter->slug.'-neu']);
            $this->get('/bibliothek')->assertOk()->assertSee('src="'.PublicAsset::url($chapterImage).'"', false);
        } finally {
            $this->app->usePublicPath($originalPublicPath);
            File::deleteDirectory($publicPath);
        }
    }

    public function test_visibility_follows_readable_rendered_text_and_shows_editable_drafts_in_place(): void
    {
        $editor = $this->makeEditor();
        $book = $this->makePage('Sprachband', 'Sprachband');
        $section = $this->makePage('Grammatik', parent: $book);
        $article = $this->makePage('Einführung', '**äöüß**', $section, $editor);
        $placeholder = $this->makePage('Platzhalter', '— — — — — —', $section);
        $bookUrl = $book->libraryUrl();
        $articleUrl = $article->libraryUrl();

        $this->get('/bibliothek')->assertOk()->assertDontSee($bookUrl, false);
        $this->get($bookUrl)->assertNotFound();
        $this->get($articleUrl)->assertNotFound();
        $this->get('/encyclopedia/view/'.$article->id)->assertNotFound();

        $this->actingAs($editor);
        $this->get('/bibliothek')->assertOk()->assertSee($bookUrl, false)->assertSee('Entwurf');
        $this->get($bookUrl)->assertOk()->assertSee($articleUrl, false)->assertDontSee($placeholder->libraryUrl(), false);
        $this->get($articleUrl)->assertOk()->assertSee('Entwurf')->assertHeader('X-Robots-Tag', 'noindex');
        $this->app['auth']->forgetGuards();

        $article->update(['text' => '[äöüßé](https://example.test/)']);
        $this->get('/bibliothek')->assertOk()->assertSee($bookUrl, false);
        $this->get($bookUrl)->assertOk()->assertSee($articleUrl, false);
        $this->get($articleUrl)->assertOk();
        $this->get($placeholder->libraryUrl())->assertNotFound();

        $permission = $this->grantPermit(0, 'show', 0, $article);
        $this->get('/bibliothek')->assertOk()->assertDontSee($bookUrl, false);
        $this->get($bookUrl)->assertNotFound();
        $this->get($articleUrl)->assertForbidden();
        DB::table('permissions')->where('id', $permission)->delete();
        Cache::forget('user_permissions:global');

        $article->update(['text' => '']);
        $this->get('/bibliothek')->assertOk()->assertDontSee($bookUrl, false);
        $this->get($bookUrl)->assertNotFound();
    }

    public function test_sitemap_lists_only_guest_visible_canonical_library_urls(): void
    {
        $editor = $this->makeEditor();
        $book = $this->makePage('Gesetzesband');
        $chapter = $this->makePage('Edikte', 'Ein lesbarer Text.', $book);
        $draft = $this->makePage('Entwurf', parent: $book, author: $editor);
        $restricted = $this->makePage('Nur intern', 'Ein interner Text.', $book);
        $this->grantPermit(0, 'show', 0, $restricted);
        $this->grantPermit($editor->id, 'show', 1, $restricted);

        $this->actingAs($editor);
        $this->get($restricted->libraryUrl())->assertOk();
        $sitemap = $this->get('/sitemap.xml')->assertOk()->streamedContent();

        $this->assertStringContainsString('<loc>'.Seo::url('library.index').'</loc>', $sitemap);
        foreach ([$book, $chapter] as $page) {
            $this->assertStringContainsString('<loc>'.Seo::url('library.view', $page->libraryParameters()).'</loc>', $sitemap);
        }
        foreach ([$draft, $restricted] as $page) {
            $this->assertStringNotContainsString(Seo::url('library.view', $page->libraryParameters()), $sitemap);
        }
        $this->assertStringNotContainsString('/encyclopedia', $sitemap);
    }

    public function test_slug_migration_uses_the_installed_page_names_and_preserves_existing_slugs(): void
    {
        $connection = DB::connection();
        $previousPrefix = $connection->getTablePrefix();
        $connection->setTablePrefix('slug_test_'.bin2hex(random_bytes(5)).'_');
        $schema = $connection->getSchemaBuilder();

        try {
            $schema->create('pages', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('slug');
            });
            DB::table('pages')->insert([
                ['id' => 16, 'name' => 'Flüsse und Küsten', 'slug' => ''],
                ['id' => 23, 'name' => 'Bestehende Adresse', 'slug' => ''],
                ['id' => 33, 'name' => 'Flüsse und Küsten', 'slug' => ''],
                ['id' => 244, 'name' => 'Anderer Seitenname', 'slug' => 'bestehende-adresse'],
            ]);

            $migration = require database_path('migrations/2026_12_06_120000_assign_encyclopedia_page_slugs.php');
            $migration->up();

            $this->assertSame([
                16 => 'fluesse-und-kuesten',
                23 => 'bestehende-adresse-2',
                33 => 'fluesse-und-kuesten-2',
                244 => 'bestehende-adresse',
            ], DB::table('pages')->orderBy('id')->pluck('slug', 'id')->all());
        } finally {
            $schema->dropIfExists('pages');
            $connection->setTablePrefix($previousPrefix);
        }
    }

    public function test_editors_can_create_books_and_promote_existing_pages_with_the_same_id(): void
    {
        $editor = $this->makeEditor();
        $name = 'Buch '.bin2hex(random_bytes(5));
        $suggestion = route('library.slug.suggest', ['name' => $name]);
        $create = route('library.book.create');
        $data = ['name' => $name, 'title' => $name, 'text' => ''];

        $this->getJson($suggestion)->assertForbidden();
        $this->get($create)->assertForbidden();
        $this->actingAs($editor);
        $this->get('/bibliothek')->assertOk()->assertSee($create, false);
        $this->get($create)->assertOk()->assertSee('js/library-slug.js?v=', false);
        $slug = $this->getJson($suggestion)->assertOk()->json('slug');
        $this->from($create)->post($create, $data + ['slug' => 'Ungültig/Slug'])->assertSessionHasErrors('slug');
        $this->post($create, $data)->assertRedirect('/bibliothek/'.$slug);

        $book = Page::query()->where('slug', $slug)->firstOrFail();
        $this->assertSame(0, $book->page_id);
        $createChild = route('library.create', $book);
        $this->get('/encyclopedia/create/'.$book->id)->assertNotFound();
        $this->post('/encyclopedia/create/'.$book->id)->assertNotFound();
        $this->get($createChild)->assertOk()->assertSee('action="'.$createChild.'"', false);
        $this->post($createChild, array_replace($data, ['text' => 'Ein lesbarer Text.']))
            ->assertRedirect('/bibliothek/'.$slug.'/'.$slug.'-2');

        $child = Page::query()->where('slug', $slug.'-2')->firstOrFail();
        $this->assertSame($book->id, $child->page_id);
        $this->get($book->libraryUrl())->assertOk()->assertSee($child->libraryUrl(), false);
        $edit = route('library.edit', $child);
        $update = route('library.update', $child);
        $this->get('/encyclopedia/edit/'.$child->id)->assertNotFound();
        $this->post('/encyclopedia/edit/'.$child->id)->assertNotFound();
        $this->get($edit)->assertOk()->assertSee('Bibliothek (eigenes Buch)');
        $this->from($edit)->patch($update, $data + ['parent' => $child->id])->assertSessionHasErrors('parent');

        $this->from(route('library.delete', $book))->delete(route('library.destroy', $book))
            ->assertSessionHasErrors('page');

        $oldUrl = $child->libraryUrl();
        $this->patch($update, array_replace($data, ['text' => 'Ein lesbarer Text.', 'parent' => 0]))
            ->assertRedirect('/bibliothek/'.$child->slug);
        $this->assertSame(0, $child->refresh()->page_id);
        $this->get($oldUrl)->assertStatus(301)->assertRedirect($child->libraryUrl());
        $this->get('/encyclopedia/view/'.$child->id)->assertStatus(301)->assertRedirect($child->libraryUrl());
        $this->get('/encyclopedia/delete/'.$child->id)->assertNotFound();
        $this->post('/encyclopedia/delete/'.$child->id)->assertNotFound();
        $this->get(route('library.delete', $child))->assertOk();
        $this->delete(route('library.destroy', $child))->assertRedirect('/bibliothek');
        $this->get($oldUrl)->assertNotFound();
    }

    public function test_repeated_renames_and_moves_redirect_published_paths_without_chains(): void
    {
        $editor = $this->makeEditor();
        $book = $this->makePage('Kompendium', author: $editor);
        $other = $this->makePage('Gesetze', author: $editor);
        $chapter = $this->makePage('Kapitel', parent: $book, author: $editor);
        $article = $this->makePage('Artikel', 'Ein lesbarer Text.', $chapter);
        $bookUrl = $book->libraryUrl();
        $original = $article->libraryUrl();
        $this->actingAs($editor);

        $this->patch(route('library.update', $book), [
            'name' => $book->name, 'title' => $book->title, 'text' => '', 'parent' => 0, 'slug' => $book->slug.'-neu',
        ])->assertRedirect('/bibliothek/'.$book->slug.'-neu');
        $book->refresh();
        $renamedPath = '/bibliothek/'.$book->slug.'/'.$article->slug;
        $this->get($bookUrl)->assertStatus(301)->assertRedirect($book->libraryUrl());
        $this->get($original)->assertStatus(301)->assertRedirect($renamedPath);
        $this->getJson(route('library.slug.suggest', ['name' => $book->name]))
            ->assertExactJson(['slug' => $book->name.'-2']);

        $this->patch(route('library.update', $chapter), [
            'name' => $chapter->name, 'title' => $chapter->title, 'text' => '', 'parent' => $other->id,
        ])->assertRedirect('/bibliothek/'.$other->slug.'/'.$chapter->slug);
        $currentPath = '/bibliothek/'.$other->slug.'/'.$article->slug;
        $this->get($original)->assertStatus(301)->assertRedirect($currentPath);
        $this->get($renamedPath)->assertStatus(301)->assertRedirect($currentPath);
        $this->get($currentPath)->assertOk();

        $this->grantPermit($editor->id, 'show', 0, $article);
        $this->get($original)->assertForbidden();
        $this->get('/encyclopedia/view/'.$article->id)->assertForbidden();
    }

    public function test_editor_can_rename_a_book_without_redirecting_its_previous_addresses(): void
    {
        $editor = $this->makeEditor();
        $book = $this->makePage('Kompendium', author: $editor);
        $article = $this->makePage('Artikel', 'Ein lesbarer Text.', $book);
        $firstBookUrl = $book->libraryUrl();
        $firstArticleUrl = $article->libraryUrl();
        $data = ['name' => $book->name, 'title' => $book->title, 'text' => '', 'parent' => 0];

        $this->actingAs($editor);
        $this->get(route('library.edit', $book))->assertOk()
            ->assertSee('type="checkbox" name="keep_redirect" value="1" checked', false)
            ->assertDontSee('Sortierungsrang');

        $this->patch(route('library.update', $book), $data + ['slug' => $book->slug.'-neu', 'keep_redirect' => '1']);
        $book->refresh();
        $previousSlug = $book->slug;
        $previousBookUrl = $book->libraryUrl();
        $previousArticleUrl = $article->refresh()->libraryUrl();

        $this->patch(route('library.update', $book), $data + ['slug' => $book->slug.'-neu', 'keep_redirect' => '0'])
            ->assertRedirect('/bibliothek/'.$book->slug.'-neu');
        $book->refresh();

        $this->get($previousBookUrl)->assertNotFound();
        $this->get($previousArticleUrl)->assertNotFound();
        $this->get($firstBookUrl)->assertStatus(301)->assertRedirect($book->libraryUrl());
        $this->get($firstArticleUrl)->assertStatus(301)->assertRedirect($article->refresh()->libraryUrl());
        $this->assertDatabaseMissing('encyclopedia_slug_redirects', ['slug' => $previousSlug]);
    }

    public function test_editors_can_reorder_visible_siblings_using_plain_forms(): void
    {
        $editor = $this->makeEditor();
        $book = $this->makePage('Band');
        $first = $this->makePage('Erstes Kapitel', 'Ein lesbarer Text.', $book, $editor);
        $hidden = $this->makePage('Unfertig', parent: $book);
        $second = $this->makePage('Zweites Kapitel', 'Ein lesbarer Text.', $book, $editor);
        $third = $this->makePage('Letztes Kapitel', 'Ein lesbarer Text.', $book);
        $hidden->update(['sort' => 1]);
        $second->update(['sort' => 2]);
        $third->update(['sort' => 2]);
        $other = $this->makePage('Anderer Band', 'Ein anderer Text.');
        $move = route('library.reorder', $second);
        $list = $book->libraryUrl().'?reihenfolge=1#reihenfolge-'.$second->id;

        $this->get($book->libraryUrl())->assertOk()->assertDontSee('Reihenfolge ändern');
        $this->post($move, ['_method' => 'PATCH', 'before' => $first->id])->assertForbidden();

        $this->actingAs($editor);
        $this->get($book->libraryUrl())->assertOk()->assertSee('Reihenfolge ändern')
            ->assertSee('action="'.$move.'"', false)->assertSee('»'.$second->name.'« nach oben verschieben')
            ->assertDontSee('heading-actions-below', false);
        $this->post($move, ['_method' => 'PATCH', 'before' => $other->id])->assertRedirect($list);
        $this->assertSame([$first->id, $hidden->id, $third->id, $second->id], $book->children()->pluck('id')->all());

        $this->post($move, ['_method' => 'PATCH', 'before' => $third->id])->assertRedirect($list);
        $this->post($move, ['_method' => 'PATCH', 'before' => $first->id])->assertRedirect($list);
        $this->post($move, ['_method' => 'PATCH', 'before' => $first->id])->assertRedirect($list);
        $this->assertSame([$second->id, $first->id, $hidden->id, $third->id], $book->children()->pluck('id')->all());
        $this->get($list)->assertOk()->assertSee('class="library-order"  open', false)
            ->assertSeeInOrder([$second->name, $first->name, $third->name]);

        $this->patch(route('library.update', $first), [
            'name' => $first->name, 'title' => 'Bearbeitet', 'parent' => $book->id, 'text' => $first->text,
        ])->assertRedirect($first->libraryUrl());
        $this->post(route('library.store', $book), [
            'name' => 'Allerletztes Kapitel', 'title' => 'Allerletztes Kapitel', 'text' => 'Ein lesbarer Text.',
        ])->assertRedirect($book->libraryUrl().'/allerletztes-kapitel');
        $this->assertSame(
            [$second->name, $first->name, $hidden->name, $third->name, 'Allerletztes Kapitel'],
            $book->children()->pluck('name')->all(),
        );
    }

    private function makePage(string $label, string $text = '', ?Page $parent = null, ?User $author = null): Page
    {
        $slug = LibrarySlug::fromName($label).'-'.bin2hex(random_bytes(5));
        $page = Page::query()->create([
            'name' => $slug,
            'title' => $label,
            'slug' => $slug,
            'sort' => 0,
            'page_id' => $parent?->id ?? 0,
            'user_id' => $author?->id ?? 0,
            'text' => $text,
            'activated' => 1,
        ]);
        $this->beforeApplicationDestroyed(fn () => $page->delete());

        return $page;
    }

    private function makeEditor(): User
    {
        $editor = User::factory()->create();
        $this->beforeApplicationDestroyed(function () use ($editor): void {
            Page::query()->where('user_id', $editor->id)->delete();
            DB::table('onlines')->where('user_id', $editor->id)->delete();
            $editor->delete();
        });
        foreach (['createencyclopedia', 'editencyclopedia', 'deleteencyclopedia'] as $name) {
            $this->grantPermit($editor->id, $name, 1);
        }

        return $editor;
    }

    private function grantPermit(int $userId, string $name, int $value, ?Page $page = null): int
    {
        $id = DB::table('permissions')->insertGetId([
            'recipient_type' => PermissionEntityType::USER->value,
            'recipient_id' => $userId,
            'subject_type' => $page ? PermissionEntityType::LIBRARY_PAGE->value : 0,
            'subject_id' => $page?->id ?? 0,
            'permit_id' => DB::table('permits')->where('name', $name)->value('id'),
            'value' => $value,
        ]);
        $cacheKey = 'user_permissions:'.($userId === 0 ? 'global' : $userId);
        Cache::forget($cacheKey);
        $this->beforeApplicationDestroyed(function () use ($id, $cacheKey): void {
            DB::table('permissions')->where('id', $id)->delete();
            Cache::forget($cacheKey);
        });

        return $id;
    }
}
