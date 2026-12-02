<?php

namespace App\Models\Economy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FreightLeg extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'origin_site_id', 'destination_site_id', 'departed_at', 'due_at', 'arrived_at'];

    public function origin(): BelongsTo
    {
        return $this->belongsTo(CompanySite::class, 'origin_site_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(CompanySite::class, 'destination_site_id');
    }

    public function scopeInvolving(Builder $query, int $siteId): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('origin_site_id', $siteId)->orWhere('destination_site_id', $siteId));
    }
}
