<?php

use App\LegacyMigration\Files\DocumentRule;

it('accepts documents of any size', function (string $extension) {
    expect((new DocumentRule)->rejection($extension, 500 * 1024 * 1024, '/tidak/dibaca'))->toBeNull();
})->with(['pdf', 'docx', 'zip', '']);

it('rejects extensions the server or browser could execute', function (string $extension) {
    expect((new DocumentRule)->rejection($extension, 10, '/tidak/dibaca'))->toBe('ekstensi tidak diizinkan');
})->with(['php', 'php3', 'php8', 'phtml', 'phar', 'shtml', 'htaccess', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'js', 'html', 'htm', 'svg']);
