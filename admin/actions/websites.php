<?php
// AJAX endpoint for the Websites table: list, add, edit, delete, pause/resume.

require __DIR__ . '/../../includes/db.php';
require __DIR__ . '/../includes/auth.php';

require_login_action();
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

/* ---- Inline edit (Tabledit) ----------------------------------------- */
if ($action === 'edit') {
    $stmt = $pdo->prepare(
        'UPDATE websites
         SET site_name = :site_name, url = :url, regenerate_url = :regenerate_url, date = :date
         WHERE id = :id'
    );
    $stmt->execute([
        ':site_name'      => $_POST['site_name'] ?? '',
        ':url'            => $_POST['url'] ?? '',
        ':regenerate_url' => $_POST['regenerate_url'] ?? '',
        ':date'           => $_POST['date'] ?? date('Y-m-d H:i:s'),
        ':id'             => (int) ($_POST['id'] ?? 0),
    ]);

    echo json_encode(['success' => true]);
    exit;
}

/* ---- Delete one website and its stored hashes ----------------------- */
if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);

    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM file_hashes WHERE website_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM websites WHERE id = ?')->execute([$id]);
        $pdo->commit();

        echo json_encode(['action' => 'delete', 'id' => $id]);
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('website delete: ' . $e->getMessage());
        echo json_encode(['error' => 'Delete failed']);
    }
    exit;
}

/* ---- Delete several websites ---------------------------------------- */
if ($action === 'bulk_delete') {
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));

    if (!$ids) {
        echo json_encode(['success' => false, 'error' => 'No IDs provided']);
        exit;
    }

    try {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM file_hashes WHERE website_id IN ($placeholders)")->execute($ids);
        $pdo->prepare("DELETE FROM websites WHERE id IN ($placeholders)")->execute($ids);
        $pdo->commit();

        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('website bulk delete: ' . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Bulk delete failed']);
    }
    exit;
}

/* ---- Pause / resume (paused sites are skipped by the monitor) ------- */
if ($action === 'toggle_pause') {
    $id = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT status FROM websites WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        echo json_encode(['status' => 'error', 'message' => 'Website not found.']);
        exit;
    }

    $new = (($row['status'] ?? 'active') === 'paused') ? 'active' : 'paused';
    $pdo->prepare('UPDATE websites SET status = ? WHERE id = ?')->execute([$new, $id]);

    echo json_encode([
        'status'     => 'success',
        'new_status' => $new,
        'message'    => $new === 'paused' ? 'Paused. This site will be skipped.' : 'Resumed.',
    ]);
    exit;
}

/* ---- Add a website --------------------------------------------------- */
if ($action === 'add') {
    $siteName      = trim($_POST['site_name'] ?? '');
    $url           = trim($_POST['url'] ?? '');
    $regenerateUrl = trim($_POST['regenerate_url'] ?? '');

    if ($siteName === '' || $url === '' || $regenerateUrl === '') {
        echo json_encode(['success' => false, 'error' => 'Missing required fields.']);
        exit;
    }

    if (!filter_var($url, FILTER_VALIDATE_URL) || !filter_var($regenerateUrl, FILTER_VALIDATE_URL)) {
        echo json_encode(['success' => false, 'error' => 'Invalid URL format.']);
        exit;
    }

    if (strlen($siteName) < 2 || strlen($siteName) > 100) {
        echo json_encode(['success' => false, 'error' => 'Site name must be between 2 and 100 characters.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO websites (site_name, url, regenerate_url, date) VALUES (?, ?, ?, NOW())'
        );
        $stmt->execute([$siteName, $url, $regenerateUrl]);

        echo json_encode(['success' => true, 'message' => 'Website added successfully.']);
    } catch (PDOException $e) {
        error_log('website add: ' . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Database error.']);
    }
    exit;
}

/* ---- DataTables server-side listing ---------------------------------- */
if (isset($_POST['draw'])) {
    // Table column index => database column. Anything else falls back to id.
    $sortable = [1 => 'id', 2 => 'site_name', 3 => 'url', 4 => 'regenerate_url', 5 => 'date'];

    $where  = '';
    $params = [];
    $search = trim($_POST['search']['value'] ?? '');

    if ($search !== '') {
        $where = ' WHERE site_name LIKE :s1 OR url LIKE :s2 OR regenerate_url LIKE :s3 OR date LIKE :s4';
        foreach ([':s1', ':s2', ':s3', ':s4'] as $key) {
            $params[$key] = "%$search%";
        }
    }

    $orderBy = ' ORDER BY id DESC';
    if (isset($_POST['order'][0]['column'])) {
        $column  = $sortable[(int) $_POST['order'][0]['column']] ?? 'id';
        $dir     = strtolower($_POST['order'][0]['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $orderBy = " ORDER BY $column $dir";
    }

    $limit  = '';
    $length = (int) ($_POST['length'] ?? 10);
    if ($length !== -1) {
        $limit = ' LIMIT ' . max(0, (int) ($_POST['start'] ?? 0)) . ', ' . max(1, $length);
    }

    $count = $pdo->prepare('SELECT COUNT(*) FROM websites' . $where);
    $count->execute($params);
    $filtered = (int) $count->fetchColumn();

    $stmt = $pdo->prepare('SELECT * FROM websites' . $where . $orderBy . $limit);
    $stmt->execute($params);

    $escape = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $data   = [];

    foreach ($stmt as $row) {
        $paused = ($row['status'] ?? 'active') === 'paused';

        $data[] = [
            '<input type="checkbox" class="row-select" value="' . (int) $row['id'] . '">',
            (int) $row['id'],
            $escape($row['site_name']),
            $escape($row['url']),
            $escape($row['regenerate_url']),
            $escape($row['date']),
            $paused
                ? '<span class="site-status label label-default" data-status="paused">Paused</span>'
                : '<span class="site-status label label-success" data-status="active">Active</span>',
        ];
    }

    echo json_encode([
        'draw'            => (int) $_POST['draw'],
        'recordsTotal'    => (int) $pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn(),
        'recordsFiltered' => $filtered,
        'data'            => $data,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Unknown action']);
