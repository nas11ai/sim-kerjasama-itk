<?php

use App\LegacyMigration\Report\Finding;
use App\LegacyMigration\Report\FindingCode;
use App\LegacyMigration\Report\MigrationReport;

it('groups findings by code and shows source vs target counts', function () {
    $r = new MigrationReport;
    $r->add(new Finding('profil', FindingCode::UserWithoutRole, 'users', 31, 'role_id kosong'));
    $r->count('identitas', 'users', 592, 'users', 590);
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
