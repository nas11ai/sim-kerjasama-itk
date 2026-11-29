<?php

namespace App\LegacyMigration\Submissions;

use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use Carbon\CarbonImmutable;

/**
 * Anggota yang lolos per pasangan (pengajuan, profil). Pasangan ganda digabung: aktif menang, lalu id terkecil
 * (kandidat datang berurutan id); yang kalah dilaporkan DuplicateRow.
 */
final class MemberWinners
{
    /** @var array<string, array{id: int, row: array<string, int|string|CarbonImmutable|null>}> */
    private array $winners = [];

    public function __construct(private readonly MigrationContext $context, private readonly string $step) {}

    /**
     * @param  array{id: int, row: array<string, int|string|CarbonImmutable|null>}  $candidate
     */
    public function add(array $candidate): void
    {
        $key = $candidate['row']['form_submission_id'].':'.$candidate['row']['user_profile_id'];
        $current = $this->winners[$key] ?? null;
        if ($current === null) {
            $this->winners[$key] = $candidate;

            return;
        }
        $replaces = $current['row']['status'] === 'inactive' && $candidate['row']['status'] === 'active';
        $loser = $replaces ? $current : $candidate;
        $this->winners[$key] = $replaces ? $candidate : $current;
        $this->context->report->add(new Finding($this->step, FindingCode::DuplicateRow, 'submission_members', $loser['id'], 'anggota ganda dalam satu pengajuan digabung'));
    }

    /**
     * @return list<array<string, int|string|CarbonImmutable|null>>
     */
    public function rows(): array
    {
        return array_values(array_map(static fn (array $winner): array => $winner['row'], $this->winners));
    }
}
