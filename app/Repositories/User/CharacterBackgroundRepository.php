<?php

namespace App\Repositories\User;

use App\Data\Library\PageTree;
use App\Models\Territory\Territory;
use App\Repositories\Library\PageRepository;

class CharacterBackgroundRepository
{
    public function __construct(private PageRepository $pages) {}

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
        $tree = $this->pages->tree(auth()->user());

        return [
            'people' => collect($people)->map(function (array $item) use ($tree) {
                [$name, $articleId, $description] = $item;

                return [
                    'name' => $name,
                    'description' => $description,
                ] + $this->articleLink($tree, $articleId, 4);
            }),
            'provinces' => Territory::query()->provinces()->orderBy('name')->get(['id', 'name'])
                ->mapWithKeys(function (Territory $province) use ($tree, $provinceTexts) {
                    [$articleId, $description] = $provinceTexts[$province->id] ?? [
                        null,
                        "Die Provinz {$province->name} gehört zum Kaiserreich. Im Kompendium erfährst Du mehr über die Provinzen und ihre Gliederung.",
                    ];

                    return [$province->id => [
                        'name' => $province->name,
                        'description' => $description,
                    ] + $this->articleLink($tree, $articleId, 42)];
                }),
        ];
    }

    private function articleLink(PageTree $tree, ?int $articleId, int $overviewId): array
    {
        foreach ([$articleId, $overviewId] as $id) {
            $page = $id === null ? null : $tree->find($id);
            if ($page && $tree->isPublished($page)) {
                return ['url' => $page->libraryUrl(), 'link_label' => $page->name.' in der Bibliothek'];
            }
        }

        return ['url' => route('library.index'), 'link_label' => 'Zur Bibliothek'];
    }
}
