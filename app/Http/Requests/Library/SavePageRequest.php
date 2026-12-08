<?php

namespace App\Http\Requests\Library;

use App\Data\Library\PageData;
use App\Models\Library\Page;
use App\Repositories\Library\PageRepository;
use App\Support\LibrarySlug;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SavePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $page = $this->route('page');

        if ($this->isUpdate()) {
            return $user?->can('update', $page) ?? false;
        }

        return $user && $user->can('create', Page::class)
            && ($page === null || $user->can('view', $page));
    }

    public function rules(PageRepository $pages): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/\A'.LibrarySlug::PATTERN.'\z/'],
            'text' => ['present', 'nullable', 'string'],
            'sort' => ['nullable', 'integer', 'between:-2147483648,2147483647'],
        ];

        if ($this->isUpdate()) {
            $rules['keep_redirect'] = ['sometimes', 'boolean'];
            $rules['parent'] = ['bail', 'required', 'integer', 'min:0', function (string $attribute, mixed $value, Closure $fail) use ($pages) {
                if (! $pages->canMoveUnder($this->route('page'), (int) $value)) {
                    $fail('Wähle eine gültige übergeordnete Seite außerhalb der eigenen Unterseiten.');
                }
            }];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['slug.regex' => 'Verwende Kleinbuchstaben (a–z) und Ziffern. Wörter kannst Du mit Bindestrichen trennen.'];
    }

    public function toData(?Page $page): PageData
    {
        return new PageData(
            name: $this->validated('name'),
            title: $this->validated('title'),
            text: $this->validated('text') ?? '',
            sort: $this->filled('sort') ? (int) $this->validated('sort') : null,
            parentId: $this->isUpdate() ? (int) $this->validated('parent') : ($page?->id ?? 0),
            slug: $this->validated('slug'),
            keepRedirect: (bool) $this->validated('keep_redirect', true),
        );
    }

    private function isUpdate(): bool
    {
        return $this->routeIs('library.update');
    }
}
