<?php
// Run once: php fix_sanctum_column.php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdo = \Illuminate\Support\Facades\DB::getPdo();

$rows = $pdo->query("SHOW COLUMNS FROM personal_access_tokens LIKE 'expires_at'")->fetchAll();
if (count($rows) === 0) {
    $pdo->exec("ALTER TABLE personal_access_tokens ADD COLUMN expires_at TIMESTAMP NULL DEFAULT NULL AFTER abilities");
    echo "Column expires_at added successfully.\n";
} else {
    echo "Column expires_at already exists.\n";
}
