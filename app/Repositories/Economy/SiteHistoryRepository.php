<?php

namespace App\Repositories\Economy;

use App\Data\Economy\SiteHistoryEntry;
use App\Models\Economy\CompanySite;
use App\Models\Economy\Transfer;
use App\Support\PermissionEntityType;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SiteHistoryRepository
{
    public function workers(CompanySite $site): Collection
    {
        return DB::table('company_workers')->where('company_site_id', $site->id)->get(['id', 'name'])
            ->concat(DB::table('production_runs')->where('company_site_id', $site->id)->get(['company_worker_id AS id', 'worker_name AS name']))
            ->concat(DB::table('company_site_events')->where('company_site_id', $site->id)->whereNotNull('worker_id')
                ->selectRaw("worker_id AS id, JSON_UNQUOTE(JSON_EXTRACT(data, '$.worker')) AS name")->get())
            ->unique('id')->sortBy('name')->values();
    }

    public function paginate(CompanySite $site, string $filter = 'all', ?int $worker = null, int $perPage = 20): LengthAwarePaginator
    {
        $token = request()->query('history_snapshot');
        if ($token) {
            try {
                $snapshot = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
                throw_unless(($snapshot['site'] ?? null) === $site->id, \RuntimeException::class);
            } catch (\Throwable) {
                throw ValidationException::withMessages(['history_snapshot' => 'Bitte öffne den Verlauf erneut.']);
            }
        } else {
            $snapshot = ['site' => $site->id, 'at' => now()->timestamp,
                'events' => DB::table('company_site_events')->max('id') ?? 0,
                'runs' => DB::table('production_runs')->whereNotNull('completed_at')->max('id') ?? 0,
                'transfers' => DB::table('transfers')->max('id') ?? 0];
            $token = Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR));
        }
        $events = DB::table('company_site_events')->where('company_site_id', $site->id)
            ->where('id', '<=', $snapshot['events'])->where('recorded_at', '<=', $snapshot['at'])
            ->selectRaw("'event' AS source, id, recorded_at AS sort_at, effective_at, recorded_at, data AS payload, kind, worker_id");
        if ($worker) {
            $events->where(function ($query) use ($worker) {
                $query->where('worker_id', $worker)->orWhereExists(function ($allocation) use ($worker) {
                    $allocation->selectRaw('1')->from('company_payroll_allocations')
                        ->where('worker_id', $worker)
                        ->whereRaw("payment_id = JSON_UNQUOTE(JSON_EXTRACT(company_site_events.data, '$.payment_id'))");
                });
            });
        }
        $runs = DB::table('production_runs')->where('company_site_id', $site->id)->whereNotNull('completed_at')
            ->where('id', '<=', $snapshot['runs'])->whereRaw('COALESCE(recorded_at, completed_at) <= ?', [$snapshot['at']])
            ->when($worker, fn ($query) => $query->where('company_worker_id', $worker))
            ->selectRaw("'production' AS source, id, COALESCE(recorded_at, completed_at) AS sort_at, completed_at AS effective_at, recorded_at, JSON_OBJECT('worker', worker_name, 'task', labour_name, 'inputs', inputs, 'outputs', outputs, 'started_at', started_at, 'assignment', labour_active_id, 'state', output_state) AS payload, 'production' AS kind, company_worker_id AS worker_id");
        $transfers = Transfer::query()->involving(PermissionEntityType::COMPANY_SITE, $site->id)->toBase()
            ->where('id', '<=', $snapshot['transfers'])->whereRaw('UNIX_TIMESTAMP(created_at) <= ?', [$snapshot['at']])
            ->selectRaw("'transfer' AS source, id, UNIX_TIMESTAMP(created_at) AS sort_at, COALESCE(story_at, UNIX_TIMESTAMP(created_at)) AS effective_at, UNIX_TIMESTAMP(created_at) AS recorded_at, NULL AS payload, 'transfer' AS kind, NULL AS worker_id");
        $stockEvents = ['inventory', 'freight_dispatched', 'freight_arrived', 'freight_returned_empty'];
        $queries = match ($filter) {
            'transfers' => $worker ? [$events->whereIn('kind', $stockEvents)] : [$transfers, $events->whereIn('kind', $stockEvents)],
            'production' => [$runs],
            'personnel' => [$events->whereNotIn('kind', $stockEvents)],
            default => $worker ? [$events, $runs] : [$events, $runs, $transfers],
        };
        $query = array_shift($queries);
        foreach ($queries as $other) {
            $query->unionAll($other);
        }
        $page = DB::query()->fromSub($query, 'history')
            ->orderByDesc('sort_at')->orderByDesc('source')->orderByDesc('id')
            ->paginate($perPage)->withQueryString()->appends(['history_snapshot' => $token]);
        $transferModels = Transfer::query()->whereIn('id', $page->getCollection()->where('source', 'transfer')->pluck('id'))
            ->with(['items.item', 'sender', 'recipient', 'post.thread'])->get()->keyBy('id');
        $runRows = $page->getCollection()->where('source', 'production');
        $blockers = collect();
        if ($runRows->isNotEmpty()) {
            $range = [$runRows->min('sort_at'), $runRows->max('sort_at')];
            $blockers = DB::table('company_site_events')->where('company_site_id', $site->id)->whereBetween('recorded_at', $range)->pluck('recorded_at')
                ->merge(Transfer::query()->involving(PermissionEntityType::COMPANY_SITE, $site->id)
                    ->whereRaw('UNIX_TIMESTAMP(created_at) BETWEEN ? AND ?', $range)->selectRaw('UNIX_TIMESTAMP(created_at) AS at')->pluck('at'));
        }
        $page->setCollection($page->getCollection()->map(function ($row) use ($transferModels, $blockers) {
            $data = $row->payload ? json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR) : [];
            $labels = [
                'hired' => 'eingestellt', 'dismissed' => 'entlassen', 'assigned' => 'Auftrag erteilt',
                'stopping' => 'Auftrag wird beendet', 'ended' => 'Auftrag beendet', 'strike' => 'Arbeit wegen Streik unterbrochen',
                'resumed' => 'Arbeit wieder aufgenommen', 'waiting' => 'Wartet auf Material', 'materials_resumed' => 'Material wieder verfügbar',
                'schedule' => 'Arbeitszeit geändert', 'payroll' => 'Löhne ausgezahlt', 'inventory' => 'Inventar geändert',
                'location' => 'Ort zugeordnet',
                'freight_dispatched' => 'Frachtfahrt begonnen', 'freight_arrived' => 'Frachtfahrt angekommen',
                'freight_returned_empty' => 'Leere Rückfahrt begonnen',
            ];
            $postId = $threadId = $group = null;
            if ($row->source === 'transfer') {
                $transfer = $transferModels[$row->id];
                $data = ['story_known' => $transfer->story_at !== null, 'sender' => $transfer->sender?->name ?? 'Unbekannt', 'recipient' => $transfer->recipient?->name ?? 'Unbekannt',
                    'items' => $transfer->items->map(fn ($item) => [
                        'name' => $item->item?->name ?? 'Unbekannt',
                        'quantity' => $item->item?->stackable ? $item->item->makeunitary($item->stack) : null,
                    ])->all()];
                $postId = $transfer->post_id;
                $threadId = $transfer->post?->thread_id;
                if (! $transfer->post?->thread || ! auth()->user()?->can('view', $transfer->post->thread)) {
                    $postId = $threadId = null;
                }
                $label = 'Übergabe';
            } elseif ($row->source === 'production') {
                $label = $data['worker'].' · '.$data['task'];
                $group = hash('sha256', json_encode([$data['assignment'], $data['inputs'], $data['outputs'], $data['state']]));
                $group = $blockers->contains((int) $row->sort_at) ? null : $group.':'.$blockers->filter(fn ($at) => $at > $row->sort_at)->count();
            } else {
                $label = trim(($data['worker'] ?? '').' · '.($labels[$row->kind] ?? $row->kind), ' ·');
            }

            return new SiteHistoryEntry($row->source, $row->id, $label, (int) $row->effective_at, $row->recorded_at ? (int) $row->recorded_at : null, $data, $postId, $threadId, $group);
        }));

        return $page;
    }
}
