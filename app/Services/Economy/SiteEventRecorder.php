<?php

namespace App\Services\Economy;

use App\Models\Economy\CompanySite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SiteEventRecorder
{
    public function record(CompanySite $site, string $kind, array $data, ?int $workerId = null, ?int $at = null, ?string $key = null): int
    {
        $key ??= (string) Str::uuid();
        DB::table('company_site_events')->insertOrIgnore([
            'company_id' => $site->company_id, 'company_site_id' => $site->id,
            'worker_id' => $workerId,
            'actor_user_id' => in_array($kind, ['strike', 'resumed', 'waiting', 'materials_resumed', 'ended', 'freight_arrived', 'freight_returned_empty'], true) ? null : auth()->id(),
            'kind' => $kind, 'operation_key' => $key,
            'effective_at' => $at ?? now()->timestamp, 'recorded_at' => now()->timestamp,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);

        return (int) DB::table('company_site_events')->where('operation_key', $key)->value('id');
    }
}
