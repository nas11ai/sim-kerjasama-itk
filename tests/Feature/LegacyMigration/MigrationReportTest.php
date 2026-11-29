<?php

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;
use App\LegacyMigration\Report\RowCount;

it('groups findings by code and shows source vs target counts', function () {
    $r = new MigrationReport;
    $r->add(new Finding('profil', FindingCode::UserWithoutRole, 'users', 31, 'role_id kosong'));
    $r->count(new RowCount('identitas', 'users', 592, 'users', 590));
    $md = $r->toMarkdown();
    expect($md)->toContain('users#31: role_id kosong')->toContain('592')->toContain('590')
        ->and(json_decode($r->toJson(), true)['findings'][0]['code'])->toBe('user_without_role');
});

it('records failures and filters findings by code', function () {
    $r = new MigrationReport;
    $r->add(new Finding('a', FindingCode::DuplicateEmail, 'users', 1, 'email kembar'));
    $r->add(new Finding('a', FindingCode::InvalidEmail, 'users', 2, 'email tidak valid'));
    $r->fail('rusak', 'boom');

    expect($r->findingsOf(FindingCode::DuplicateEmail))->toHaveCount(1)
        ->and($r->findings())->toHaveCount(2)
        ->and($r->toMarkdown())->toContain('rusak')->toContain('boom')
        ->and(json_decode($r->toJson(), true)['failures'][0]['step'])->toBe('rusak');
});

it('titles the report and omits empty sections', function () {
    $md = (new MigrationReport('Laporan profil data v1'))->toMarkdown();

    expect($md)->toStartWith("# Laporan profil data v1\n")
        ->not->toContain('## Hitungan sumber dan target')
        ->not->toContain('## Baris sumber per tabel')
        ->not->toContain('## Tidak diperiksa')
        ->and((new MigrationReport)->toMarkdown())->toStartWith("# Laporan migrasi v1\n");
});

it('lists source row counts and what was not checked, in markdown and json', function () {
    $r = new MigrationReport;
    $r->sourceRows('users', 592);
    $r->notChecked('orphan_reference', 'users.last_session_id → last_sessions (tabel induk tidak ada)');
    $json = json_decode($r->toJson(), true);

    expect($r->toMarkdown())->toContain('| users | 592 |')
        ->toContain('- orphan_reference: users.last_session_id → last_sessions (tabel induk tidak ada)')
        ->and($json['source_rows'])->toBe([['source_table' => 'users', 'rows' => 592]])
        ->and($json['not_checked'][0]['check'])->toBe('orphan_reference');
});

it('renders every section in a fixed order', function () {
    $r = new MigrationReport('Judul');
    $r->add(new Finding('profil', FindingCode::UserWithoutRole, 'users', 31, 'role_id kosong'));
    $r->add(new Finding('profil', FindingCode::OrphanReference, 'submissions', 11, 'user_profile_id → user_profiles'));
    $r->add(new Finding('profil', FindingCode::OrphanReference, 'users', null, 'x'));
    $r->fail('persiapan', 'boom');
    $r->sourceRows('users', 592);
    $r->notChecked('orphan_reference', 'a.b → c (tabel induk tidak ada)');
    $r->count(new RowCount('identitas', 'users', 592, 'users', 590));

    expect($r->toMarkdown())->toBe(implode("\n", [
        '# Judul', '',
        '## Kegagalan', '', '- persiapan: boom', '',
        '## Ringkasan temuan', '', '| Kode | Jumlah |', '| --- | --- |',
        '| orphan_reference | 2 |', '| user_without_role | 1 |', '',
        '## Baris sumber per tabel', '', '| Tabel sumber | Baris |', '| --- | --- |', '| users | 592 |', '',
        '## Hitungan sumber dan target', '',
        '| Langkah | Tabel sumber | Baris sumber | Tabel target | Baris target |',
        '| --- | --- | --- | --- | --- |', '| identitas | users | 592 | users | 590 |', '',
        '## Tidak diperiksa', '', '- orphan_reference: a.b → c (tabel induk tidak ada)', '',
        '## Rujukan yatim (baris induk tidak ada) (orphan_reference)', '',
        '- submissions#11: user_profile_id → user_profiles', '- users: x', '',
        '## Pengguna tanpa peran (user_without_role)', '', '- users#31: role_id kosong', '',
    ]))->and(json_decode($r->toJson(), true)['counts'])->toBe([[
        'step' => 'identitas', 'source_table' => 'users', 'source_rows' => 592, 'target_table' => 'users', 'target_rows' => 590,
    ]]);
});

it('totals findings per code in FindingCode order and leaves out empty codes', function () {
    $r = new MigrationReport;
    $r->add(new Finding('a', FindingCode::InvalidEmail, 'users', 2, 'email tidak valid'));
    $r->add(new Finding('a', FindingCode::DuplicateEmail, 'users', 1, 'email kembar'));
    $r->add(new Finding('a', FindingCode::DuplicateEmail, 'users', 3, 'email kembar'));

    expect($r->totals())->toBe(['duplicate_email' => 2, 'invalid_email' => 1])
        ->and((new MigrationReport)->totals())->toBe([]);
});

it('escapes pipes, newlines and backticks in table cells and list items', function () {
    $report = new MigrationReport;
    $report->add(new Finding('x', FindingCode::InvalidValue, 't', 1, "a|b\nc`d"));
    $report->count(new RowCount('s', 'a|b', 1, 'c`d', 1));
    $markdown = $report->toMarkdown();

    expect($markdown)->toContain('a\|b c\`d')->not->toContain("a|b\n")
        ->and($markdown)->toContain('| s | a\|b | 1 | c\`d | 1 |');
});

it('labels every new finding code', function () {
    expect(FindingCode::InactiveRow->label())->toBe('Baris nonaktif di v1, tidak dipindah')
        ->and(FindingCode::NotMigrated->label())->toBe('Tidak dipindah menurut keputusan migrasi')
        ->and(FindingCode::InvariantViolation->label())->toBe('Pelanggaran invarian v2')
        ->and(FindingCode::AcceptedException->label())->toBe('Pengecualian yang diterima')
        ->and(FindingCode::UnexplainedDifference->label())->toBe('Selisih tanpa penjelasan')
        ->and(FindingCode::OwnerSample->label())->toBe('Contoh uji pemilik');
});
