<?php

namespace App\Models\User;

use App\Models\User as Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    /**
     * The storage format of the model's date columns.
     *
     * @var string
     */
    protected $dateFormat = 'U';

    const UPDATED_AT = null;

    protected $fillable = [
        'view',
        'message'
    ];

    protected $casts = [
        'sender_user_id' => 'integer',
        'recipient_user_id' => 'integer',
        'view' => 'integer',
    ];

    public function scopeInvolving(Builder $query, Account $user): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('sender_user_id', $user->id)
            ->orWhere('recipient_user_id', $user->id));
    }

    public function scopeUnreadFor(Builder $query, Account $user): Builder
    {
        return $query->where('recipient_user_id', $user->id)->where('view', 0);
    }

    public function isUnreadFor(Account $user): bool
    {
        return $this->recipient_user_id === $user->id && $this->view === 0;
    }

    public function sender()
    {
        return $this->belongsTo(Account::class, 'sender_user_id');
    }

    public function recipient()
    {
        return $this->belongsTo(Account::class, 'recipient_user_id');
    }
}
