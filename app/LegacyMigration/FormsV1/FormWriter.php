<?php

namespace App\LegacyMigration\FormsV1;

use App\LegacyMigration\Exceptions\MissingReferenceData;
use App\LegacyMigration\LegacyRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menulis satu Form terbit lewat query builder (ADR 0020 butir 2: tanpa Action, event, atau Model::create()).
 */
final class FormWriter
{
    public const DESCRIPTION = 'Dibangkitkan dari SIMPAS v1 untuk data hasil migrasi.';

    /**
     * BR-FE-11/12 — created_at dan required_since semua field = $at, jangkar waktu pengajuan v1 tertua.
     *
     * @param  list<array{type: string, label: string, required: bool}>  $fields
     * @return array{form: int, access: int, fields: list<int>}
     */
    public function form(string $title, string $type, array $fields, CarbonImmutable $at): array
    {
        $formId = DB::table('forms')->insertGetId([
            'title' => $title,
            'description' => self::DESCRIPTION,
            'form_type_id' => self::referenceId('form_types', $type),
            'is_active' => true,
            'published_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        $fieldIds = [];
        foreach ($fields as $index => $field) {
            $fieldIds[] = DB::table('form_fields')->insertGetId([
                'form_id' => $formId,
                'label' => $field['label'],
                'is_required' => $field['required'],
                'required_since' => $field['required'] ? $at : null,
                'field_type_id' => self::referenceId('field_types', $field['type']),
                'order' => $index + 1,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        return ['form' => $formId, 'access' => $this->grant($formId, $at), 'fields' => $fieldIds];
    }

    public static function referenceId(string $table, string $name): int
    {
        $row = DB::table($table)->where('name', $name)->orderBy('id')->first(['id']);

        return $row === null
            ? throw MissingReferenceData::for($table, "'{$name}'")
            : LegacyRow::of($table, $row)->id();
    }

    /** ADR 0013 — akses untuk Institusi berlaku ke seluruh pohon organisasi di bawahnya. */
    private function grant(int $formId, CarbonImmutable $at): int
    {
        $institutions = DB::table('organizations')->where('type', 'institution')->pluck('id');
        if ($institutions->count() !== 1) {
            throw MissingReferenceData::for('organizations', 'institusi');
        }

        return DB::table('form_access_controls')->insertGetId([
            'form_id' => $formId,
            'organization_id' => LegacyRow::of('organizations', (object) ['id' => $institutions->first()])->id(),
            'permission' => 'submissions.create',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}
