<?php
/**
 * File integrity monitor. Run it from cron, for example every hour:
 *
 *     0 * * * * php /path/to/bin/monitor.php
 *
 * For every active website it downloads hash.txt, compares each hash with the
 * baseline stored in the database, and sends one Telegram report listing
 * anything that changed, went missing or could not be verified.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs from the command line only.');
}

require __DIR__ . '/../vendor/autoload.php';

Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->load();

date_default_timezone_set('UTC'); // agents and monitor must agree on the clock

require __DIR__ . '/../includes/db.php'; // $pdo

$botToken = $_ENV['TELEGRAM_BOT_TOKEN'];
$chatId   = $_ENV['TELEGRAM_CHAT_ID'];

// A hash.txt older than this is treated as stale and regenerated before checking.
const STALE_AFTER = 'PT3H';

// How long to wait after asking a site to regenerate its hash.txt (seconds).
const REGENERATE_WAIT = 5;


/* ===== Telegram ======================================================== */

// Escape dynamic content so it cannot break Telegram's HTML formatting
function escapeTelegram($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// Split a long message without cutting lines in half
function splitMessageSafe($text, $limit = 4000)
{
    $chunks = [];

    while (strlen($text) > $limit) {
        $cut = substr($text, 0, $limit);
        $lastNewLine = strrpos($cut, "\n");

        if ($lastNewLine !== false) {
            $chunks[] = substr($text, 0, $lastNewLine);
            $text = substr($text, $lastNewLine + 1);
        } else {
            $chunks[] = $cut;
            $text = substr($text, $limit);
        }
    }

    if ($text !== '') {
        $chunks[] = $text;
    }

    return $chunks;
}

// Very large reports go out as a text-file attachment instead
function sendTelegramFile($content, $botToken, $chatId)
{
    $filePath = sys_get_temp_dir() . '/integrity-report-' . uniqid() . '.txt';
    file_put_contents($filePath, $content);

    $ch = curl_init("https://api.telegram.org/bot{$botToken}/sendDocument");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'chat_id'  => $chatId,
            'document' => new CURLFile($filePath, 'text/plain', 'report.txt'),
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
    ]);
    curl_exec($ch);
    curl_close($ch);

    unlink($filePath);
}

function sendToTelegram($message, $botToken, $chatId)
{
    if (strlen($message) > 12000) {
        echo "📄 Sending as file (too long)...\n";
        sendTelegramFile($message, $botToken, $chatId);
        return;
    }

    foreach (splitMessageSafe($message, 4000) as $i => $chunk) {
        $ch = curl_init("https://api.telegram.org/bot{$botToken}/sendMessage");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'chat_id'    => $chatId,
                'text'       => $chunk,
                'parse_mode' => 'HTML',
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);

        $response = curl_exec($ch);
        $data = json_decode((string) $response, true);

        if (curl_errno($ch) || !$data || empty($data['ok'])) {
            error_log("Telegram error on chunk {$i}: " . ($response ?: curl_error($ch)));
        } else {
            echo "✅ Chunk {$i} sent\n";
        }

        curl_close($ch);
        usleep(300000); // 0.3s between messages to stay under the rate limit
    }
}


/* ===== Fetching ======================================================== */

// Download every site's hash.txt in parallel
function fetchMultipleUrls(array $urls): array
{
    $multiHandle = curl_multi_init();
    $curlHandles = [];
    $responses = [];

    foreach ($urls as $key => $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        curl_multi_add_handle($multiHandle, $ch);
        $curlHandles[$key] = $ch;
    }

    do {
        $status = curl_multi_exec($multiHandle, $active);
        curl_multi_select($multiHandle);
    } while ($active && $status === CURLM_OK);

    foreach ($curlHandles as $key => $ch) {
        // A 404 or error page is not a hash file, so treat anything but 200 as "nothing received"
        $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        $responses[$key] = $ok ? (string) curl_multi_getcontent($ch) : '';
        curl_multi_remove_handle($multiHandle, $ch);
        curl_close($ch);
    }

    curl_multi_close($multiHandle);

    return $responses;
}

function hashFileUrl(array $website): string
{
    return str_replace('generate_hash.php', 'hash.txt', $website['regenerate_url']) . '?t=' . time();
}


/* ===== Verification ==================================================== */

// Each line of hash.txt looks like:  filename => sha256 @ 2025-01-31 12:00:00
const HASH_LINE = '/^(.*?)\s*=>\s*(.*?)\s*@\s*([\d\- :]+)$/';

