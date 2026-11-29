<?php

namespace App\LegacyMigration\Steps;

use App\LegacyMigration\ArchivedRows;
use App\LegacyMigration\MigrationContext;
use App\LegacyMigration\Outputs\Mappers\ArticleMapper;
use App\LegacyMigration\Outputs\Mappers\BookMapper;
use App\LegacyMigration\Outputs\Mappers\IntellectualPropertyMapper;
use App\LegacyMigration\Outputs\Mappers\MeetingMapper;
use App\LegacyMigration\Outputs\Mappers\PksMapper;
use App\LegacyMigration\Outputs\Mappers\PrototypeMapper;
use App\LegacyMigration\Outputs\Mappers\PublicationMapper;
use App\LegacyMigration\Outputs\OutputMapper;
use App\LegacyMigration\Outputs\OutputTableImport;
use App\LegacyMigration\Outputs\OutputWriter;
use App\LegacyMigration\Step;
use App\LegacyMigration\Submissions\MigratedSubmissions;

/**
 * Luaran terealisasi v1 (publikasi, artikel, pertemuan, buku, PKS, HKI, prototipe) menjadi research_outputs beserta
 * file buktinya (BR-RO-04). Isian wajib v2 tanpa kolom sumber dibiarkan kosong, bukan ditebak.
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
        $journalTypes = $this->typeNames($context, 'journal_types');
        $ipTypes = $this->typeNames($context, 'intellectual_property_types');
        // Jenis pertemuan dan prototipe hanya diarsip: tidak dipetakan ke isian v2 (keputusan builder 3).
        ArchivedRows::read($context, 'meeting_types');
        ArchivedRows::read($context, 'prototype_types');
        $writer = new OutputWriter($context);
        foreach ($this->mappers($journalTypes, $ipTypes) as $mapper) {
            (new OutputTableImport($context, $mapper, $submissions, $writer))->run();
        }
    }

    /**
     * @param  array<int, string>  $journalTypes  id journal_types v1 => nama
     * @param  array<int, string>  $ipTypes  id intellectual_property_types v1 => nama
     * @return list<OutputMapper>
     */
    public function mappers(array $journalTypes = [], array $ipTypes = []): array
    {
        return [
            new PublicationMapper($journalTypes), new ArticleMapper, new MeetingMapper, new BookMapper, new PksMapper,
            new IntellectualPropertyMapper($ipTypes), new PrototypeMapper,
        ];
    }

    /**
     * @return array<int, string> id => nama yang sudah di-trim
     */
    private function typeNames(MigrationContext $context, string $table): array
    {
        $names = [];
        foreach (ArchivedRows::read($context, $table) as $type) {
            $names[$type->id()] = trim($type->nullableString('nama') ?? '');
        }

        return $names;
    }
}
