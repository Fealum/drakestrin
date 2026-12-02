<?php

namespace App\Http\Controllers;

use App\Models\Board\Post;
use App\Models\Dictionary\Word;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IndexController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $canCreateFirstCharacter = $user
            && ! $user->characters()->exists()
            && $this->permissionService->allowsOwn('createcharacter', $user, $user->id, $user);

        $word = Word::with('translations.wordType')
            ->where('language_id', 2)
            ->inRandomOrder()
            ->first();

        $news = Post::where('thread_id', 2108)
            ->with('elements.message')
            ->orderByDesc('time')
            ->first();

        return view('index', [
            'news' => $news,
            'canCreateFirstCharacter' => $canCreateFirstCharacter,
            'word' => $word,
        ]);
    }
}
