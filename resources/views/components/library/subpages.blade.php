@props(['pages', 'tree', 'sections' => false, 'parts' => false])

<ol @class(['library-contents' => $sections])>
    @foreach ($pages as $page)
        @php($children = $tree->visibleChildren($page))
        <li @class([
            'library-'.$page->id,
            'library-part' => $sections && $parts && ! in_array($page->slug, ['vorwort', 'annex'], true),
        ])>
            @if ($sections)
                <span class="library-vignette" aria-hidden="true">
                    <x-library.page-image :page="$page" width="120" height="120">
                        <span class="library-vignette-placeholder"></span>
                    </x-library.page-image>
                </span>
            @endif
            <a href="{{ $page->libraryUrl() }}">
                {{ $page->name }}
                @unless ($tree->isPublished($page))
                    <small class="library-draft">Entwurf</small>
                @endunless
            </a>
            @if ($children->isNotEmpty())
                <x-library.subpages :pages="$children" :tree="$tree" />
            @endif
        </li>
    @endforeach
</ol>
