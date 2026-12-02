<?php

namespace App\Repositories\User;

use App\Models\Encyclopedia\Page;
use App\Models\Territory\Territory;
use App\Services\PermissionService;
use Illuminate\Support\Collection;

class CharacterBackgroundRepository
{
    public function __construct(private PermissionService $permissions) {}

    public function people(bool $forCreation = false): array
    {
        $people = config('character_backgrounds.people');
        if ($forCreation) {
            unset($people['orks']);
        }

        return $people;
    }

    public function choices(bool $forCreation = false): array
    {
        $people = $this->people($forCreation);
        $provinceTexts = config('character_backgrounds.provinces');
        $articleIds = collect($people)->pluck(1)->merge(collect($provinceTexts)->pluck(0))->push(4, 42)->filter();
        $articles = Page::query()->whereKey($articleIds->unique()->values()->all())->get()->keyBy('id');

        return [
            'people' => collect($people)->map(function (array $item) use ($articles) {
                [$name, $articleId, $description] = $item;

                return [
                    'name' => $name,
                    'description' => $description,
                    'url' => $this->articleUrl($articles, $articleId, 4, includeStub: true),
                ];
            }),
            'provinces' => Territory::query()->provinces()->orderBy('name')->get(['id', 'name'])
                ->mapWithKeys(function (Territory $province) use ($articles, $provinceTexts) {
                    [$articleId, $description] = $provinceTexts[$province->id] ?? [
                        null,
                        "Die Provinz {$province->name} gehört zum Kaiserreich. Im Kompendium erfährst Du mehr über die Provinzen und ihre Gliederung.",
                    ];

                    return [$province->id => [
                        'name' => $province->name,
                        'description' => $description,
                        'url' => $this->articleUrl($articles, $articleId, 42),
                    ]];
                }),
        ];
    }

    private function articleUrl(Collection $articles, ?int $articleId, int $overviewId, bool $includeStub = false): string
    {
        $article = $articles->get($articleId);
        if (! $article || (! $includeStub && ! $article->hasArticleText()) || ! $this->permissions->allows('show', $article)) {
            $article = $articles->get($overviewId);
        }

        return $article && $this->permissions->allows('show', $article)
            ? route('encyclopedia.view', $article)
            : route('encyclopedia');
    }
}
