<?php

use App\LegacyMigration\Submissions\V1Status;

it('maps v1 status combinations', function (?string $v1, bool $sent, bool $evaluated, ?array $v2) {
    expect(V1Status::of($v1, $sent, $evaluated))->toBe($v2);
})->with([
    ['Menunggu Persetujuan', false, false, ['status' => 'draft', 'is_submitted' => false, 'derived' => false]],
    ['Menunggu Persetujuan', true, false, ['status' => 'submitted', 'is_submitted' => true, 'derived' => false]],
    ['Menunggu Persetujuan', true, true, ['status' => 'under_review', 'is_submitted' => true, 'derived' => false]],
    ['Sedang Direvisi', true, false, ['status' => 'needs_revision', 'is_submitted' => true, 'derived' => false]],
    ['Telah Direvisi', true, true, ['status' => 'resubmitted', 'is_submitted' => true, 'derived' => false]],
    ['Disetujui', false, false, ['status' => 'approved', 'is_submitted' => true, 'derived' => true]],
    ['Disetujui', true, true, ['status' => 'approved', 'is_submitted' => true, 'derived' => false]],
    ['Ditolak', true, true, ['status' => 'rejected', 'is_submitted' => true, 'derived' => false]],
    ['Sedang Direvisi', false, false, null],
    ['Ditolak', false, false, null],
    ['Status Baru', true, false, null],
    [null, true, false, null],
]);
