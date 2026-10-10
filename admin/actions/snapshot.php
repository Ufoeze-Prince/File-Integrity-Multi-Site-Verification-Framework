<?php
// Takes a fresh baseline for one website: downloads its hash.txt and stores
// every hash as the "expected" value the monitor compares against.

require __DIR__ . '/../../includes/db.php';
require __DIR__ . '/../includes/auth.php';

require_login_action();
header('Content-Type: text/plain; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$siteId = (int) ($_POST['website_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM websites WHERE id = ?');
$stmt->execute([$siteId]);
$site = $stmt->fetch();

if (!$site) {
    exit('❌ Site not found.');
}

// hash.txt sits next to generate_hash.php on the monitored site
$snapshotUrl = str_replace('generate_hash.php', 'hash.txt', rtrim($site['regenerate_url'], '/'));

try {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $snapshotUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; SnapshotBot/1.0)',
        CURLOPT_HTTPHEADER     => ['Accept: text/plain'],
    ]);

    $hashContent = curl_exec($ch);
    $curlErr     = curl_error($ch);
    curl_close($ch);

    if ($hashContent === false || trim($hashContent) === '') {
        throw new Exception('❌ Could not download hash.txt. ' . $curlErr);
    }

    // Parse first, so a bad download never wipes the existing baseline
    $rows = [];
    foreach (array_filter(array_map('trim', explode("\n", $hashContent))) as $line) {
        if (!preg_match('/^(.*?)\s*=>\s*(.*?)\s*@\s*([\d\- :]+)$/', $line, $matches)) {
            echo "⚠️ Invalid line format: \"$line\"\n";
            continue;
        }

        // basename() keeps names identical to how the monitor looks them up
        [$filename, $hash, $timestamp] = [basename(trim($matches[1])), trim($matches[2]), trim($matches[3])];

        if ($hash === 'FILE_NOT_FOUND') {
            echo "❌ Skipping missing file: $filename\n";
            continue;
        }

        if (!preg_match('/^[a-f0-9]{64}$/i', $hash)) {
            echo "⚠️ Invalid hash format for file: $filename\n";
            continue;
        }

        $rows[] = [$siteId, $filename, $hash, $timestamp];
    }

    if (!$rows) {
        throw new Exception('❌ No valid hash lines received.');
    }

    // Replace the old baseline with the new one in a single transaction
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM file_hashes WHERE website_id = ?')->execute([$siteId]);

    $insert = $pdo->prepare(
        'INSERT INTO file_hashes (website_id, filename, hash, last_checked) VALUES (?, ?, ?, ?)'
    );
    foreach ($rows as $row) {
        $insert->execute($row);
    }
    $pdo->commit();

    echo "✅ Snapshot updated successfully for {$site['site_name']}.";
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo $e->getMessage();
}
