<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreMessageRequest;
use App\Models\User;
use App\Repositories\User\ConversationRepository;
use App\Services\User\MessageWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConversationController extends Controller
{
    public function index(Request $request, ConversationRepository $conversations): View
    {
        $user = $request->user();

        return view('conversation.index', [
            'conversations' => $user ? $conversations->forUser($user) : collect(),
        ]);
    }

    public function view(Request $request, User $user, ConversationRepository $conversations): View|RedirectResponse
    {
        $viewer = $request->user();
        if ($viewer->is($user)) {
            return to_route('conversation');
        }

        $messages = $conversations->between($viewer, $user);
        $conversations->markRead($viewer, $messages->modelKeys());

        return view('conversation.view', compact('messages', 'user'));
    }

    public function create(StoreMessageRequest $request, User $user, MessageWriter $messages): RedirectResponse
    {
        $messages->create($request->user(), $user, $request->toData());

        return to_route('conversation.view', $user);
    }
}
