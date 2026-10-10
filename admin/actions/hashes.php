<?php
// AJAX endpoint for the stored baseline hashes: list, edit, delete.

require __DIR__ . '/../../includes/db.php';
require __DIR__ . '/../includes/auth.php';

require_login_action();
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

/* ---- Inline edit (Tabledit) ----------------------------------------- */
if ($action === 'edit') {
    $stmt = $pdo->prepare('UPDATE file_hashes SET filename = :filename, hash = :hash WHERE id = :id');
    $stmt->execute([
        ':filename' => trim($_POST['filename'] ?? ''),
        ':hash'     => trim($_POST['hash'] ?? ''),
        ':id'       => (int) ($_POST['id'] ?? 0),
    ]);

    echo json_encode(['success' => true]);
    exit;
}

/* ---- Delete one hash -------------------------------------------------- */
if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $pdo->prepare('DELETE FROM file_hashes WHERE id = ?')->execute([$id]);

    echo json_encode(['action' => 'delete', 'id' => $id]);
    exit;
}

/* ---- Delete several hashes ------------------------------------------- */
if ($action === 'bulk_delete') {
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));

    if ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM file_hashes WHERE id IN ($placeholders)")->execute($ids);
    }

    echo json_encode(['success' => true]);
    exit;
}

/* ---- DataTables server-side listing ---------------------------------- */
if (isset($_POST['draw'])) {
    // Table column index => database column. Anything else falls back to id.
    $sortable = [
        1 => 'file_hashes.id',
        2 => 'websites.site_name',
        3 => 'file_hashes.filename',
        4 => 'file_hashes.hash',
        5 => 'file_hashes.last_checked',
    ];

    $from = ' FROM file_hashes LEFT JOIN websites ON file_hashes.website_id = websites.id';

    $where  = '';
    $params = [];
    $search = trim($_POST['search']['value'] ?? '');

    if ($search !== '') {
        $where = ' WHERE file_hashes.last_checked LIKE :s1 OR file_hashes.hash LIKE :s2'
               . ' OR file_hashes.filename LIKE :s3 OR websites.site_name LIKE :s4';
        foreach ([':s1', ':s2', ':s3', ':s4'] as $key) {
            $params[$key] = "%$search%";
        }
    }

    $orderBy = ' ORDER BY file_hashes.id DESC';
    if (isset($_POST['order'][0]['column'])) {
        $column  = $sortable[(int) $_POST['order'][0]['column']] ?? 'file_hashes.id';
        $dir     = strtolower($_POST['order'][0]['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $orderBy = " ORDER BY $column $dir";
    }

    $limit  = '';
    $length = (int) ($_POST['length'] ?? 10);
    if ($length !== -1) {
        $limit = ' LIMIT ' . max(0, (int) ($_POST['start'] ?? 0)) . ', ' . max(1, $length);
    }

    $count = $pdo->prepare('SELECT COUNT(*)' . $from . $where);
    $count->execute($params);
    $filtered = (int) $count->fetchColumn();

    $stmt = $pdo->prepare('SELECT file_hashes.*, websites.site_name' . $from . $where . $orderBy . $limit);
    $stmt->execute($params);

    $escape = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $data   = [];

    foreach ($stmt as $row) {
        $data[] = [
            '<input type="checkbox" class="row-select" value="' . (int) $row['id'] . '">',
            (int) $row['id'],
            $escape($row['site_name']),
            $escape($row['filename']),
            $escape($row['hash']),
            $escape($row['last_checked']),
        ];
    }

    echo json_encode([
        'draw'            => (int) $_POST['draw'],
        'recordsTotal'    => (int) $pdo->query('SELECT COUNT(*) FROM file_hashes')->fetchColumn(),
        'recordsFiltered' => $filtered,
        'data'            => $data,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Unknown action']);
