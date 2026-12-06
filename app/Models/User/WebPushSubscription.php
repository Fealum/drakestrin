<?php

namespace App\Models\User;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebPushSubscription extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'endpoint_hash', 'endpoint', 'public_key', 'auth_token', 'thread_replies', 'private_messages',
    ];

    protected $hidden = ['endpoint_hash', 'endpoint', 'public_key', 'auth_token'];

    protected $casts = [
        'user_id' => 'integer',
        'endpoint' => 'encrypted',
        'public_key' => 'encrypted',
        'auth_token' => 'encrypted',
        'thread_replies' => 'boolean',
        'private_messages' => 'boolean',
    ];

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
