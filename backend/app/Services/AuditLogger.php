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
        $rows = AuditLog::query()->whereNotNull('entry_hash')->get()->keyBy('prev_hash');
        $total = AuditLog::query()->count();
        $chained = AuditLog::query()->whereNotNull('entry_hash')->count();
        $brokenIds = [];
        $hash = self::GENESIS_HASH;
        $seen = 0;

        while ($row = $rows->get($hash)) {
            $seen++;
            if (! hash_equals(self::computeEntryHash($hash, $row->getAttributes()), (string) $row->entry_hash)) {
                $brokenIds[] = (string) $row->id;
            }
            $hash = (string) $row->entry_hash;
            $rows->forget($row->prev_hash);
        }

        $head = (string) (DB::table('system_settings')->where('key', self::HEAD_KEY)->value('value') ?? self::GENESIS_HASH);
        $brokenIds = array_values(array_unique([...$brokenIds, ...$rows->pluck('id')->all()]));

        return [
            'supported' => true,
            'total_logs' => $total,
            'chained_logs' => $chained,
            'valid' => $brokenIds === [] && $seen === $chained && hash_equals($head, $hash),
            'broken_ids' => $brokenIds,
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
