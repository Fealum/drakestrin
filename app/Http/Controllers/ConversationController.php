<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\User\Message;
use App\Repositories\User\ConversationRepository;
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

    public function view(User $user): View
    {
        $userAId = auth()->id();
        $userBId = $user->id;

        if ($userAId === $userBId) {
            return to_route('conversation.index');
        }

        $messages = Message::where(function ($query) use ($userAId, $userBId) {
            $query->where('sender_user_id', $userAId)
                ->where('recipient_user_id', $userBId);
        })
            ->orWhere(function ($query) use ($userAId, $userBId) {
                $query->where('sender_user_id', $userBId)
                    ->where('recipient_user_id', $userAId);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        Message::whereIn('id', $messages->pluck('id'))
            ->where('recipient_user_id', $userAId)
            ->where('view', 0)
            ->update(['view' => 1]);

        return view('conversation.view', compact('messages', 'user'));
    }

    public function create(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'message' => 'required',
        ]);

        $message = new Message;

        $message->sender_user_id = auth()->id();
        $message->recipient_user_id = $user->id;
        $message->view = 0;
        $message->message = $validated['message'];

        $message->save();

        return to_route('conversation.view', ['user' => $user->id]);
    }
}
