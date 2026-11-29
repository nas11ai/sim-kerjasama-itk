<?php

use App\LegacyMigration\FormsV1\MonevPercent;

it('reads the percent from v1 monev and file type names', function (string $name, ?int $percent) {
    expect(MonevPercent::of($name))->toBe($percent);
})->with([
    ['Monev70PengmasBatch12025', 70], ['Monev 100 Penelitian Berbasis Luaran 2026', 100],
    ['Bukti Pengeluaran Penelitian (70%)', 70], ['Slide Presentasi Monev 100% PDF', 100],
    ['Surat Pernyataan Luaran', null], ['Monev 2025', null], ['Monev 1700', null],
]);
