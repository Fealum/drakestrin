<?php

namespace App\Models\Library;

use App\Helpers\TextFormatter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Page extends Model
{
    use HasFactory;

    protected $fillable = [
        'sort',
        'name',
        'title',
        'slug',
        'page_id',
        'text',
        'user_id',
        'created_at',
        'activated',
    ];

    protected $dateFormat = 'U';

    const UPDATED_AT = null;

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeInDisplayOrder(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('name')->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Page::class, 'page_id')->inDisplayOrder();
    }

    public function isBook(): bool
    {
        return (int) $this->page_id === 0;
    }

    public function book(): ?self
    {
        $page = $this;
        $visited = [];

        while ($page && ! $page->isBook()) {
            if (isset($visited[$page->id])) {
                return null;
            }

            $visited[$page->id] = true;
            $page = $page->parent;
        }

        return $page;
    }

    public function libraryParameters(): array
    {
        $book = $this->book() ?? throw new \LogicException('The page is not part of a library book.');

        return ['book' => $book->slug, 'article' => $this->isBook() ? null : $this->slug];
    }

    public function libraryUrl(): string
    {
        return route('library.view', $this->libraryParameters());
    }

    public function hasPublicationText(int $minimum): bool
    {
        $text = Str::squish(html_entity_decode(strip_tags($this->textFormatted), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($text === Str::squish($this->name) || $text === Str::squish($this->title)) {
            return false;
        }

        $characters = preg_replace('/[\p{Z}\p{C}\s]+/u', '', $text) ?? '';

        return mb_strlen($characters) >= $minimum && preg_match('/[\p{L}\p{N}]/u', $characters) === 1;
    }

    public function textFormatted(): Attribute
    {
        return Attribute::make(
            get: fn ($value, $attributes) => TextFormatter::format((string) $attributes['text']),
        )->shouldCache();
    }
}
