<?php
declare(strict_types=1);

const IDEA_TYPES = ['Project', 'Konten', 'Produk', 'Riset'];
const IDEA_STATUSES = ['Ide', 'Proses', 'Selesai'];
const IDEA_PRIORITIES = ['Tinggi', 'Sedang', 'Rendah'];

/**
 * HTML-escape helper for safe output.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Initialize or retrieve the shared PDO connection to MariaDB.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: 'db';
    $dbname = getenv('DB_NAME') ?: 'ideavault';
    $user = getenv('DB_USER') ?: 'ideavault';
    $pass = getenv('DB_PASS') ?: 'ideavault123';
    $dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";

    $attempts = 0;
    while (true) {
        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            break;
        } catch (PDOException $ex) {
            $attempts++;
            if ($attempts >= 3) {
                throw $ex;
            }
            usleep(300000);
        }
    }

    ensure_schema($pdo);
    return $pdo;
}

/**
 * Create tables and safely migrate any columns on existing databases.
 */
function ensure_schema(PDO $db): void
{
    $db->exec("
        CREATE TABLE IF NOT EXISTS ideas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            description TEXT,
            type VARCHAR(20) NOT NULL DEFAULT 'Project',
            category VARCHAR(50) NOT NULL DEFAULT 'Umum',
            status VARCHAR(20) NOT NULL DEFAULT 'Ide',
            priority VARCHAR(15) NOT NULL DEFAULT 'Sedang',
            tags VARCHAR(255) NOT NULL DEFAULT '',
            target_date DATE NULL,
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Safe upgrades if table existed from an earlier minimal version
    $db->exec("ALTER TABLE ideas MODIFY COLUMN type VARCHAR(20) NOT NULL DEFAULT 'Project'");
    $db->exec("ALTER TABLE ideas MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'Ide'");
    $db->exec("ALTER TABLE ideas ADD COLUMN IF NOT EXISTS priority VARCHAR(15) NOT NULL DEFAULT 'Sedang' AFTER status");
    $db->exec("ALTER TABLE ideas ADD COLUMN IF NOT EXISTS tags VARCHAR(255) NOT NULL DEFAULT '' AFTER priority");
    $db->exec("ALTER TABLE ideas ADD COLUMN IF NOT EXISTS target_date DATE NULL AFTER tags");
    $db->exec("ALTER TABLE ideas ADD COLUMN IF NOT EXISTS is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER target_date");
    $db->exec("ALTER TABLE ideas ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");

    $db->exec("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(50) PRIMARY KEY,
            setting_value VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $check = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'initial_seeded'");
    $check->execute();
    if (!$check->fetchColumn()) {
        $count = (int)$db->query("SELECT COUNT(*) FROM ideas")->fetchColumn();
        if ($count === 0) {
            seed_sample_ideas($db);
        }
        $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('initial_seeded', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")
           ->execute();
    }
}

/**
 * Insert curated sample ideas for immediate demonstration.
 */
function seed_sample_ideas(PDO $db): int
{
    $samples = [
        [
            'title' => 'Portal Portfolio Interaktif 3D',
            'description' => "Bangun website portfolio personal dengan animasi halus, showcase studi kasus project, dan integrasi form kontak otomatis.",
            'type' => 'Project',
            'category' => 'Web Development',
            'status' => 'Proses',
            'priority' => 'Tinggi',
            'tags' => 'frontend, uiux, portfolio',
            'target_date' => date('Y-m-d', strtotime('+14 days')),
            'is_pinned' => 1,
        ],
        [
            'title' => 'Seri Video Tutorial Docker untuk Pemula',
            'description' => "Rancang 5 episode video singkat membahas container, Dockerfile, Docker Compose, dan cara deploy web app + database ke Docker Hub.",
            'type' => 'Konten',
            'category' => 'Edukasi Tech',
            'status' => 'Ide',
            'priority' => 'Tinggi',
            'tags' => 'docker, devops, youtube',
            'target_date' => date('Y-m-d', strtotime('+7 days')),
            'is_pinned' => 1,
        ],
        [
            'title' => 'Sistem Manajemen Inventaris UMKM',
            'description' => "Aplikasi web kasir dan stok barang real-time dengan laporan laba rugi mingguan dan notifikasi stok menipis.",
            'type' => 'Produk',
            'category' => 'SaaS & Bisnis',
            'status' => 'Ide',
            'priority' => 'Sedang',
            'tags' => 'php, mariadb, umkm',
            'target_date' => date('Y-m-d', strtotime('+30 days')),
            'is_pinned' => 0,
        ],
        [
            'title' => 'Carousel Instagram: 7 Kebiasaan Coding Rapi',
            'description' => "Buat desain slide microblog dengan palet warna kontras tinggi, contoh kode before-after, dan call-to-action simpan postingan.",
            'type' => 'Konten',
            'category' => 'Social Media',
            'status' => 'Selesai',
            'priority' => 'Rendah',
            'tags' => 'instagram, clean-code, desain',
            'target_date' => date('Y-m-d', strtotime('-2 days')),
            'is_pinned' => 0,
        ],
        [
            'title' => 'Riset Otomatisasi Backup Database Harian',
            'description' => "Uji coba skrip cron container untuk dump MariaDB terkompresi otomatis ke cloud storage serta verifikasi restore.",
            'type' => 'Riset',
            'category' => 'Infrastruktur',
            'status' => 'Proses',
            'priority' => 'Sedang',
            'tags' => 'mariadb, backup, automation',
            'target_date' => date('Y-m-d', strtotime('+5 days')),
            'is_pinned' => 0,
        ],
        [
            'title' => 'Template Notion & Tracker Produktivitas',
            'description' => "Paket template manajemen waktu mahasiswa dan freelancer lengkap dengan panduan penggunaan PDF.",
            'type' => 'Produk',
            'category' => 'Produktivitas',
            'status' => 'Selesai',
            'priority' => 'Sedang',
            'tags' => 'notion, digital-product, template',
            'target_date' => date('Y-m-d', strtotime('-5 days')),
            'is_pinned' => 0,
        ],
    ];

    $stmt = $db->prepare("
        INSERT INTO ideas (title, description, type, category, status, priority, tags, target_date, is_pinned)
        VALUES (:title, :description, :type, :category, :status, :priority, :tags, :target_date, :is_pinned)
    ");

    foreach ($samples as $item) {
        $stmt->execute($item);
    }

    return count($samples);
}

/**
 * Normalize and validate idea input fields.
 */
function sanitize_idea_payload(array $input): array
{
    $title = mb_substr(trim((string)($input['title'] ?? '')), 0, 150);
    $description = trim((string)($input['description'] ?? ''));
    $category = mb_substr(trim((string)($input['category'] ?? '')), 0, 50) ?: 'Umum';
    $type = in_array($input['type'] ?? '', IDEA_TYPES, true) ? $input['type'] : IDEA_TYPES[0];
    $status = in_array($input['status'] ?? '', IDEA_STATUSES, true) ? $input['status'] : IDEA_STATUSES[0];
    $priority = in_array($input['priority'] ?? '', IDEA_PRIORITIES, true) ? $input['priority'] : 'Sedang';

    $rawTags = explode(',', (string)($input['tags'] ?? ''));
    $cleanTags = [];
    foreach ($rawTags as $tag) {
        $t = mb_strtolower(trim(ltrim($tag, '#')));
        if ($t !== '' && !in_array($t, $cleanTags, true)) {
            $cleanTags[] = mb_substr($t, 0, 24);
        }
        if (count($cleanTags) >= 8) {
            break;
        }
    }
    $tags = mb_substr(implode(', ', $cleanTags), 0, 255);

    $rawDate = trim((string)($input['target_date'] ?? ''));
    $targetDate = null;
    if ($rawDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
        $targetDate = $rawDate;
    }

    $isPinned = !empty($input['is_pinned']) ? 1 : 0;

    return [
        'title' => $title,
        'description' => $description,
        'type' => $type,
        'category' => $category,
        'status' => $status,
        'priority' => $priority,
        'tags' => $tags,
        'target_date' => $targetDate,
        'is_pinned' => $isPinned,
    ];
}

/**
 * Fetch filtered ideas plus summary statistics and category counts.
 */
function fetch_dashboard_data(PDO $db, array $filters = []): array
{
    $where = [];
    $args = [];

    $q = trim((string)($filters['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(title LIKE ? OR description LIKE ? OR tags LIKE ? OR category LIKE ?)';
        $like = "%{$q}%";
        array_push($args, $like, $like, $like, $like);
    }

    foreach (['type', 'category', 'status', 'priority'] as $field) {
        $val = trim((string)($filters[$field] ?? ''));
        if ($val !== '') {
            $where[] = "{$field} = ?";
            $args[] = $val;
        }
    }

    if (!empty($filters['pinned'])) {
        $where[] = 'is_pinned = 1';
    }

    $sort = (string)($filters['sort'] ?? 'newest');
    $orderBy = match ($sort) {
        'priority' => "is_pinned DESC, FIELD(priority, 'Tinggi', 'Sedang', 'Rendah'), id DESC",
        'target_date' => 'is_pinned DESC, target_date IS NULL ASC, target_date ASC, id DESC',
        'title' => 'is_pinned DESC, title ASC, id DESC',
        default => 'is_pinned DESC, id DESC',
    };

    $sql = 'SELECT * FROM ideas' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY {$orderBy}";
    $stmt = $db->prepare($sql);
    $stmt->execute($args);
    $ideas = $stmt->fetchAll();

    // Global stats (unfiltered so KPIs always reflect entire vault)
    $allRows = $db->query('SELECT status, priority, type, category, is_pinned FROM ideas')->fetchAll();
    $stats = [
        'total' => count($allRows),
        'ide' => 0,
        'proses' => 0,
        'selesai' => 0,
        'pinned' => 0,
        'high_priority' => 0,
        'completion_rate' => 0,
    ];
    $categories = [];
    $typesCount = array_fill_keys(IDEA_TYPES, 0);

    foreach ($allRows as $row) {
        match ($row['status']) {
            'Ide' => $stats['ide']++,
            'Proses' => $stats['proses']++,
            'Selesai' => $stats['selesai']++,
            default => null,
        };
        if ((int)$row['is_pinned'] === 1) {
            $stats['pinned']++;
        }
        if ($row['priority'] === 'Tinggi') {
            $stats['high_priority']++;
        }
        $cat = $row['category'] ?: 'Umum';
        $categories[$cat] = ($categories[$cat] ?? 0) + 1;
        if (isset($typesCount[$row['type']])) {
            $typesCount[$row['type']]++;
        }
    }

    if ($stats['total'] > 0) {
        $stats['completion_rate'] = (int)round(($stats['selesai'] / $stats['total']) * 100);
    }

    ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);

    return [
        'ideas' => $ideas,
        'stats' => $stats,
        'categories' => $categories,
        'types_count' => $typesCount,
    ];
}
