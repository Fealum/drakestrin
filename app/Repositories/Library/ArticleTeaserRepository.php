<?php

namespace App\Repositories\Library;

use App\Data\Library\ArticleTeaser;
use Illuminate\Support\Str;

class ArticleTeaserRepository
{
    private const BOOK_SLUG = 'kompendium';

    private const MIN_ARTICLE_LENGTH = 200;
    private const TEASER_LENGTH = 165;

    public function __construct(private PageRepository $pages) {}

    public function random(): ?ArticleTeaser
    {
        $articles = $this->pages->tree(auth()->user())->publishedDescendants(self::BOOK_SLUG);
        foreach ($articles->shuffle() as $article) {
            $text = Str::squish(html_entity_decode(strip_tags($article->textFormatted), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (Str::length($text) > self::MIN_ARTICLE_LENGTH) {
                return new ArticleTeaser($article, Str::limit($text, self::TEASER_LENGTH, '…', preserveWords: true));
            }
        }

        return null;
    }
}
