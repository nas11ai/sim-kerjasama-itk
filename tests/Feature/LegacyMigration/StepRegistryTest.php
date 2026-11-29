<?php

use App\LegacyMigration\Step;
use App\LegacyMigration\StepRegistry;

it('lists the identity, submission, review, monev, output, announcement and activity steps in FK order with unique names', function () {
    $names = array_map(fn (Step $step): string => $step->name(), app(StepRegistry::class)->steps());

    expect($names)->toBe(['organisasi', 'komponen-rab', 'skema', 'pengguna', 'profil', 'reviewer',
        'form-v1', 'periode', 'pengajuan', 'anggota', 'mahasiswa', 'mitra', 'rab', 'target-luaran',
        'evaluasi-proposal-v1', 'evaluasi-monev-v1', 'review', 'revisi', 'putaran', 'laporan-monev', 'penilaian-monev', 'luaran', 'pengumuman', 'aktivitas', 'tindak-lanjut'])
        ->and(array_unique($names))->toBe($names);
});
