<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/db.php';

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

$dbError = null;
$initialData = [
    'ideas' => [],
    'stats' => [
        'total' => 0,
        'ide' => 0,
        'proses' => 0,
        'selesai' => 0,
        'pinned' => 0,
        'high_priority' => 0,
        'completion_rate' => 0,
    ],
    'categories' => [],
    'types_count' => array_fill_keys(IDEA_TYPES, 0),
];
$dbVersion = 'MariaDB 11.4';

try {
    $db = get_db();
    $initialData = fetch_dashboard_data($db);
    $dbVersion = 'MariaDB ' . (string)$db->query('SELECT VERSION()')->fetchColumn();
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

$bootPayload = [
    'csrf' => $_SESSION['csrf'],
    'types' => IDEA_TYPES,
    'statuses' => IDEA_STATUSES,
    'priorities' => IDEA_PRIORITIES,
    'data' => $initialData,
    'server' => [
        'php_version' => PHP_VERSION,
        'web_server' => $_SERVER['SERVER_SOFTWARE'] ?? 'Apache/PHP',
        'db_version' => $dbVersion,
        'db_host' => getenv('DB_HOST') ?: 'db',
        'db_name' => getenv('DB_NAME') ?: 'ideavault',
        'connected' => $dbError === null,
        'error' => $dbError,
    ],
];
?>
<!doctype html>
<html lang="id" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>IdeaVault — Brankas Ide Project &amp; Konten</title>
  <meta name="description" content="IdeaVault: Aplikasi manajemen ide project, konten, produk, dan riset berbasis Docker dengan Web Server Apache/PHP dan Database Server MariaDB.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <script>
    (function() {
      try {
        var t = localStorage.getItem('ideavault_theme');
        if (t === 'dark' || t === 'light') {
          document.documentElement.setAttribute('data-theme', t);
        } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
          document.documentElement.setAttribute('data-theme', 'dark');
        }
      } catch (_) {}
    })();
  </script>
