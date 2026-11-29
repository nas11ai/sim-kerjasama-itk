<?php

namespace App\LegacyMigration\Submissions;

use App\States\Submission\Approved;
use App\States\Submission\Draft;
use App\States\Submission\NeedsRevision;
use App\States\Submission\Rejected;
use App\States\Submission\Resubmitted;
use App\States\Submission\Submitted;
use App\States\Submission\UnderReview;

/**
 * Tabel status desain §6.4 (keputusan builder 8). Kombinasi di luar tabel mengembalikan null: dilaporkan, tidak ditebak.
 */
final class V1Status
{
    private const WAITING = 'Menunggu Persetujuan';

    private const REVISING = 'Sedang Direvisi';

    private const REVISED = 'Telah Direvisi';

    private const APPROVED = 'Disetujui';

    private const REJECTED = 'Ditolak';

    /**
     * @return array{status: string, is_submitted: bool, derived: bool}|null derived = bendera is_submitted v1 dikoreksi
     */
    public static function of(?string $v1Status, bool $isSubmitted, bool $evaluated): ?array
    {
        // Keputusan admin menang atas bendera is_submitted (6 baris Disetujui di dump).
        if ($v1Status === self::APPROVED) {
            return self::result(Approved::$name, true, !$isSubmitted);
        }
        if ($v1Status === self::WAITING && !$isSubmitted) {
            return self::result(Draft::$name, false, false);
        }
        if (!$isSubmitted) {
            return null;
        }

        $state = match ($v1Status) {
            self::WAITING => $evaluated ? UnderReview::$name : Submitted::$name,
            self::REVISING => NeedsRevision::$name,
            self::REVISED => Resubmitted::$name,
            self::REJECTED => Rejected::$name,
            default => null,
        };

        return $state === null ? null : self::result($state, true, false);
    }

    /**
     * @return array{status: string, is_submitted: bool, derived: bool}
     */
    private static function result(string $status, bool $isSubmitted, bool $derived): array
    {
        return ['status' => $status, 'is_submitted' => $isSubmitted, 'derived' => $derived];
    }
}
