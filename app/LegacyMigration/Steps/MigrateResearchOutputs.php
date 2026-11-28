<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Outputs\Mappers\ArticleMapper;
use App\LegacyMigration\Outputs\Mappers\BookMapper;
use App\LegacyMigration\Outputs\Mappers\MeetingMapper;
use App\LegacyMigration\Outputs\Mappers\PksMapper;
use App\LegacyMigration\Outputs\Mappers\PublicationMapper;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputTableImport;
use App\LegacyMigration\Outputs\OutputWriter;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;

/**
 * Luaran terealisasi v1 (publikasi, artikel, pertemuan, buku, PKS) menjadi research_outputs beserta file buktinya
 * (BR-RO-04). Isian wajib v2 tanpa kolom sumber dibiarkan kosong, bukan ditebak.
 */
final class MigrateResearchOutputs implements Step
{
    public const NAME = 'luaran';

    public function name(): string
    {
        return self::NAME;
    }

    public function run(MigrationContext $context): void
    {
        $submissions = MigratedSubmissions::load($context);
        $journalTypes = $this->journalTypes($context);
        // Jenis pertemuan hanya diarsip: tidak dipetakan ke meeting_type (keputusan builder 3).
        ArchivedRows::read($context, 'meeting_types');
        $writer = new OutputWriter($context);
        foreach ($this->mappers($journalTypes) as $mapper) {
            (new OutputTableImport($context, $mapper, $submissions, $writer))->run();
        }
    }

    /**
     * @param  array<int, string>  $journalTypes  id journal_types v1 => nama
     * @return list<OutputMapper>
     */
    public function mappers(array $journalTypes = []): array
    {
        return [new PublicationMapper($journalTypes), new ArticleMapper, new MeetingMapper, new BookMapper, new PksMapper];
    }

    /**
     * @return array<int, string>
     */
    private function journalTypes(MigrationContext $context): array
    {
        $names = [];
        foreach (ArchivedRows::read($context, 'journal_types') as $type) {
            $names[$type->id()] = trim($type->nullableString('nama') ?? '');
        }

        return $names;
    }
}