</head>
<body>
  <div class="bg-orb bg-orb-1" aria-hidden="true"></div>
  <div class="bg-orb bg-orb-2" aria-hidden="true"></div>

  <!-- Top Navigation -->
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand-group">
        <button class="icon-btn mobile-menu-btn" id="mobileSidebarBtn" type="button" aria-label="Buka menu filter">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
        </button>
        <a href="./" class="brand">
          <span class="brand-logo" aria-hidden="true">
            <svg viewBox="0 0 36 36" width="36" height="36" fill="none">
              <rect width="36" height="36" rx="10" fill="url(#vaultGrad)"/>
              <circle cx="18" cy="18" r="9.5" stroke="#F4C768" stroke-width="2"/>
              <circle cx="18" cy="18" r="3.5" fill="#F4C768"/>
              <path d="M18 8.5v3M18 24.5v3M8.5 18h3M24.5 18h3" stroke="#F4C768" stroke-width="2" stroke-linecap="round"/>
              <defs>
                <linearGradient id="vaultGrad" x1="0" y1="0" x2="36" y2="36" gradientUnits="userSpaceOnUse">
                  <stop stop-color="#0F544C"/>
                  <stop offset="1" stop-color="#092B27"/>
                </linearGradient>
              </defs>
            </svg>
          </span>
          <span class="brand-text">
            <strong>IdeaVault</strong>
            <small>Brankas Ide Project &amp; Konten</small>
          </span>
        </a>
      </div>

      <div class="topbar-actions">
        <button type="button" class="status-pill <?= $dbError ? 'offline' : 'online' ?>" id="serverStatusBtn" title="Lihat status Web Server &amp; Database Server">
          <span class="pulse-dot"></span>
          <span class="status-pill-text"><?= $dbError ? 'DB Offline' : 'Web &amp; DB Online' ?></span>
        </button>

        <div class="dropdown" id="exportDropdown">
          <button type="button" class="btn btn-ghost" id="exportMenuBtn" aria-expanded="false" aria-haspopup="true">
            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <span class="hide-sm">Ekspor</span>
          </button>
          <div class="dropdown-menu" role="menu">
            <a href="api.php?action=export&amp;format=json" class="dropdown-item" role="menuitem">Ekspor sebagai JSON</a>
            <a href="api.php?action=export&amp;format=csv" class="dropdown-item" role="menuitem">Ekspor sebagai CSV (Excel)</a>
          </div>
        </div>

        <button type="button" class="icon-btn" id="themeToggleBtn" title="Ganti tema Terang / Gelap" aria-label="Ganti tema">
          <svg class="icon-sun" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
          <svg class="icon-moon" viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        </button>

        <button type="button" class="btn btn-primary" id="newIdeaBtn">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          <span>Ide Baru</span>
        </button>
      </div>
    </div>
  </header>

  <div class="app-shell">
    <?php if ($dbError !== null): ?>
      <div class="alert-banner">
        <strong>Koneksi Database Terkendala:</strong> <?= e($dbError) ?>
      </div>
    <?php endif; ?>

    <!-- KPI & Progress Summary -->
    <section class="kpi-section" aria-label="Ringkasan statistik ide">
      <div class="kpi-card kpi-total">
        <div class="kpi-head">
          <span class="kpi-label">Total Ide di Vault</span>
          <span class="kpi-icon kpi-icon-vault">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
          </span>
        </div>
        <div class="kpi-value" id="statTotal"><?= (int)$initialData['stats']['total'] ?></div>
        <div class="kpi-sub">
          <span id="statPinned"><?= (int)$initialData['stats']['pinned'] ?></span> disematkan &bull;
          <span id="statHigh"><?= (int)$initialData['stats']['high_priority'] ?></span> prioritas tinggi
        </div>
      </div>

      <div class="kpi-card kpi-ide">
        <div class="kpi-head">
          <span class="kpi-label">Tahap Ide</span>
          <span class="kpi-icon kpi-icon-amber">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>
          </span>
        </div>
        <div class="kpi-value" id="statIde"><?= (int)$initialData['stats']['ide'] ?></div>
        <div class="kpi-sub">Siap dieksekusi kapan saja</div>
      </div>

      <div class="kpi-card kpi-proses">
        <div class="kpi-head">
          <span class="kpi-label">Sedang Proses</span>
          <span class="kpi-icon kpi-icon-blue">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
          </span>
        </div>
        <div class="kpi-value" id="statProses"><?= (int)$initialData['stats']['proses'] ?></div>
        <div class="kpi-sub">Aktif dikerjakan saat ini</div>
      </div>

      <div class="kpi-card kpi-selesai">
        <div class="kpi-head">
          <span class="kpi-label">Selesai &amp; Rilis</span>
          <span class="kpi-icon kpi-icon-emerald">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </span>
        </div>
        <div class="kpi-value-row">
          <span class="kpi-value" id="statSelesai"><?= (int)$initialData['stats']['selesai'] ?></span>
          <span class="kpi-rate" id="statRate"><?= (int)$initialData['stats']['completion_rate'] ?>%</span>
        </div>
        <div class="progress-track" aria-hidden="true">
          <div class="progress-fill" id="statProgressBar" style="width: <?= (int)$initialData['stats']['completion_rate'] ?>%"></div>
        </div>
      </div>
    </section>

    <!-- Main Layout -->
    <div class="workspace-grid">
      <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

      <!-- Sidebar Filters -->
      <aside class="sidebar" id="sidebar" aria-label="Filter dan kategori">
        <div class="sidebar-header-mobile">
          <strong>Filter Vault</strong>
          <button type="button" class="icon-btn" id="closeSidebarBtn" aria-label="Tutup filter">&times;</button>
        </div>

        <div class="sidebar-section">
          <h2 class="sidebar-title">Tampilan Cepat</h2>
          <div class="nav-list" id="quickFilterList">
            <button type="button" class="nav-item active" data-quick="all">
              <span>Semua Ide</span>
              <span class="badge-count" id="navCountAll"><?= (int)$initialData['stats']['total'] ?></span>
            </button>
            <button type="button" class="nav-item" data-quick="pinned">
              <span>&#9733; Disematkan</span>
              <span class="badge-count" id="navCountPinned"><?= (int)$initialData['stats']['pinned'] ?></span>
            </button>
            <button type="button" class="nav-item" data-quick="high">
              <span>Prioritas Tinggi</span>
              <span class="badge-count" id="navCountHigh"><?= (int)$initialData['stats']['high_priority'] ?></span>
            </button>
          </div>
        </div>

        <div class="sidebar-section">
          <h2 class="sidebar-title">Jenis Ide</h2>
          <div class="chip-grid" id="typeFilterChips">
            <button type="button" class="filter-chip active" data-type="">Semua</button>
            <?php foreach (IDEA_TYPES as $t): ?>
              <button type="button" class="filter-chip" data-type="<?= e($t) ?>">
                <?= e($t) ?>
                <span class="chip-num" data-type-count="<?= e($t) ?>"><?= (int)($initialData['types_count'][$t] ?? 0) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="sidebar-section">
          <h2 class="sidebar-title">Kategori</h2>
          <div class="nav-list" id="categoryFilterList">
            <button type="button" class="nav-item active" data-category="">
              <span>Semua Kategori</span>
              <span class="badge-count"><?= (int)$initialData['stats']['total'] ?></span>
            </button>
            <?php foreach ($initialData['categories'] as $catName => $catCount): ?>
              <button type="button" class="nav-item" data-category="<?= e($catName) ?>">
                <span class="truncate"><?= e($catName) ?></span>
                <span class="badge-count"><?= (int)$catCount ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="sidebar-section sidebar-footer-actions">
          <button type="button" class="btn btn-outline btn-full" id="seedSampleBtn">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v18M3 12h18"/></svg>
            Muat Ide Contoh
          </button>
          <button type="button" class="btn btn-ghost btn-full" id="resetFiltersBtn">Reset Semua Filter</button>
        </div>
      </aside>

      <!-- Main Content -->
      <main class="main-content">
        <!-- Toolbar -->
        <div class="toolbar">
          <div class="search-box">
            <svg class="search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="search" id="searchInput" placeholder="Cari judul, deskripsi, kategori, atau tag... (tekan /)" autocomplete="off">
            <kbd class="kbd-hint">/</kbd>
          </div>

          <div class="toolbar-controls">
            <div class="status-tabs" role="tablist" aria-label="Filter status">
              <button type="button" class="status-tab active" data-status="">Semua</button>
              <?php foreach (IDEA_STATUSES as $st): ?>
                <button type="button" class="status-tab" data-status="<?= e($st) ?>"><?= e($st) ?></button>
              <?php endforeach; ?>
            </div>

            <select id="priorityFilter" class="select-compact" aria-label="Filter prioritas">
              <option value="">Semua Prioritas</option>
              <?php foreach (IDEA_PRIORITIES as $pr): ?>
                <option value="<?= e($pr) ?>">Prioritas: <?= e($pr) ?></option>
              <?php endforeach; ?>
            </select>

            <select id="sortSelect" class="select-compact" aria-label="Urutkan ide">
              <option value="newest">Urut: Terbaru</option>
              <option value="priority">Urut: Prioritas</option>
              <option value="target_date">Urut: Target Tanggal</option>
              <option value="title">Urut: Judul A–Z</option>
            </select>

            <div class="view-switcher" role="group" aria-label="Mode tampilan">
              <button type="button" class="view-btn active" data-view="grid" title="Tampilan Kartu Grid">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
              </button>
              <button type="button" class="view-btn" data-view="kanban" title="Papan Kanban (Drag &amp; Drop)">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="5" height="16" rx="1.5"/><rect x="9.5" y="4" width="5" height="11" rx="1.5"/><rect x="16" y="4" width="5" height="14" rx="1.5"/></svg>
              </button>
              <button type="button" class="view-btn" data-view="table" title="Tampilan Tabel Ringkas">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
              </button>
            </div>
          </div>
        </div>

        <div class="active-filters-bar" id="activeFiltersBar" hidden></div>

        <!-- Dynamic Ideas Container -->
        <div id="ideasContainer" class="ideas-container" aria-live="polite"></div>
      </main>
    </div>
  </div>

  <!-- Create / Edit Modal -->
  <div class="modal-backdrop" id="ideaModal" hidden role="dialog" aria-modal="true" aria-labelledby="ideaModalTitle">
    <div class="modal-card modal-lg">
      <div class="modal-header">
        <div>
          <h2 id="ideaModalTitle">Ide Baru</h2>
          <p class="modal-subtitle">Simpan rincian ide agar siap dieksekusi.</p>
        </div>
        <button type="button" class="icon-btn" data-close-modal="ideaModal" aria-label="Tutup">&times;</button>
      </div>
      <form id="ideaForm" class="modal-body">
        <input type="hidden" id="formId" name="id" value="0">

        <div class="form-group">
          <label for="formTitle">Judul Ide <span class="req">*</span></label>
          <input type="text" id="formTitle" name="title" maxlength="150" required placeholder="Contoh: Aplikasi Kasir UMKM Berbasis Cloud">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label>Jenis</label>
            <div class="pill-selector" id="formTypePills">
              <?php foreach (IDEA_TYPES as $idx => $t): ?>
                <label class="pill-option">
                  <input type="radio" name="type" value="<?= e($t) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                  <span><?= e($t) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="form-group">
            <label>Status</label>
            <div class="pill-selector" id="formStatusPills">
              <?php foreach (IDEA_STATUSES as $idx => $st): ?>
                <label class="pill-option">
                  <input type="radio" name="status" value="<?= e($st) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                  <span><?= e($st) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="form-row-3">
          <div class="form-group">
            <label for="formCategory">Kategori</label>
            <input type="text" id="formCategory" name="category" list="categorySuggestions" maxlength="50" placeholder="Umum / Web / Konten">
            <datalist id="categorySuggestions">
              <?php foreach (array_keys($initialData['categories']) as $catName): ?>
                <option value="<?= e($catName) ?>"></option>
              <?php endforeach; ?>
            </datalist>
          </div>

          <div class="form-group">
            <label for="formPriority">Prioritas</label>
            <select id="formPriority" name="priority">
              <?php foreach (IDEA_PRIORITIES as $pr): ?>
                <option value="<?= e($pr) ?>" <?= $pr === 'Sedang' ? 'selected' : '' ?>><?= e($pr) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="formTargetDate">Target Tanggal</label>
            <input type="date" id="formTargetDate" name="target_date">
          </div>
        </div>

        <div class="form-group">
          <label for="formTags">Tag (pisahkan dengan koma)</label>
          <input type="text" id="formTags" name="tags" maxlength="255" placeholder="docker, php, desain, youtube">
        </div>

        <div class="form-group">
          <label for="formDescription">Deskripsi &amp; Rencana Eksekusi</label>
          <textarea id="formDescription" name="description" rows="4" placeholder="Tuliskan catatan, fitur utama, referensi, atau langkah awal..."></textarea>
        </div>

        <label class="checkbox-row">
          <input type="checkbox" id="formPinned" name="is_pinned" value="1">
          <span>Sematkan ide ini di bagian atas (Favorit)</span>
        </label>

        <div class="modal-footer">
          <button type="button" class="btn btn-ghost" data-close-modal="ideaModal">Batal</button>
          <button type="submit" class="btn btn-primary" id="saveIdeaBtn">Simpan ke Vault</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Detail Preview Modal -->
  <div class="modal-backdrop" id="detailModal" hidden role="dialog" aria-modal="true" aria-labelledby="detailTitle">
    <div class="modal-card">
      <div class="modal-header">
        <div class="detail-badges" id="detailBadges"></div>
        <button type="button" class="icon-btn" data-close-modal="detailModal" aria-label="Tutup">&times;</button>
      </div>
      <div class="modal-body" id="detailBody"></div>
      <div class="modal-footer detail-footer" id="detailFooter"></div>
    </div>
  </div>

  <!-- Delete Confirm Modal -->
  <div class="modal-backdrop" id="deleteModal" hidden role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
    <div class="modal-card modal-sm">
      <div class="modal-header">
        <h2 id="deleteModalTitle">Hapus Ide?</h2>
        <button type="button" class="icon-btn" data-close-modal="deleteModal" aria-label="Tutup">&times;</button>
      </div>
      <div class="modal-body">
        <p id="deleteModalText">Ide yang dihapus tidak dapat dikembalikan.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-close-modal="deleteModal">Batal</button>
        <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Ya, Hapus</button>
      </div>
    </div>
  </div>

  <!-- Server & Docker Info Modal -->
  <div class="modal-backdrop" id="serverModal" hidden role="dialog" aria-modal="true" aria-labelledby="serverModalTitle">
    <div class="modal-card">
      <div class="modal-header">
        <div>
          <h2 id="serverModalTitle">Status Docker Stack</h2>
          <p class="modal-subtitle">Arsitektur Web Server &amp; Database Server</p>
        </div>
        <button type="button" class="icon-btn" data-close-modal="serverModal" aria-label="Tutup">&times;</button>
      </div>
      <div class="modal-body" id="serverModalBody">
        <div class="server-grid">
          <div class="server-node">
            <span class="server-badge">Container: app</span>
            <h3>Web Server</h3>
            <p id="srvWebInfo"><?= e($bootPayload['server']['web_server']) ?> (PHP <?= e(PHP_VERSION) ?>)</p>
          </div>
          <div class="server-node">
            <span class="server-badge">Container: db</span>
            <h3>Database Server</h3>
            <p id="srvDbInfo"><?= e($dbVersion) ?> &bull; DB: <code><?= e($bootPayload['server']['db_name']) ?></code></p>
          </div>
        </div>
        <div class="server-meta" id="srvMetaInfo">Memeriksa status langsung...</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-primary" data-close-modal="serverModal">Tutup</button>
      </div>
    </div>
  </div>

  <div class="toast-region" id="toastRegion" aria-live="polite"></div>

  <script id="boot-data" type="application/json"><?= json_encode($bootPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script src="app.js" defer></script>
</body>
</html>
