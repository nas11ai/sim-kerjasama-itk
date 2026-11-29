<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Keputusan pemilik P1 — batas skema tanpa entri pemilik diturunkan dari dump saat migrasi, bukan disalin ke berkas,
 * supaya dump hari pindah (skema atau pengajuan baru) tidak menghentikan langkah `skema` di hari itu.
 */
final class DerivedSchemeLimits
{
    /** v1 tidak menyimpan durasi skema. */
    public const DURATION_MONTHS = 12;

    /** @var array{submissions: array<int, array{max_budget: int, max_members: int}>, categoryMembers: array<int, int>, typeBudgets: array<int, int>}|null */
    private ?array $evidence = null;

    /**
     * Bukti v1 baru dibaca saat skema pertama membutuhkannya: skema yang semuanya berbatas pemilik tidak membaca
     * pengajuan maupun kategori sama sekali.
     *
     * @param  list<LegacyRow>  $schemes  baris skema v1 sesudah berkas aturan
     */
    public function __construct(private readonly MigrationContext $context, private readonly array $schemes) {}

    /**
     * Skema nonaktif tanpa bukti mendapat batas minimum (ia tidak menerima pengajuan baru); skema aktif tanpa bukti
     * tidak ditebak.
     *
     * @return array{max_budget: int, max_members: int, duration_months: int}|null null untuk skema aktif tanpa bukti
     */
    public function for(LegacyRow $scheme): ?array
    {
        $this->evidence ??= $this->read();
        $budget = $this->budgetOf($scheme);
        $members = $this->membersOf($scheme);
        if ($budget === null || $members === null) {
            return null;
        }

        return ['max_budget' => $budget, 'max_members' => $members, 'duration_months' => self::DURATION_MONTHS];
    }

    /**
     * Dana terbesar yang pernah diajukan, jadi BudgetLimitGuard tidak mengunci pengajuan hasil migrasi mana pun;
     * skema aktif tanpa pengajuan memakai plafon terbesar jenis pengajuannya.
     */
    private function budgetOf(LegacyRow $scheme): ?int
    {
        $own = $this->evidence['submissions'][$scheme->id()]['max_budget'] ?? null;
        if ($own !== null || !$scheme->bool('is_active')) {
            return $own ?? 1;
        }
        $type = $scheme->nullableInt('submission_type_id');

        return $type === null ? null : $this->evidence['typeBudgets'][$type] ?? null;
    }

    /**
     * `jumlah_anggota` kategori v1 terbaru (di v1 tidak menghitung ketua, sama dengan research_members v2), selain
     * itu anggota terbanyak pengajuannya.
     */
    private function membersOf(LegacyRow $scheme): ?int
    {
        $members = $this->evidence['categoryMembers'][$scheme->id()] ?? $this->evidence['submissions'][$scheme->id()]['max_members'] ?? null;

        return $members ?? ($scheme->bool('is_active') ? null : 1);
    }

    /**
     * @return array{submissions: array<int, array{max_budget: int, max_members: int}>, categoryMembers: array<int, int>, typeBudgets: array<int, int>}
     */
    private function read(): array
    {
        $submissions = SubmissionLimits::bySchemeId($this->context);

        $typeBudgets = [];
        foreach ($this->schemes as $scheme) {
            $type = $scheme->nullableInt('submission_type_id');
            $budget = $submissions[$scheme->id()]['max_budget'] ?? null;
            if ($type !== null && $budget !== null) {
                $typeBudgets[$type] = max($typeBudgets[$type] ?? 0, $budget);
            }
        }

        return ['submissions' => $submissions, 'categoryMembers' => CategoryMemberLimits::bySchemeId($this->context), 'typeBudgets' => $typeBudgets];
    }
}
