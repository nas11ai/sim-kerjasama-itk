<?php

namespace App\LegacyMigration\Outputs;

use Carbon\CarbonImmutable;

/**
 * Satu luaran v1 dalam bentuk v2: tipe, metadata berkunci lengkap spesifikasi tipe, dan kolom v1 yang bermasalah.
 */
final readonly class MappedOutput
{
    /**
     * @param  array<string, string|int|null>  $metadata
     * @param  array<string, string>  $invalid  kolom v1 yang dikosongkan => sebabnya
     * @param  list<string>  $derived  kolom v1 yang diturunkan
     */
    public function __construct(
        public string $outputType,
        public array $metadata,
        public array $invalid = [],
        public array $derived = [],
        public ?CarbonImmutable $createdAt = null,
    ) {}

    public function withCreatedAt(CarbonImmutable $at): self
    {
        return new self($this->outputType, $this->metadata, $this->invalid, $this->derived, $at);
    }
}
