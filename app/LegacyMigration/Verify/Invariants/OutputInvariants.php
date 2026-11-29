<?php

namespace App\LegacyMigration\Verify\Invariants;

use App\LegacyMigration\Verify\FileGaps;
use App\LegacyMigration\Verify\VerifyCheck;
use App\LegacyMigration\Verify\VerifyContext;
use App\Models\OutputTypeDefinition;
use App\Models\ResearchOutput;
use App\States\Submission\Approved;
use App\Support\ResearchOutputMetadata;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Luaran pada pengajuan hasil migrasi terhadap syarat ResearchOutputGuard: induk Approved, tipe terdaftar, jenis
 * pengajuan, isi metadata, dan file bukti.
 */
final class OutputInvariants implements VerifyCheck
{
    public const NAME = 'invarian-luaran';

    private const TABLE = 'research_outputs';

    private OutputSources $sources;

    public function name(): string
    {
        return self::NAME;
    }

    public function run(VerifyContext $c): void
    {
        $findings = new InvariantFindings($c, self::NAME);
        $this->sources = new OutputSources($c);
        $reasons = new OutputFileReasons(new FileGaps($c->source));
        $definitions = OutputTypeDefinition::query()->get()->keyBy('code');
        $outputs = ResearchOutput::query()
            ->whereHas('formSubmission', static fn (Builder $submission) => $submission->whereNotNull('legacy_id'))
            ->with(['formSubmission.scheme.submissionType', 'files:id,research_output_id']);
        foreach ($outputs->lazyById(MigratedScope::CHUNK) as $output) {
            $this->check($findings, $output, $definitions->get($output->output_type), $reasons);
        }
    }

    private function check(InvariantFindings $findings, ResearchOutput $output, ?OutputTypeDefinition $definition, OutputFileReasons $reasons): void
    {
        $submission = $output->formSubmission;
        if (!$submission->status instanceof Approved) {
            // BR-RO-01 — luaran hanya untuk pengajuan Approved.
            $findings->violation(self::TABLE, $output->id, 'BR-RO-01: induk berstatus '.MigratedScope::statusOf($submission));
        }
        if ($definition === null) {
            $findings->violation(self::TABLE, $output->id, "BR-RO-05: output_type {$output->output_type} tidak terdaftar");

            return;
        }
        $this->submissionType($findings, $output, $definition);
        $this->metadata($findings, $output, $definition);
        if ($definition->requires_files && $output->files->isEmpty()) {
            // BR-RO-04 — tipe berlampiran wajib; luaran v1 tanpa file yang bisa dipindah diterima (keputusan builder 9).
            $findings->accepted(self::TABLE, $output->id, "BR-RO-04: {$output->output_type} tanpa file bukti, {$reasons->of($output->id)}");
        }
    }

    /**
     * BR-RO-02 — tipe yang dibatasi ke satu golongan jenis pengajuan; v1 mengizinkan PKS pada Penelitian
     * (keputusan pemilik P15: diterima sebagai riwayat).
     */
    private function submissionType(InvariantFindings $findings, ResearchOutput $output, OutputTypeDefinition $definition): void
    {
        $restricted = $definition->submission_type;
        $actual = $output->formSubmission->submissionType()?->kind;
        if ($restricted === null || $restricted === $actual) {
            return;
        }
        $type = $actual?->label() ?? 'tanpa golongan';
        $findings->accepted(self::TABLE, $output->id, "BR-RO-02: {$output->output_type} hanya untuk {$restricted->label()}, pengajuan bergolongan {$type} (P15)");
    }

    /**
     * BR-RO-09 — nilai yang terisi tetapi tidak valid adalah pelanggaran; isian kosong dipilah di blankKeys().
     */
    private function metadata(InvariantFindings $findings, ResearchOutput $output, OutputTypeDefinition $definition): void
    {
        $metadata = $output->metadata ?? [];
        $keys = self::problemKeys($definition, $metadata);
        $filled = array_filter($keys, static fn (string $key): bool => !self::isBlank($metadata[$key] ?? null));
        if ($filled !== []) {
            $findings->violation(self::TABLE, $output->id, 'BR-RO-09: isian tidak valid: '.implode(', ', $keys));

            return;
        }
        $this->blankKeys($findings, $output->id, $keys);
    }

    /**
     * Keputusan builder 9: kosong diterima hanya bila kuncinya tanpa kolom sumber v1 (mapper) atau barisnya dilaporkan
     * invalid_value (keputusan builder 4); kunci terpetakan yang kosong tanpa temuan itu berarti pemetaan rusak.
     *
     * @param  list<string>  $keys
     */
    private function blankKeys(InvariantFindings $findings, int $outputId, array $keys): void
    {
        $source = $this->sources->of($outputId);
        $unsourced = array_values(array_intersect($keys, $source['unsourced']));
        $mapped = array_values(array_diff($keys, $unsourced));
        if ($unsourced !== []) {
            $findings->accepted(self::TABLE, $outputId, 'BR-RO-09: isian wajib tanpa sumber v1: '.implode(', ', $unsourced));
        }
        if ($mapped === []) {
            return;
        }
        $list = implode(', ', $mapped);
        if ($source['invalid']) {
            $findings->accepted(self::TABLE, $outputId, "BR-RO-09: nilai v1 kosong atau tidak sah, dikosongkan: {$list}");

            return;
        }
        $findings->violation(self::TABLE, $outputId, "BR-RO-09: isian wajib kosong tanpa temuan invalid_value: {$list}");
    }

    /**
     * @param  array<string, string|int|null>  $metadata
     * @return list<string> kunci metadata yang ditolak ResearchOutputMetadata
     */
    private static function problemKeys(OutputTypeDefinition $definition, array $metadata): array
    {
        try {
            ResearchOutputMetadata::validated($definition, $metadata);
        } catch (ValidationException $e) {
            return array_map(static fn (string $key): string => Str::after($key, 'metadata.'), array_keys($e->errors()));
        }

        return [];
    }

    private static function isBlank(string|int|null $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
