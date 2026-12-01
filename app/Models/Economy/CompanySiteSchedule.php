<?php

namespace App\Models\Economy;

use Illuminate\Database\Eloquent\Model;

class CompanySiteSchedule extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['start_hour' => 'integer', 'created_at' => 'integer'];
}
