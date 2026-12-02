<?php

namespace App\Support;

enum FreightTripStatus: string
{
    case TRAVELLING = 'travelling';
    case WAITING = 'waiting';
    case COMPLETED = 'completed';
}
