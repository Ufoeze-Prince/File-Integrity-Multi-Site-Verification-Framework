<?php
/**
 * Site agent. Copy this file to each website you want to monitor, edit the
 * CONFIG block, then open it once in the browser (or call it from cron).
 *
 * It writes hash.txt next to itself, one line per watched item:
 *
 *     filename => sha256 @ 2025-01-31 12:00:00
 *
 * The monitor downloads hash.txt and compares it with its stored baseline.
 * When hash.txt is missing or stale, the monitor calls this script to rebuild it.
 */

/* ===== CONFIG ========================================================== */

// Files to watch (absolute paths). This script always adds itself to the list.
$files = [
    __DIR__ . '/index.php',
    // __DIR__ . '/includes/config.php',
];

// Optional: database tables to watch. Each table is exported in id order and
// hashed, so any inserted, changed or deleted row changes the hash.
// Leave empty to skip the database check.
$tables = [
    // 'settings',
];

// Needed only when $tables is used: a PHP file that creates a PDO connection
// in a variable called $pdo.
$dbConnectionFile = __DIR__ . '/includes/db.php';

/* ===== END CONFIG ====================================================== */

chdir(__DIR__);

if (!in_array(__FILE__, $files, true)) {
    $files[] = __FILE__;
}

$hashes = [];
$date   = gmdate('Y-m-d H:i:s'); // UTC, to match the monitor

foreach ($files as $file) {
    $name = basename($file);

    $hashes[] = file_exists($file)
        ? "$name => " . hash_file('sha256', $file) . " @ $date"
        : "$name => FILE_NOT_FOUND @ $date";
}

if ($tables) {
    try {
        require $dbConnectionFile;

        foreach ($tables as $table) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                throw new Exception("Invalid table name: $table");
            }

            $rows = $pdo->query("SELECT * FROM `$table` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $hashes[] = "db:$table => " . hash('sha256', $json) . " @ $date";
        }
    } catch (Throwable $e) {
        error_log('generate_hash.php database snapshot failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Database snapshot failed.');
    }
}

$content = implode("\n", $hashes) . "\n";

if (file_put_contents(__DIR__ . '/hash.txt', $content, LOCK_EX) === false) {
    http_response_code(500);
    exit('Failed to write hash.txt');
}

header('Content-Type: text/plain');
echo $content;
