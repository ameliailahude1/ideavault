<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/db.php';

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function verify_csrf(array $body): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf'] ?? '');
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        json_response(['ok' => false, 'error' => 'Sesi berakhir. Muat ulang halaman untuk melanjutkan.'], 403);
    }
}

try {
    $db = get_db();
} catch (Throwable $ex) {
    json_response([
        'ok' => false,
        'error' => 'Koneksi database gagal.',
        'detail' => $ex->getMessage(),
    ], 500);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    if ($action === 'health') {
        $dbVersion = (string)$db->query('SELECT VERSION()')->fetchColumn();
        $totalIdeas = (int)$db->query('SELECT COUNT(*) FROM ideas')->fetchColumn();
        json_response([
            'ok' => true,
            'web_server' => $_SERVER['SERVER_SOFTWARE'] ?? 'Apache/PHP',
            'php_version' => PHP_VERSION,
            'db_server' => 'MariaDB ' . $dbVersion,
            'db_host' => getenv('DB_HOST') ?: 'db',
            'db_name' => getenv('DB_NAME') ?: 'ideavault',
            'total_ideas' => $totalIdeas,
            'timestamp' => date('c'),
        ]);
    }

    if ($action === 'export') {
        $format = strtolower((string)($_GET['format'] ?? 'json'));
        $rows = $db->query('SELECT id, title, description, type, category, status, priority, tags, target_date, is_pinned, created_at, updated_at FROM ideas ORDER BY id DESC')->fetchAll();

        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="ideavault-export-' . date('Ymd-His') . '.csv"');
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Judul', 'Deskripsi', 'Jenis', 'Kategori', 'Status', 'Prioritas', 'Tag', 'Target Tanggal', 'Disematkan', 'Dibuat', 'Diperbarui']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['id'],
                    $row['title'],
                    $row['description'],
                    $row['type'],
                    $row['category'],
                    $row['status'],
                    $row['priority'],
                    $row['tags'],
                    $row['target_date'] ?? '',
                    $row['is_pinned'] ? 'Ya' : 'Tidak',
                    $row['created_at'],
                    $row['updated_at'],
                ]);
            }
            fclose($out);
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ideavault-export-' . date('Ymd-His') . '.json"');
        echo json_encode(['exported_at' => date('c'), 'count' => count($rows), 'ideas' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data = fetch_dashboard_data($db, $_GET);
    json_response(['ok' => true] + $data);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw ?: '', true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    verify_csrf($body);
    $postAction = (string)($body['action'] ?? $action);
    $id = (int)($body['id'] ?? 0);

    switch ($postAction) {
        case 'save':
            $clean = sanitize_idea_payload($body);
            if ($clean['title'] === '') {
                json_response(['ok' => false, 'error' => 'Judul ide tidak boleh kosong.'], 422);
            }
            if ($id > 0) {
                $stmt = $db->prepare('
                    UPDATE ideas
                    SET title = :title, description = :description, type = :type,
                        category = :category, status = :status, priority = :priority,
                        tags = :tags, target_date = :target_date, is_pinned = :is_pinned
                    WHERE id = :id
                ');
                $stmt->execute($clean + ['id' => $id]);
                $message = 'Ide berhasil diperbarui.';
            } else {
                $stmt = $db->prepare('
                    INSERT INTO ideas (title, description, type, category, status, priority, tags, target_date, is_pinned)
                    VALUES (:title, :description, :type, :category, :status, :priority, :tags, :target_date, :is_pinned)
                ');
                $stmt->execute($clean);
                $id = (int)$db->lastInsertId();
                $message = 'Ide baru berhasil disimpan ke vault.';
            }
            break;

        case 'move_status':
            $status = (string)($body['status'] ?? '');
            if ($id <= 0 || !in_array($status, IDEA_STATUSES, true)) {
                json_response(['ok' => false, 'error' => 'Data status tidak valid.'], 422);
            }
            $db->prepare('UPDATE ideas SET status = ? WHERE id = ?')->execute([$status, $id]);
            $message = "Status dipindahkan ke {$status}.";
            break;

        case 'toggle_pin':
            if ($id <= 0) {
                json_response(['ok' => false, 'error' => 'ID ide tidak valid.'], 422);
            }
            $db->prepare('UPDATE ideas SET is_pinned = 1 - is_pinned WHERE id = ?')->execute([$id]);
            $message = 'Status sematan diperbarui.';
            break;

        case 'duplicate':
            if ($id <= 0) {
                json_response(['ok' => false, 'error' => 'ID ide tidak valid.'], 422);
            }
            $stmt = $db->prepare('SELECT * FROM ideas WHERE id = ?');
            $stmt->execute([$id]);
            $orig = $stmt->fetch();
            if (!$orig) {
                json_response(['ok' => false, 'error' => 'Ide tidak ditemukan.'], 404);
            }
            $copyTitle = mb_substr($orig['title'] . ' (Salinan)', 0, 150);
            $ins = $db->prepare('
                INSERT INTO ideas (title, description, type, category, status, priority, tags, target_date, is_pinned)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
            ');
            $ins->execute([
                $copyTitle,
                $orig['description'],
                $orig['type'],
                $orig['category'],
                'Ide',
                $orig['priority'],
                $orig['tags'],
                $orig['target_date'],
            ]);
            $id = (int)$db->lastInsertId();
            $message = 'Ide berhasil diduplikasi.';
            break;

        case 'delete':
            if ($id <= 0) {
                json_response(['ok' => false, 'error' => 'ID ide tidak valid.'], 422);
            }
            $db->prepare('DELETE FROM ideas WHERE id = ?')->execute([$id]);
            $message = 'Ide dihapus dari vault.';
            break;

        case 'seed':
            $inserted = seed_sample_ideas($db);
            $message = "{$inserted} ide contoh berhasil ditambahkan.";
            break;

        default:
            json_response(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 400);
    }

    $filters = is_array($body['filters'] ?? null) ? $body['filters'] : [];
    $data = fetch_dashboard_data($db, $filters);
    json_response(['ok' => true, 'message' => $message, 'id' => $id] + $data);
}

json_response(['ok' => false, 'error' => 'Method tidak diizinkan.'], 405);
