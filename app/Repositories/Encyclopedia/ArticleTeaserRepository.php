<?php

namespace App\Repositories\Encyclopedia;

use App\Data\Encyclopedia\ArticleTeaser;
use App\Models\Encyclopedia\Page;
use App\Services\PermissionService;
use Illuminate\Support\Str;

class ArticleTeaserRepository
{
    private const MIN_ARTICLE_LENGTH = 200;
    private const TEASER_LENGTH = 165;

    public function __construct(private PermissionService $permissions) {}

    public function random(): ?ArticleTeaser
    {
        $articles = Page::query()->where('activated', 1)->inRandomOrder()->cursor();
        foreach ($articles as $article) {
            if (! $this->permissions->allows('show', $article)) {
                continue;
            }

            $text = Str::squish(html_entity_decode(strip_tags($article->textFormatted), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (Str::length($text) > self::MIN_ARTICLE_LENGTH) {
                return new ArticleTeaser($article, Str::limit($text, self::TEASER_LENGTH, '…', preserveWords: true));
            }
        }

        return null;
    }
}
