<?php

namespace App\Http\Controllers;

use App\Data\Library\PageTree;
use App\Http\Requests\Library\MovePageRequest;
use App\Http\Requests\Library\SavePageRequest;
use App\Models\Library\Page;
use App\Repositories\Library\PageRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class LibraryController extends Controller
{
    public function index(Request $request, PageRepository $pages): View
    {
        return view('library.index', ['tree' => $pages->tree($request->user())]);
    }

    public function view(Request $request, PageRepository $pages, string $book, ?string $article = null): Response|RedirectResponse
    {
        $tree = $pages->tree($request->user());
        $page = $pages->findByPath($tree, $book, $article);
        abort_if($page === null, 404);
        $this->authorizeVisiblePage($tree, $page);

        if ($page->libraryParameters() !== ['book' => $book, 'article' => $article]) {
            return $this->redirectToPage($tree, $page);
        }

        // Breadcrumbs take the resolved page instead of the two URL segments.
        $request->route()->setParameter('book', $page);
        $request->route()->forgetParameter('article');

        $draft = ! $tree->isPublished($page);
        if (! $draft) {
            $this->setLocation($page);
        }

        return response()->view('library.page', [
            'page' => $page,
            'tree' => $tree,
            'draft' => $draft,
        ], headers: $draft ? ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store'] : []);
    }

    public function createBook(Request $request, PageRepository $pages): View
    {
        return $this->createForm($request, $pages);
    }

    public function create(Request $request, Page $page, PageRepository $pages): View
    {
        $this->authorize('view', $page);

        return $this->createForm($request, $pages, $page);
    }

    private function createForm(Request $request, PageRepository $pages, ?Page $page = null): View
    {
        $this->authorize('create', Page::class);
        $name = $request->old('name');

        return view('library.create', [
            'page' => $page,
            'suggestedSlug' => is_string($name) && trim($name) !== '' ? $pages->suggestSlug($name) : '',
        ]);
    }

    public function suggestSlug(Request $request, PageRepository $pages): JsonResponse
    {
        $this->authorize('create', Page::class);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        return response()->json(['slug' => $pages->suggestSlug($data['name'])], headers: ['Cache-Control' => 'no-store']);
    }

    public function store(SavePageRequest $request, PageRepository $pages, ?Page $page = null): RedirectResponse
    {
        $created = $pages->create($request->toData($page), $request->user());

        return redirect()->to($created->libraryUrl());
    }

    public function edit(Request $request, Page $page, PageRepository $pages): View
    {
        $this->authorize('update', $page);

        return view('library.edit', ['page' => $page, 'tree' => $pages->tree($request->user())]);
    }

    public function update(SavePageRequest $request, Page $page, PageRepository $pages): RedirectResponse
    {
        $updated = $pages->update($page, $request->toData($page));

        return redirect()->to($updated->libraryUrl());
    }

    public function reorder(MovePageRequest $request, Page $page, PageRepository $pages): RedirectResponse
    {
        $before = $request->validated('before');
        $neighbor = (int) ($before ?? $request->validated('after'));
        $parent = $pages->reorder($page, $request->user(), $neighbor, before: $before !== null);
        $parameters = ['reihenfolge' => 1];

        return ($parent
            ? to_route('library.view', $parent->libraryParameters() + $parameters)
            : to_route('library.index', $parameters))
            ->withFragment('reihenfolge-'.$page->id);
    }

    public function delete(Page $page): View
    {
        $this->authorize('delete', $page);

        return view('library.delete', ['page' => $page, 'hasChildren' => $page->children()->exists()]);
    }

    public function destroy(Page $page, PageRepository $pages): RedirectResponse
    {
        $this->authorize('delete', $page);
        $pages->delete($page);

        return to_route('library.index');
    }

    public function legacyView(Request $request, Page $page, PageRepository $pages): RedirectResponse
    {
        $tree = $pages->tree($request->user());
        $page = $tree->find($page->id);
        abort_if($page === null, 404);
        $this->authorizeVisiblePage($tree, $page);

        return $this->redirectToPage($tree, $page);
    }

    private function authorizeVisiblePage(PageTree $tree, Page $page): void
    {
        $this->authorize('view', $page);
        abort_unless($tree->isVisible($page), 404);
    }

    private function redirectToPage(PageTree $tree, Page $page): RedirectResponse
    {
        return redirect()->to($page->libraryUrl(), 301, $tree->isPublished($page)
            ? []
            : ['Cache-Control' => 'private, no-store']);
    }
}
