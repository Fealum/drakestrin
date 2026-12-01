<?php

namespace App\Models\Board;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Thread extends Model
{
    use HasFactory;

    public const POSTS_PER_PAGE = 20;

    public static function lastPage(int $postCount): int
    {
        return max(1, (int) ceil($postCount / self::POSTS_PER_PAGE));
    }

    protected $fillable = [
        'board_id',
        'first_post_at',
        'name',
        'post_count',
        'first_post_id',
        'last_post_id',
        'last_post_at',
        'views',
        'flags',
        'topicicon',
        'rate_points',
        'rated',
        'putoffid',
        'important',
        'pquestion',
        'ptimeout',
        'rpg',
        'shopthread',
        'altercat',
    ];

    public $timestamps = false;

    protected $casts = [
        'board_id' => 'integer',
        'first_post_at' => 'datetime',
        'post_count' => 'integer',
        'first_post_id' => 'integer',
        'last_post_id' => 'integer',
        'last_post_at' => 'datetime',
        'views' => 'integer',
        'flags' => 'boolean',
        'rate_points' => 'integer',
        'rated' => 'integer',
        'putoffid' => 'integer',
        'important' => 'boolean',
        'ptimeout' => 'datetime',
        'shopthread' => 'integer',
        'altercat' => 'integer',
    ];

    protected $dateFormat = 'U';

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)
            ->orderBy('time')
            ->orderBy('id');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(ThreadScene::class)
            ->with('location')
            ->orderBy('starts_at_post_id')
            ->orderBy('id');
    }

    public function currentScene()
    {
        return $this->hasOne(ThreadScene::class)
            ->whereNull('ended_at')
            ->latestOfMany();
    }

    public function firstPost(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function lastPost(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ThreadSubscription::class);
    }

    public function subscribers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'thread_subscriptions')
            ->withPivot(['email_frequency', 'created_at']);
    }
}
