<?php

namespace App\LegacyMigration\Evaluations;

use App\LegacyMigration\LegacyRow;
use App\LegacyMigration\MigrationContext;
use Illuminate\Support\Facades\DB;

/**
 * Membaca kembali Form Evaluasi monev yang ditulis langkah evaluasi-monev-v1: per kuesioner v1 versinya, nomornya, dan
 * field Hasil Monev-nya; per (jenis, monev) Form dan versi terbarunya. Jenis dan monev kuesioner dibaca dari arsipnya.
 */
final class MonevForms
{
    /**
     * @param  array<int, array{version: int, number: int, hasil: int}>  $versions  id kuesioner v1 =>
     * @param  array<string, array{form: int, latest: int}>  $groups  "jenis:monev" => Form, id kuesioner terbaru
     */
    private function __construct(
        private readonly array $versions,
        private readonly array $groups,
    ) {}

    public static function load(MigrationContext $context): self
    {
        $forms = self::formsOfVersions();
        $versions = [];
        $groups = [];
        foreach (DB::table('legacy_records')->where('source_table', 'questionnaire_forms')->orderBy('source_id')->get(['source_id', 'payload']) as $record) {
            $questionnaire = self::payload(LegacyRow::of('legacy_records', $record));
            $entry = self::entry($context, $questionnaire->id(), $forms);
            if ($entry === null) {
                continue;
            }
            $versions[$questionnaire->id()] = $entry['version'];
            $key = self::key($questionnaire->nullableInt('submission_type_id') ?? 0, $questionnaire->nullableInt('monev_id') ?? 0);
            $latest = $groups[$key]['latest'] ?? null;
            if ($latest === null || $versions[$latest]['number'] < $entry['version']['number']) {
                $groups[$key] = ['form' => $entry['form'], 'latest' => $questionnaire->id()];
            }
        }

        return new self($versions, $groups);
    }

    /**
     * @param  array<int, array{form: int, number: int}>  $forms
     * @return array{version: array{version: int, number: int, hasil: int}, form: int}|null
     */
    private static function entry(MigrationContext $context, int $questionnaireId, array $forms): ?array
    {
        $versionId = $context->ids->find('questionnaire_forms', $questionnaireId, 'review_evaluation_form_versions');
        $hasil = $context->ids->find('questionnaire_forms', $questionnaireId, 'review_form_fields');
        if ($versionId === null || $hasil === null || !isset($forms[$versionId])) {
            return null;
        }

        return ['version' => ['version' => $versionId, 'number' => $forms[$versionId]['number'], 'hasil' => $hasil], 'form' => $forms[$versionId]['form']];
    }

    /**
     * @return array<int, array{form: int, number: int}> id versi =>
     */
    private static function formsOfVersions(): array
    {
        $forms = [];
        foreach (DB::table('review_evaluation_form_versions')->get(['id', 'review_evaluation_form_id', 'number']) as $raw) {
            $row = LegacyRow::of('review_evaluation_form_versions', $raw);
            $forms[$row->id()] = ['form' => $row->int('review_evaluation_form_id'), 'number' => $row->int('number')];
        }

        return $forms;
    }

    public function form(int $typeId, int $monevId): ?int
    {
        return $this->groups[self::key($typeId, $monevId)]['form'] ?? null;
    }

    /**
     * @return array{version: int, number: int, hasil: int}|null
     */
    public function version(int $questionnaireId): ?array
    {
        return $this->versions[$questionnaireId] ?? null;
    }

    /**
     * @return array{version: int, number: int, hasil: int}|null
     */
    public function ofVersion(int $versionId): ?array
    {
        foreach ($this->versions as $version) {
            if ($version['version'] === $versionId) {
                return $version;
            }
        }

        return null;
    }

    /**
     * @return array{version: int, number: int, hasil: int}|null
     */
    public function latest(int $typeId, int $monevId): ?array
    {
        $latest = $this->groups[self::key($typeId, $monevId)]['latest'] ?? null;

        return $latest === null ? null : $this->versions[$latest];
    }

    private static function payload(LegacyRow $record): LegacyRow
    {
        $payload = json_decode($record->string('payload'), false, flags: JSON_THROW_ON_ERROR);

        return LegacyRow::of('questionnaire_forms', is_object($payload) ? $payload : (object) ['id' => $record->int('source_id')]);
    }

    private static function key(int $typeId, int $monevId): string
    {
        return "{$typeId}:{$monevId}";
    }
}
