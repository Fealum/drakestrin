<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Notifications\CurrentPushDevice;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

class ManagePushDeviceOnAuthentication
{
    public function __construct(private CurrentPushDevice $devices, private Request $request) {}

    public function handle(Login|CurrentDeviceLogout $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User) {
            return;
        }

        if ($event instanceof CurrentDeviceLogout) {
            $this->devices->revoke($this->request, $event->user);
        } else {
            $this->devices->revokeForAccountSwitch($this->request, $event->user);
        }
    }
}
