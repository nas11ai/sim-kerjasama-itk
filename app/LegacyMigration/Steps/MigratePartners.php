<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ChunkedCopy;
use App\LegacyMigration\ColumnText;
use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\RuleSkip;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;
use Carbon\CarbonImmutable;

/**
 * Mitra pengajuan v1 menjadi submission_partners (BR-SM-21). Jabatan, alamat, dan telepon tidak punya kolom sendiri,
 * jadi masuk ke description sebagai baris berlabel (hanya yang terisi). Mitra tanpa nama dilaporkan dan dilewati.
 */
final class MigratePartners implements Step
{
    public const NAME = 'mitra';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        $text = new ColumnText($context, self::NAME);
        (new ChunkedCopy($context, self::NAME))->run('submission_partners', 'submission_partners', fn (LegacyRow $original): ?array => $this->row($context, $submissions, $text, $original));
    }

    /**
     * @return array{form_submission_id: int, institution_name: string, contact_person: string|null, description: string|null, created_at: CarbonImmutable|null, updated_at: CarbonImmutable|null}|null
     */
    private function row(MigrationContext $context, MigratedSubmissions $submissions, ColumnText $text, LegacyRow $original): ?array
    {
        if (RuleSkip::applies($context, self::NAME, $original)) {
            return null;
        }
        $row = $context->rules->apply($original);
        $submission = $submissions->find($row->int('submission_id'));
        if ($submission === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::OrphanReference, 'submission_partners', $row->id(), 'pengajuan tidak dimigrasikan, baris dilewati'));

            return null;
        }
        $name = $this->text($row, 'nama_mitra');
        if ($name === null) {
            $context->report->add(new Finding(self::NAME, FindingCode::InvalidValue, 'submission_partners', $row->id(), 'nama_mitra kosong'));

            return null;
        }
        $contact = $this->text($row, 'cp_mitra');

        return [
            'form_submission_id' => $submission, 'institution_name' => $text->fit($row, 'submission_partners.institution_name', $name),
            'contact_person' => $contact === null ? null : $text->fit($row, 'submission_partners.contact_person', $contact),
            'description' => $this->description($row),
            'created_at' => $row->utcDateTime('created_at'), 'updated_at' => $row->utcDateTime('updated_at'),
        ];
    }

    private function description(LegacyRow $row): ?string
    {
        $lines = [];
        foreach (['Jabatan' => 'jabatan_mitra', 'Alamat' => 'alamat_mitra', 'Telepon' => 'telp_mitra'] as $label => $column) {
            $value = $this->text($row, $column);
            $value === null || $lines[] = "{$label}: {$value}";
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    private function text(LegacyRow $row, string $column): ?string
    {
        $value = trim($row->nullableString($column) ?? '');

        return $value === '' ? null : $value;
    }
}
