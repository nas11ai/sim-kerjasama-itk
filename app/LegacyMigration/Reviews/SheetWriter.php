<?php

namespace App\LegacyMigration\Reviews;

use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menulis lembar terkirim satu kursi lewat query builder (ADR 0020 butir 2): satu penugasan wajib per Form, satu lembar
 * per versi yang dijawab (versi lama menjadi riwayat, BR-REV-19), dan jawabannya. Kohortnya dicatat untuk pakuan.
 */
final class SheetWriter
{
    private const BATCH = 500;

    /** Status lembar terkirim, sama dengan yang ditulis SubmitEvaluationForm. */
    public const SUBMITTED = 'submitted';

    /** @var list<array{review_form_response_id: int, review_form_field_id: int, value: string, created_at: CarbonImmutable, updated_at: CarbonImmutable}> */
    private array $answers = [];

    private int $written = 0;

    /**
     * @param  array<int, int>  $forms  id versi => id Form Evaluasi
     */
    private function __construct(
        public readonly CohortPins $pins,
        private readonly array $forms,
    ) {}

    public static function load(): self
    {
        $forms = [];
        foreach (DB::table('review_evaluation_form_versions')->get(['id', 'review_evaluation_form_id']) as $raw) {
            $version = LegacyRow::of('review_evaluation_form_versions', $raw);
            $forms[$version->id()] = $version->int('review_evaluation_form_id');
        }

        return new self(new CohortPins, $forms);
    }

    /**
     * @param  array<int, array{number: int, first: CarbonImmutable, last: CarbonImmutable, values: array<int, string>}>  $byVersion
     * @param  array{period: ?int, step: ?int}  $cohort  periode dan langkah pengajuan yang dinilai
     */
    public function write(int $seatId, CarbonImmutable $assignedAt, array $byVersion, array $cohort): void
    {
        $byForm = [];
        foreach ($byVersion as $version => $group) {
            $byForm[$this->forms[$version]][$version] = $group;
        }
        foreach ($byForm as $form => $groups) {
            $assignment = DB::table('reviewer_form_assignments')->insertGetId([
                'submission_reviewer_id' => $seatId, 'review_evaluation_form_id' => $form, 'is_required' => true,
                'assigned_at' => $assignedAt, 'due_date' => null, 'is_active' => true, 'created_at' => $assignedAt, 'updated_at' => $assignedAt,
            ]);
            foreach (ResponseGroups::split($groups) as $sheet) {
                $this->sheet($assignment, $sheet, $groups[$sheet['version']]['values']);
                if ($cohort['period'] !== null && $cohort['step'] !== null) {
                    $this->pins->add(new Cohort($cohort['period'], $cohort['step'], $form), $sheet['version'], $groups[$sheet['version']]['number'], $sheet['created']);
                }
            }
        }
    }

    /**
     * Sisa jawaban ditulis; mengembalikan jumlah jawaban yang ditulis sejak awal.
     */
    public function flush(): int
    {
        foreach (array_chunk($this->answers, self::BATCH) as $chunk) {
            DB::table('review_form_field_responses')->insert($chunk);
        }
        $this->written += count($this->answers);
        $this->answers = [];

        return $this->written;
    }

    /**
     * @param  array{version: int, created: CarbonImmutable, submitted: CarbonImmutable, superseded: ?CarbonImmutable}  $sheet
     * @param  array<int, string>  $values  id field => nilai
     */
    private function sheet(int $assignment, array $sheet, array $values): void
    {
        $response = DB::table('review_form_responses')->insertGetId([
            'reviewer_form_assignment_id' => $assignment, 'review_evaluation_form_version_id' => $sheet['version'], 'status' => self::SUBMITTED,
            'submitted_at' => $sheet['submitted'], 'locked_at' => null, 'final_notes' => null, 'superseded_at' => $sheet['superseded'],
            'created_at' => $sheet['created'], 'updated_at' => $sheet['submitted'],
        ]);
        foreach ($values as $field => $value) {
            $this->answers[] = ['review_form_response_id' => $response, 'review_form_field_id' => $field, 'value' => $value, 'created_at' => $sheet['submitted'], 'updated_at' => $sheet['submitted']];
        }
        if (count($this->answers) >= self::BATCH) {
            $this->flush();
        }
    }
}
