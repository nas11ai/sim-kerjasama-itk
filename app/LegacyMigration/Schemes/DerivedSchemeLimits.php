<?php

namespace App\LegacyMigration\Schemes;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;

/**
 * Batas skema yang diturunkan dari dump v1 bila pemilik tidak mengisinya (keputusan pemilik P1, 2026-11-29).
 * Diturunkan saat migrasi, bukan disalin ke berkas, supaya dump hari pindah (skema baru, pengajuan baru) tidak
 * membuat langkah `skema` berhenti di hari itu.
 *
 *   max_members      `jumlah_anggota` kategori v1 terbaru yang memuat skema (di v1 tidak menghitung ketua, sama
 *                    dengan research_members v2), selain itu anggota terbanyak pengajuannya
 *   max_budget       dana terbesar yang pernah diajukan di skema itu, sehingga tidak ada pengajuan hasil migrasi
 *                    yang terkunci BudgetLimitGuard; skema aktif tanpa pengajuan memakai plafon terbesar jenisnya
 *   duration_months  12: v1 tidak menyimpan durasi
 *
 * Skema nonaktif tanpa bukti apa pun mendapat batas minimum (ia tidak menerima pengajuan baru); skema aktif tanpa
 * bukti tidak diberi tebakan: null, dan langkah berhenti menyebut id-nya.
 */
final class DerivedSchemeLimits
{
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
     * @return array{max_budget: int, max_members: int, duration_months: int}|null null untuk skema aktif tanpa bukti
     */
    public function for(LegacyRow $scheme): ?array
    {
        $this->evidence ??= $this->read();
        $active = $scheme->bool('is_active');
        $own = $this->evidence['submissions'][$scheme->id()] ?? null;
        $type = $scheme->nullableInt('submission_type_id');

        $budget = $own['max_budget'] ?? ($active ? ($type === null ? null : $this->evidence['typeBudgets'][$type] ?? null) : 1);
        $members = $this->evidence['categoryMembers'][$scheme->id()] ?? $own['max_members'] ?? ($active ? null : 1);
        if ($budget === null || $members === null) {
            return null;
        }

        return ['max_budget' => $budget, 'max_members' => $members, 'duration_months' => self::DURATION_MONTHS];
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

        return ['submissions' => $submissions, 'categoryMembers' => self::categoryMembers($this->context), 'typeBudgets' => $typeBudgets];
    }

    /**
     * Kategori dengan id terbesar dianggap terbaru: id v1 bertambah menurut waktu pembuatan.
     *
     * @return array<int, int>
     */
    private static function categoryMembers(MigrationContext $context): array
    {
        $caps = [];
        // Baris yang dilewati berkas aturan dilaporkan langkah periode (pengarsip tabel ini); di sini diam.
        foreach ($context->source->table('submission_categories')->orderBy('id')->get() as $raw) {
            $original = LegacyRow::of('submission_categories', $raw);
            if ($context->rules->skipReason($original->table(), $original->id()) !== null) {
                continue;
            }
            $category = $context->rules->apply($original);
            $members = $category->nullableInt('jumlah_anggota');
            if ($members !== null && $members > 0) {
                $caps[$category->id()] = $members;
            }
        }

        $latest = [];
        foreach ($context->source->table('scheme_submission_categories')->orderBy('id')->get() as $raw) {
            $link = LegacyRow::of('scheme_submission_categories', $raw);
            if ($context->rules->skipReason($link->table(), $link->id()) !== null) {
                continue;
            }
            $scheme = $link->nullableInt('scheme_id');
            $category = $link->nullableInt('submission_category_id');
            if ($scheme === null || $category === null || !isset($caps[$category])) {
                continue;
            }
            $latest[$scheme] = max($latest[$scheme] ?? 0, $category);
        }

        return array_map(static fn (int $category): int => $caps[$category], $latest);
    }
}
