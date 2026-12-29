<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditLogger
{
    public const GENESIS_HASH = 'GENESIS';

    private const HEAD_KEY = 'audit_chain_head';

    public function record(
        User $actor,
        string $action,
        ?string $documentId,
        ?string $trackingCode,
        string $summary,
        string $deviceLabel = 'Tracely Client',
    ): AuditLog {
        $actor->loadMissing('office');

        return DB::transaction(function () use ($actor, $action, $documentId, $trackingCode, $summary, $deviceLabel): AuditLog {
            // Locking this one row makes entries queue up, so two at once can't both follow the same entry.
            DB::table('system_settings')->insertOrIgnore(['key' => self::HEAD_KEY, 'value' => self::GENESIS_HASH]);
            $prevHash = (string) DB::table('system_settings')->where('key', self::HEAD_KEY)->lockForUpdate()->value('value');

            $attributes = [
                'id' => 'aud-'.Str::orderedUuid()->toString(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->full_name,
                'actor_office_code' => $actor->office?->code ?? 'HQ',
                'action' => $action,
                'document_id' => $documentId,
                'tracking_code' => $trackingCode,
                'summary' => Str::limit($summary, 250, ''),
                'device_label' => Str::limit($deviceLabel, 115, ''),
                'occurred_at' => now()->startOfSecond(),
            ];
            $attributes['prev_hash'] = $prevHash;
            $attributes['entry_hash'] = self::computeEntryHash($prevHash, $attributes);
            DB::table('system_settings')->where('key', self::HEAD_KEY)->update(['value' => $attributes['entry_hash']]);

            return AuditLog::query()->create($attributes);
        });
    }

    /**
     * Follows the chain from the first entry to the last. An edited, removed or inserted entry breaks it.
     *
     * @return array{supported: bool, total_logs: int, chained_logs: int, valid: bool, broken_ids: array<int, string>}
     */
    public function verifyChain(): array
    {
        $brokenIds = [];
        $hash = self::GENESIS_HASH;
        $chained = 0;
        $waiting = []; // entries read before the one they follow, as two servers' clocks can differ a little

        $follow = function () use (&$brokenIds, &$hash, &$waiting): void {
            while ($row = $waiting[$hash] ?? null) {
                unset($waiting[$hash]);
                if (! hash_equals(self::computeEntryHash($hash, (array) $row), (string) $row->entry_hash)) {
                    $brokenIds[] = $row->id;
                }
                $hash = $row->entry_hash;
            }
        };
        $skipGap = function () use (&$brokenIds, &$hash, &$waiting, $follow): void {
            $next = reset($waiting);
            $brokenIds[] = $next->id; // the entry before this one is missing
            $hash = $next->prev_hash;
            $follow();
        };

        // In batches: the log grows for years, and loading it whole would crash the portal.
        foreach (DB::table('audit_logs')->whereNotNull('entry_hash')->lazyById(2000) as $row) {
            $chained++;
            if (isset($waiting[$row->prev_hash])) {
                $brokenIds[] = $row->id;

                continue;
            }
            $waiting[$row->prev_hash] = $row;
            $follow();
            if (count($waiting) > 500) {
                $skipGap();
            }
        }
        while ($waiting !== []) {
            $skipGap();
        }

        $head = (string) (DB::table('system_settings')->where('key', self::HEAD_KEY)->value('value') ?? self::GENESIS_HASH);

        return [
            'supported' => true,
            'total_logs' => AuditLog::query()->count(),
            'chained_logs' => $chained,
            'valid' => $brokenIds === [] && hash_equals($head, $hash),
            'broken_ids' => array_values(array_unique($brokenIds)),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public static function computeEntryHash(string $prevHash, array $fields): string
    {
        return hash('sha256', implode('|', [
            $prevHash,
            ...array_map(fn (string $key): string => (string) ($fields[$key] ?? ''), [
                'id', 'actor_id', 'actor_name', 'actor_office_code', 'action', 'document_id', 'tracking_code', 'summary', 'device_label',
            ]),
            Carbon::parse($fields['occurred_at'])->format('Y-m-d H:i:s'),
        ]));
    }
}
