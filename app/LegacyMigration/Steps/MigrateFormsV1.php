<?php

namespace App\LegacyMigration\Steps;

use App\Enums\DeadlineType;
use App\LegacyMigration\FormsV1\FormWriter;
use App\LegacyMigration\FormsV1\PhaseWriter;
use App\LegacyMigration\FormsV1\SubmissionFormV1;
use App\LegacyMigration\FormsV1\TypeUsage;
use App\LegacyMigration\FormsV1\V1Blueprint;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\RowCount;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use Carbon\CarbonImmutable;

/**
 * Membangkitkan struktur Form v1: satu Form pengajuan dan satu tahap terbit (versi 1) per jenis
 * pengajuan v1, Form monev per siklus, dan satu Form Unggah Luaran bersama (BR-FE-28, ADR 0020).
 * `submission_types` sudah diarsipkan langkah skema; langkah ini mengarsipkan acuan monev dan file.
 */
final class MigrateFormsV1 implements Step
{
    public const NAME = 'form-v1';

    private const SUBMISSION_FORM = 'Pengajuan';

    private const MONEV_FORM = 'Monitoring Evaluasi Pengajuan';

    private const ARCHIVED = ['file_types', 'file_type_formats', 'monevs'];

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $at = $this->anchor($context);
        $usages = TypeUsage::read($context, self::NAME);
        $forms = new FormWriter;
        $output = $forms->form('Unggah Luaran (v1)', self::MONEV_FORM, [['type' => 'textarea', 'label' => 'Keterangan Luaran', 'required' => false]], $at);

        $types = 0;
        $mapped = 0;
        foreach ($context->source->table('submission_types')->orderBy('id')->get() as $raw) {
            $types++;
            $original = LegacyRow::of('submission_types', $raw);
            if (RuleSkip::applies($context, self::NAME, $original)) {
                continue;
            }
            $row = $context->rules->apply($original);
            $this->writeType($context, trim($row->string('nama')), $row->id(), [$usages[$row->id()], $output['access'], $at]);
            $mapped++;
        }

        foreach (self::ARCHIVED as $table) {
            $this->archive($context, $table);
        }
        $context->report->count(new RowCount(self::NAME, 'submission_types', $types, 'form_phases', $mapped));
    }

    /**
     * @param  array{0: TypeUsage, 1: int, 2: CarbonImmutable}  $with  pemakaian jenis, akses Form luaran, jangkar waktu
     */
    private function writeType(MigrationContext $context, string $name, int $typeId, array $with): void
    {
        [$usage, $outputAccess, $at] = $with;
        $forms = new FormWriter;
        $submission = $forms->form("Pengajuan {$name} (v1)", self::SUBMISSION_FORM, array_values(SubmissionFormV1::FIELDS), $at);
        $steps = [['access' => $submission['access'], 'phaseType' => 'Pengajuan', 'review' => true, 'kind' => DeadlineType::Submit, 'cycle' => null]];

        foreach (V1Blueprint::from($usage)->cycles() as $cycle => $fileFields) {
            $fields = array_map(static fn ($field): array => ['type' => $field->isUrl ? 'url' : 'file', 'label' => $field->label, 'required' => false], $fileFields);
            $roman = substr(DeadlineType::cycleName($cycle), strlen('Monev '));
            $monev = $forms->form("Laporan Monev {$roman} {$name} (v1)", self::MONEV_FORM, $fields, $at);
            $steps[] = ['access' => $monev['access'], 'phaseType' => 'Evaluasi Pengajuan', 'review' => true, 'kind' => DeadlineType::Submit, 'cycle' => $cycle];
        }
        $steps[] = ['access' => $outputAccess, 'phaseType' => 'Evaluasi Pengajuan', 'review' => false, 'kind' => DeadlineType::Output, 'cycle' => null];

        $phase = (new PhaseWriter)->phase("Tahap {$name} (v1)", $steps, $at);
        $context->ids->record('submission_types', $typeId, 'forms', $submission['form']);
        $context->ids->record('submission_types', $typeId, 'form_phases', $phase['phase']);
    }

    /**
     * BR-FE-11/12 — jangkar = pengajuan v1 tertua (kolom tersimpan UTC), supaya pengajuan itu melihat semua field dan
     * Judul tetap wajib baginya. Tanpa pengajuan: waktu mulai langkah.
     */
    private function anchor(MigrationContext $context): CarbonImmutable
    {
        $oldest = $context->source->table('submissions')->whereNotNull('created_at')->where('created_at', '>', '1900-01-01')->min('created_at');
        $parsed = is_string($oldest) ? LegacyRow::of('submissions', (object) ['id' => 0, 'created_at' => $oldest])->utcDateTime('created_at') : null;

        return $parsed ?? CarbonImmutable::now();
    }

    private function archive(MigrationContext $context, string $table): void
    {
        $rows = [];
        foreach ($context->source->table($table)->orderBy('id')->get() as $raw) {
            $rows[] = LegacyRow::of($table, $raw);
        }
        $context->archive->archive($table, $rows);
    }
}
