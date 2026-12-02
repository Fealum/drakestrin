<?php

namespace App\Models\Economy;

use App\Support\FreightTripStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class FreightTrip extends Model
{
    public $timestamps = false;

    protected $fillable = ['home_site_id', 'worker_id', 'worker_name', 'status', 'wait_for_return_cargo'];

    protected $casts = ['status' => FreightTripStatus::class, 'wait_for_return_cargo' => 'boolean'];

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', FreightTripStatus::COMPLETED->value);
    }

    public function scopeInvolving(Builder $query, int $siteId): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('home_site_id', $siteId)
            ->orWhereHas('currentLeg', fn (Builder $leg) => $leg->involving($siteId)));
    }

    public function legs(): HasMany
    {
        return $this->hasMany(FreightLeg::class);
    }

    public function currentLeg(): HasOne
    {
        return $this->hasOne(FreightLeg::class)->latestOfMany('position');
    }

    public function cargo(): MorphMany
    {
        return $this->morphMany(Inventory::class, 'owner')->orderBy('id');
    }
}