function checkWebsite($pdo, $website, $now, $threshold, $prefetched = null)
{
    $siteId   = $website['id'];
    $siteName = escapeTelegram($website['site_name']);
    $regenUrl = $website['regenerate_url'] ? $website['regenerate_url'] . '?t=' . time() : null;

    $stmt = $pdo->prepare('SELECT filename, hash, last_checked FROM file_hashes WHERE website_id = ?');
    $stmt->execute([$siteId]);

    $expectedHashes = [];
    foreach ($stmt as $row) {
        $expectedHashes[$row['filename']] = [
            'hash'         => $row['hash'],
            'last_checked' => $row['last_checked'] ? new DateTime($row['last_checked']) : null,
        ];
    }

    $errors = [];
    $hasRegenerated = false;

    for ($try = 1; $try <= 2; $try++) {
        // First pass uses the copy downloaded in parallel; after a regeneration we fetch a fresh one.
        $content = $prefetched ?? @file_get_contents(hashFileUrl($website));
        $prefetched = null;

        $lines = $content === false ? [] : array_filter(array_map('trim', explode("\n", $content)));

        // --- hash.txt missing, empty, or not a hash file at all (e.g. an error page):
        //     ask the site to rebuild it, then retry once ---
        if (!preg_grep(HASH_LINE, $lines)) {
            if (!$hasRegenerated && $regenUrl) {
                $hasRegenerated = true;
                echo "↻ Attempting to regenerate hash.txt for {$website['site_name']}...\n";
                @file_get_contents($regenUrl);
                sleep(REGENERATE_WAIT);
                continue;
            }

            $errors[] = "❌ Could not get a valid <code>hash.txt</code> for $siteName, "
                      . "even after asking <code>generate_hash.php</code> to rebuild it.";
            break;
        }

        // --- hash.txt stale: regenerate so we verify the site's current state ---
        $anyOutdated = false;
        foreach ($lines as $line) {
            if (preg_match(HASH_LINE, $line, $matches)) {
                $fileDate = DateTime::createFromFormat('Y-m-d H:i:s', trim($matches[3]));
                if ($fileDate && $fileDate < (clone $now)->sub($threshold)) {
                    $anyOutdated = true;
                    break;
                }
            }
        }

        if ($anyOutdated && !$hasRegenerated && $regenUrl) {
            $hasRegenerated = true;
            echo "↻ File outdated. Regenerating for {$website['site_name']}...\n";

            $regenResult = @file_get_contents($regenUrl);
            if ($regenResult === false || trim($regenResult) === '') {
                $errors[] = "❌ Regeneration failed for <b>$siteName</b>: <code>"
                          . escapeTelegram($website['regenerate_url']) . "</code> unreachable or empty.";
                return $errors;
            }

            sleep(REGENERATE_WAIT);
            continue;
        }

        // --- compare every reported hash with the stored baseline ---
        foreach ($lines as $line) {
            if (!preg_match(HASH_LINE, $line, $matches)) {
                $errors[] = "⚠️ Invalid line in hash.txt:\n<code>" . escapeTelegram($line) . "</code>";
                continue;
            }

            $filename     = basename(trim($matches[1]));
            $actualHash   = trim($matches[2]);
            $timestampStr = trim($matches[3]);
            $fileDate     = DateTime::createFromFormat('Y-m-d H:i:s', $timestampStr);
            $safeName     = escapeTelegram($filename);

            if (!$fileDate) {
                $errors[] = "⚠️ Could not parse date:\n<code>" . escapeTelegram($line) . "</code>";
                continue;
            }

            if (!isset($expectedHashes[$filename])) {
                $errors[] = "❗ Unexpected file in hash.txt:\n<code>$safeName</code>";
                continue;
            }

            $expectedHash = $expectedHashes[$filename]['hash'];

            if ($actualHash === 'FILE_NOT_FOUND') {
                $errors[] = "❌ FILE NOT FOUND:\n<b>$safeName</b>";
                continue;
            }

            if (!hash_equals($expectedHash, $actualHash)) {
                $errors[] = "🔥 HASH MISMATCH:\n<b>$safeName</b>\n"
                          . "Expected: <code>" . escapeTelegram($expectedHash) . "</code>\n"
                          . "Actual: <code>" . escapeTelegram($actualHash) . "</code>";
                continue;
            }

            // Hash matches: record when it was last verified
            $lastChecked = $expectedHashes[$filename]['last_checked'];
            if (!$lastChecked || $fileDate > $lastChecked) {
                $update = $pdo->prepare('UPDATE file_hashes SET last_checked = ? WHERE website_id = ? AND filename = ?');
                $update->execute([$timestampStr, $siteId, $filename]);
            }
        }

        break;
    }

    return $errors;
}


/* ===== Main ============================================================ */

$now       = new DateTime('now', new DateTimeZone('UTC'));
$threshold = new DateInterval(STALE_AFTER);

// Paused sites are skipped. NULL-safe so rows without a status still scan.
$websites = $pdo->query(
    "SELECT id, site_name, url, regenerate_url
     FROM websites
     WHERE status IS NULL OR status <> 'paused'"
)->fetchAll();

$hashUrls = [];
foreach ($websites as $website) {
    $hashUrls[$website['id']] = hashFileUrl($website);
}

$hashContents = fetchMultipleUrls($hashUrls);
$allMessages  = [];

foreach ($websites as $website) {
    echo "🔍 Checking {$website['site_name']}...\n";

    $errors = checkWebsite($pdo, $website, $now, $threshold, $hashContents[$website['id']] ?? '');

    if ($errors) {
        $allMessages[] = '<b>[' . escapeTelegram($website['site_name']) . "]</b>\n"
                       . "<b>Errors:</b>\n" . implode("\n\n", $errors);
        echo '  ⚠️ ' . count($errors) . " problem(s) found\n";
    } else {
        echo "  ✅ OK\n";
    }
}

if ($allMessages) {
    sendToTelegram(implode("\n\n------------------\n\n", $allMessages), $botToken, $chatId);
}

echo "Done.\n";
