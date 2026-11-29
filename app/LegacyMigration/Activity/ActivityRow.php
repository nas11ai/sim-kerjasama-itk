<?php

namespace App\LegacyMigration\Activity;

use App\LegacyMigration\LegacyRow;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use Carbon\CarbonImmutable;

/**
 * Satu baris log aktivitas v1 menjadi satu entri log audit v2 tanpa subjek. Hanya id, method, dan path yang dibawa:
 * IP, user agent, status, request_payload, dan response_body tidak pernah dibaca (desain §6.6).
 */
final class ActivityRow
{
    public const DESCRIPTION = 'Aktivitas SIMPAS v1 (%s)';

    /**
     * @return array{log_name: string, description: string, causer_type: string, causer_id: int, properties: string, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}
     */
    public static function of(LegacyRow $row, int $userId): array
    {
        $method = strtoupper(trim($row->nullableString('method') ?? ''));

        return [
            'log_name' => AuditTrail::LOG_NAME,
            'description' => sprintf(self::DESCRIPTION, $method),
            'causer_type' => (new User)->getMorphClass(),
            'causer_id' => $userId,
            'properties' => json_encode(['legacy_id' => $row->id(), 'method' => $method, 'path' => self::path($row->nullableString('url') ?? '')], JSON_THROW_ON_ERROR),
            'created_at' => $row->utcDateTime('created_at'),
            'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    /**
     * Path tanpa skema, host, query, dan fragmen; '/' bila kosong atau tidak terbaca.
     */
    public static function path(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }
}
