<?php

namespace Tests\Feature;

use App\Models\Library\Page;
use App\Models\Territory\Territory;
use App\Repositories\Library\ArticleTeaserRepository;
use App\Services\PermissionService;
use App\Support\PublicAsset;
use Mockery;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_guest_home_page_introduces_drachenstein(): void
    {
        $compendium = $this->makeTeaserPage('kompendium');
        $this->makeTeaserPage('homepage-article-'.bin2hex(random_bytes(5)),
            str_repeat('Drachenstein hat viele Geschichten. ', 8), $compendium);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Sali Vuz,');
        $response->assertSee('Seit 2003 schreiben wir gemeinsam an der Geschichte dieser Welt.');
        $response->assertSee('src="'.PublicAsset::url('images/wanderer.svg').'"', false);
        $response->assertSeeInOrder([
            'die spannendsten Geschichten schreibt ohnehin die Neugierde.</p>',
            'href="'.route('register').'">Teil dieser Welt werden</a>',
            'href="'.route('library.index').'">Das Kaiserreich entdecken</a>',
        ], false);
        $response->assertDontSee('Abonnierte Themen');
        $response->assertDontSee('Beiträge in den letzten 24 Stunden');
        $response->assertSee('href="https://de.wikipedia.org/wiki/Virtuelle_Nation">Mikronation</a>', false);
        $response->assertSee('name="_token" value="'.csrf_token().'">', false);
        $response->assertSee('property="og:description"', false);
        $response->assertSee('property="og:image"', false);
        $response->assertSee('"@type":"WebSite"', false);
        $response->assertSeeInOrder(['<h1 id="page-title">Sali Vuz,', '<h2 id="index-highlights-heading" class="section-heading">Aus Drachenstein</h2>', '<h3 class="visually-hidden">Eksnor</h3>'], false);
        $response->assertSee('site-navigation.js?v=', false);
        $response->assertDontSee('post-composer.js', false);
        $response->assertDontSee('alpine.min.js', false);
        $response->assertSee('id="index-article"', false);
        $teaser = $response->viewData('articleTeaser');
        $response->assertSee($teaser->page->libraryUrl(), false);
        $response->assertSeeText($teaser->page->title)->assertSeeText($teaser->text);

        $fief = $response->viewData('fief');
        $this->assertInstanceOf(Territory::class, $fief);
        $this->assertContains($fief->type, ['2', '3a', '3b', '3c']);
        $this->assertFileExists(public_path($fief->coatOfArmsPath()));
        $response->assertSee('id="index-fief"', false)
            ->assertSee('href="'.route('territory.view', $fief).'"', false)
            ->assertSee('src="'.asset($fief->coatOfArmsPath()).'"', false)
            ->assertSee($fief->capital->name)
            ->assertSee(number_format($fief->area / 1000000, 2, ',', '.'))
            ->assertSee(number_format($fief->population, 0, ',', '.'));
        if ($fief->ruler) {
            $response->assertSee($fief->rulerTitle())->assertSee($fief->ruler->name);
        }
    }

    public function test_the_article_teaser_uses_only_readable_published_descendants_of_the_compendium(): void
    {
        $prefix = 'homepage-teaser-'.bin2hex(random_bytes(5));
        $long = str_repeat('Drachenstein hat viele Geschichten. ', 8);
        $compendium = $this->makeTeaserPage('kompendium', $long);
        $chapter = $this->makeTeaserPage($prefix.'-chapter', parent: $compendium);
        $article = $this->makeTeaserPage($prefix.'-long', $long, $chapter);
        $short = $this->makeTeaserPage($prefix.'-short',
            '['.str_repeat('a', 200).'](https://example.test/'.str_repeat('b', 210).')', $chapter);
        $draft = $this->makeTeaserPage($prefix.'-draft', $long, $chapter, activated: 0);
        $this->makeTeaserPage($prefix.'-restricted', $long, $chapter);
        $lawBook = $this->makeTeaserPage($prefix.'-law-book');
        $law = $this->makeTeaserPage($prefix.'-law', $long, $lawBook);

        $readableIds = [$compendium->id, $chapter->id, $article->id, $short->id, $draft->id, $lawBook->id, $law->id];
        $permissions = Mockery::mock(PermissionService::class);
        $permissions->shouldReceive('checkAsGuest')->with('show', Mockery::type(Page::class))
            ->andReturnUsing(fn (string $ability, Page $page) => (int) in_array($page->id, $readableIds, true));
        $this->app->instance(PermissionService::class, $permissions);
        $repository = $this->app->make(ArticleTeaserRepository::class);

        $teaser = $repository->random();
        $this->assertNotNull($teaser);
        $this->assertSame($article->id, $teaser->page->id);
        $this->assertStringStartsWith('Drachenstein hat viele Geschichten.', $teaser->text);
        $this->assertStringEndsWith('…', $teaser->text);
        $this->assertLessThanOrEqual(166, mb_strlen($teaser->text));

        $compendium->update(['slug' => $prefix.'-renamed']);
        $this->assertNull($repository->random());
        $compendium->update(['slug' => 'kompendium']);
        $article->delete();
        $this->assertNull($repository->random());
    }

    private function makeTeaserPage(string $slug, string $text = '', ?Page $parent = null, int $activated = 1): Page
    {
        $page = Page::query()->create([
            'name' => $slug,
            'title' => ucfirst($slug),
            'slug' => $slug,
            'sort' => 0,
            'page_id' => $parent?->id ?? 0,
            'user_id' => 0,
            'text' => $text,
            'activated' => $activated,
        ]);
        $this->beforeApplicationDestroyed(fn () => $page->delete());

        return $page;
    }
}
