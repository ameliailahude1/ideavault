(() => {
  'use strict';

  const bootEl = document.getElementById('boot-data');
  if (!bootEl) return;
  const BOOT = JSON.parse(bootEl.textContent || '{}');

  const state = {
    csrf: BOOT.csrf || '',
    ideas: BOOT.data?.ideas || [],
    stats: BOOT.data?.stats || {},
    categories: BOOT.data?.categories || {},
    typesCount: BOOT.data?.types_count || {},
    view: localStorage.getItem('ideavault_view') || 'grid',
    filters: {
      q: '',
      type: '',
      category: '',
      status: '',
      priority: '',
      pinned: '',
      sort: 'newest',
    },
    quickMode: 'all',
    pendingDeleteId: 0,
    draggedId: 0,
  };

  const els = {
    ideasContainer: document.getElementById('ideasContainer'),
    searchInput: document.getElementById('searchInput'),
    priorityFilter: document.getElementById('priorityFilter'),
    sortSelect: document.getElementById('sortSelect'),
    activeFiltersBar: document.getElementById('activeFiltersBar'),
    categoryFilterList: document.getElementById('categoryFilterList'),
    categorySuggestions: document.getElementById('categorySuggestions'),
    sidebar: document.getElementById('sidebar'),
    sidebarBackdrop: document.getElementById('sidebarBackdrop'),
    toastRegion: document.getElementById('toastRegion'),
  };

  function escapeHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function showToast(message, isError = false) {
    const toast = document.createElement('div');
    toast.className = 'toast' + (isError ? ' error' : '');
    toast.textContent = message;
    els.toastRegion.appendChild(toast);
    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(6px)';
      toast.style.transition = 'all 0.2s ease';
      setTimeout(() => toast.remove(), 220);
    }, 3000);
  }

  function formatDateBadge(dateStr, status) {
    if (!dateStr) return '';
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const target = new Date(dateStr + 'T00:00:00');
    const diffDays = Math.round((target - today) / 86400000);
    let label = dateStr;
    let overdue = false;
    if (status !== 'Selesai') {
      if (diffDays < 0) {
        label = `Terlambat ${Math.abs(diffDays)} hari`;
        overdue = true;
      } else if (diffDays === 0) {
        label = 'Target hari ini';
        overdue = true;
      } else if (diffDays <= 3) {
        label = `${diffDays} hari lagi`;
      }
    }
    return `<span class="date-pill ${overdue ? 'overdue' : ''}" title="Target: ${escapeHtml(dateStr)}">
      <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
      ${escapeHtml(label)}
    </span>`;
  }

  function nextStatus(current) {
    if (current === 'Ide') return 'Proses';
    if (current === 'Proses') return 'Selesai';
    return 'Ide';
  }

  function renderTags(tagsStr) {
    if (!tagsStr) return '';
    const items = tagsStr.split(',').map((t) => t.trim()).filter(Boolean);
    if (!items.length) return '';
    return `<div class="tag-row">${items.map((t) => `<span class="tag-chip">#${escapeHtml(t)}</span>`).join('')}</div>`;
  }

  function applyDashboardPayload(payload) {
    state.ideas = payload.ideas || [];
    state.stats = payload.stats || {};
    state.categories = payload.categories || {};
    state.typesCount = payload.types_count || {};
    renderStats();
    renderSidebarFilters();
    renderActiveFilterTags();
    renderIdeas();
  }

  async function refreshList() {
    const params = new URLSearchParams();
    Object.entries(state.filters).forEach(([k, v]) => {
      if (v) params.set(k, v);
    });
    try {
      const res = await fetch('api.php?' + params.toString());
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || 'Gagal memuat data.');
      applyDashboardPayload(data);
    } catch (err) {
      showToast(err.message, true);
    }
  }

  async function postAction(action, payload = {}) {
    try {
      const res = await fetch('api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': state.csrf,
        },
        body: JSON.stringify({
          action,
          filters: state.filters,
          ...payload,
        }),
      });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || 'Operasi gagal.');
      applyDashboardPayload(data);
      if (data.message) showToast(data.message);
      return data;
    } catch (err) {
      showToast(err.message, true);
      return null;
    }
  }

  function renderStats() {
    const s = state.stats;
    document.getElementById('statTotal').textContent = s.total ?? 0;
    document.getElementById('statIde').textContent = s.ide ?? 0;
    document.getElementById('statProses').textContent = s.proses ?? 0;
    document.getElementById('statSelesai').textContent = s.selesai ?? 0;
    document.getElementById('statPinned').textContent = s.pinned ?? 0;
    document.getElementById('statHigh').textContent = s.high_priority ?? 0;
    const rate = s.completion_rate ?? 0;
    document.getElementById('statRate').textContent = `${rate}%`;
    document.getElementById('statProgressBar').style.width = `${rate}%`;

    document.getElementById('navCountAll').textContent = s.total ?? 0;
    document.getElementById('navCountPinned').textContent = s.pinned ?? 0;
    document.getElementById('navCountHigh').textContent = s.high_priority ?? 0;

    document.querySelectorAll('[data-type-count]').forEach((el) => {
      const typeName = el.getAttribute('data-type-count');
      el.textContent = state.typesCount[typeName] ?? 0;
    });
  }

  function renderSidebarFilters() {
    const cats = state.categories || {};
    const total = state.stats?.total ?? 0;
    const activeCat = state.filters.category;

    let html = `
      <button type="button" class="nav-item ${activeCat === '' ? 'active' : ''}" data-category="">
        <span>Semua Kategori</span>
        <span class="badge-count">${total}</span>
      </button>`;

    Object.entries(cats).forEach(([catName, count]) => {
      html += `
        <button type="button" class="nav-item ${activeCat === catName ? 'active' : ''}" data-category="${escapeHtml(catName)}">
          <span class="truncate">${escapeHtml(catName)}</span>
          <span class="badge-count">${count}</span>
        </button>`;
    });

    els.categoryFilterList.innerHTML = html;

    // Update datalist suggestions
    els.categorySuggestions.innerHTML = Object.keys(cats)
      .map((c) => `<option value="${escapeHtml(c)}"></option>`)
      .join('');
  }

  function renderActiveFilterTags() {
    const chips = [];
    if (state.filters.q) chips.push({ key: 'q', label: `Cari: "${state.filters.q}"` });
    if (state.filters.pinned) chips.push({ key: 'pinned', label: 'Hanya Disematkan' });
    if (state.filters.type) chips.push({ key: 'type', label: `Jenis: ${state.filters.type}` });
    if (state.filters.category) chips.push({ key: 'category', label: `Kategori: ${state.filters.category}` });
    if (state.filters.status) chips.push({ key: 'status', label: `Status: ${state.filters.status}` });
    if (state.filters.priority) chips.push({ key: 'priority', label: `Prioritas: ${state.filters.priority}` });

    if (!chips.length) {
      els.activeFiltersBar.hidden = true;
      els.activeFiltersBar.innerHTML = '';
      return;
    }

    els.activeFiltersBar.hidden = false;
    els.activeFiltersBar.innerHTML = chips
      .map(
        (c) => `
        <span class="active-filter-tag">
          ${escapeHtml(c.label)}
          <button type="button" data-clear-filter="${escapeHtml(c.key)}" aria-label="Hapus filter">&times;</button>
        </span>`
      )
      .join('');
  }

  function renderEmptyState() {
    const hasFilter = Object.entries(state.filters).some(([k, v]) => k !== 'sort' && v !== '');
    return `
      <div class="empty-state">
        <div class="empty-state-icon">
          <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>
        </div>
        <h3>${hasFilter ? 'Tidak ada ide yang cocok dengan filter' : 'Brankas ide masih kosong'}</h3>
        <p>${hasFilter ? 'Coba ubah kata kunci pencarian atau reset filter aktif.' : 'Mulai catat ide project, konten, produk, atau riset pertamamu.'}</p>
        <div class="empty-actions">
          ${hasFilter ? '<button type="button" class="btn btn-outline" id="emptyResetBtn">Reset Filter</button>' : '<button type="button" class="btn btn-outline" id="emptySeedBtn">Muat Ide Contoh</button>'}
          <button type="button" class="btn btn-primary" id="emptyNewBtn">+ Tambah Ide Baru</button>
        </div>
      </div>`;
  }

  function renderGridView(ideas) {
    if (!ideas.length) return renderEmptyState();
    return `<div class="cards-grid">${ideas
      .map((idea) => {
        const pinned = Number(idea.is_pinned) === 1;
        const nextSt = nextStatus(idea.status);
        return `
        <article class="idea-card status-${escapeHtml(idea.status)}" data-id="${idea.id}">
          <div class="card-top">
            <div class="card-badges">
              <span class="badge badge-status-${escapeHtml(idea.status)}">${escapeHtml(idea.status)}</span>
              <span class="badge badge-type">${escapeHtml(idea.type)}</span>
              <span class="badge badge-prio-${escapeHtml(idea.priority)}">${escapeHtml(idea.priority)}</span>
            </div>
            <button type="button" class="pin-btn ${pinned ? 'pinned' : ''}" data-action="pin" data-id="${idea.id}" title="${pinned ? 'Lepas sematan' : 'Sematkan'}">
              ${pinned ? '&#9733;' : '&#9734;'}
            </button>
          </div>

          <div class="card-clickable" data-action="detail" data-id="${idea.id}">
            <h3 class="card-title">${escapeHtml(idea.title)}</h3>
            <p class="card-desc">${escapeHtml(idea.description || 'Belum ada deskripsi.')}</p>
          </div>

          <div class="card-meta">
            <span class="cat-pill">${escapeHtml(idea.category || 'Umum')}</span>
            ${formatDateBadge(idea.target_date, idea.status)}
          </div>

          ${renderTags(idea.tags)}

          <div class="card-actions">
            <button type="button" class="mini-btn" data-action="move" data-id="${idea.id}" data-status="${escapeHtml(nextSt)}" title="Ubah status ke ${escapeHtml(nextSt)}">
              &rarr; ${escapeHtml(nextSt)}
            </button>
            <div class="card-action-group">
              <button type="button" class="mini-btn" data-action="edit" data-id="${idea.id}">Ubah</button>
              <button type="button" class="mini-btn" data-action="duplicate" data-id="${idea.id}" title="Duplikat">Salin</button>
              <button type="button" class="mini-btn danger" data-action="delete" data-id="${idea.id}">Hapus</button>
            </div>
          </div>
        </article>`;
      })
      .join('')}</div>`;
  }

  function renderKanbanView(ideas) {
    const columns = BOOT.statuses || ['Ide', 'Proses', 'Selesai'];
    return `<div class="kanban-board">${columns
      .map((colStatus) => {
        const colIdeas = ideas.filter((i) => i.status === colStatus);
        return `
        <section class="kanban-col" data-kanban-status="${escapeHtml(colStatus)}">
          <div class="kanban-col-head">
            <div class="kanban-col-title">
              <span class="col-dot col-dot-${escapeHtml(colStatus)}"></span>
              <span>${escapeHtml(colStatus)}</span>
            </div>
            <span class="badge-count">${colIdeas.length}</span>
          </div>
          <div class="kanban-list">
            ${
              colIdeas.length
                ? colIdeas
                    .map((idea) => {
                      const pinned = Number(idea.is_pinned) === 1;
                      const nextSt = nextStatus(idea.status);
                      return `
                      <article class="kanban-card" draggable="true" data-id="${idea.id}">
                        <div class="card-top" style="margin-bottom:8px;">
                          <div class="card-badges">
                            <span class="badge badge-type">${escapeHtml(idea.type)}</span>
                            <span class="badge badge-prio-${escapeHtml(idea.priority)}">${escapeHtml(idea.priority)}</span>
                          </div>
                          <button type="button" class="pin-btn ${pinned ? 'pinned' : ''}" data-action="pin" data-id="${idea.id}">${pinned ? '&#9733;' : '&#9734;'}</button>
                        </div>
                        <div class="card-clickable" data-action="detail" data-id="${idea.id}">
                          <h3 class="card-title" style="font-size:0.96rem;">${escapeHtml(idea.title)}</h3>
                        </div>
                        <div class="card-meta" style="margin-top:6px;">
                          <span class="cat-pill">${escapeHtml(idea.category || 'Umum')}</span>
                          ${formatDateBadge(idea.target_date, idea.status)}
                        </div>
                        <div class="card-actions" style="margin-top:10px;padding-top:8px;">
                          <button type="button" class="mini-btn" data-action="move" data-id="${idea.id}" data-status="${escapeHtml(nextSt)}">&rarr; ${escapeHtml(nextSt)}</button>
                          <div class="card-action-group">
                            <button type="button" class="mini-btn" data-action="edit" data-id="${idea.id}">Ubah</button>
                            <button type="button" class="mini-btn danger" data-action="delete" data-id="${idea.id}">Hapus</button>
                          </div>
                        </div>
                      </article>`;
                    })
                    .join('')
                : `<div class="kanban-empty">Seret kartu ke kolom <strong>${escapeHtml(colStatus)}</strong></div>`
            }
          </div>
        </section>`;
      })
      .join('')}</div>`;
  }

  function renderTableView(ideas) {
    if (!ideas.length) return renderEmptyState();
    return `
      <div class="table-wrap">
        <table class="ideas-table">
          <thead>
            <tr>
              <th>Judul &amp; Kategori</th>
              <th>Jenis</th>
              <th>Status</th>
              <th>Prioritas</th>
              <th>Target</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            ${ideas
              .map((idea) => {
                const pinned = Number(idea.is_pinned) === 1;
                return `
                <tr>
                  <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                      <button type="button" class="pin-btn ${pinned ? 'pinned' : ''}" data-action="pin" data-id="${idea.id}">${pinned ? '&#9733;' : '&#9734;'}</button>
                      <div class="card-clickable" data-action="detail" data-id="${idea.id}">
                        <strong style="display:block;">${escapeHtml(idea.title)}</strong>
                        <small style="color:var(--ink-soft);">${escapeHtml(idea.category || 'Umum')}</small>
                      </div>
                    </div>
                  </td>
                  <td><span class="badge badge-type">${escapeHtml(idea.type)}</span></td>
                  <td><span class="badge badge-status-${escapeHtml(idea.status)}">${escapeHtml(idea.status)}</span></td>
                  <td><span class="badge badge-prio-${escapeHtml(idea.priority)}">${escapeHtml(idea.priority)}</span></td>
                  <td>${formatDateBadge(idea.target_date, idea.status) || '<span style="color:var(--ink-soft);">-</span>'}</td>
                  <td>
                    <div class="card-action-group">
                      <button type="button" class="mini-btn" data-action="edit" data-id="${idea.id}">Ubah</button>
                      <button type="button" class="mini-btn danger" data-action="delete" data-id="${idea.id}">Hapus</button>
                    </div>
                  </td>
                </tr>`;
              })
              .join('')}
          </tbody>
        </table>
      </div>`;
  }

  function renderIdeas() {
    if (state.view === 'kanban') {
      els.ideasContainer.innerHTML = renderKanbanView(state.ideas);
      bindKanbanDragDrop();
    } else if (state.view === 'table') {
      els.ideasContainer.innerHTML = renderTableView(state.ideas);
    } else {
      els.ideasContainer.innerHTML = renderGridView(state.ideas);
    }
  }

  function bindKanbanDragDrop() {
    els.ideasContainer.querySelectorAll('.kanban-card[draggable="true"]').forEach((card) => {
      card.addEventListener('dragstart', (ev) => {
        state.draggedId = Number(card.dataset.id);
        card.classList.add('dragging');
        if (ev.dataTransfer) {
          ev.dataTransfer.effectAllowed = 'move';
          ev.dataTransfer.setData('text/plain', String(state.draggedId));
        }
      });
      card.addEventListener('dragend', () => {
        card.classList.remove('dragging');
        els.ideasContainer.querySelectorAll('.kanban-col').forEach((c) => c.classList.remove('drag-over'));
      });
    });

    els.ideasContainer.querySelectorAll('.kanban-col').forEach((col) => {
      col.addEventListener('dragover', (ev) => {
        ev.preventDefault();
        col.classList.add('drag-over');
      });
      col.addEventListener('dragleave', () => {
        col.classList.remove('drag-over');
      });
      col.addEventListener('drop', (ev) => {
        ev.preventDefault();
        col.classList.remove('drag-over');
        const targetStatus = col.dataset.kanbanStatus;
        const id = state.draggedId || Number(ev.dataTransfer?.getData('text/plain') || 0);
        const item = state.ideas.find((i) => Number(i.id) === id);
        if (id && targetStatus && item && item.status !== targetStatus) {
          postAction('move_status', { id, status: targetStatus });
        }
      });
    });
  }

  function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.hidden = false;
  }

  function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.hidden = true;
  }

  function openIdeaFormModal(idea = null) {
    const isEdit = Boolean(idea && idea.id);
    document.getElementById('ideaModalTitle').textContent = isEdit ? 'Ubah Ide' : 'Ide Baru';
    document.getElementById('saveIdeaBtn').textContent = isEdit ? 'Simpan Perubahan' : 'Simpan ke Vault';

    document.getElementById('formId').value = isEdit ? idea.id : 0;
    document.getElementById('formTitle').value = isEdit ? idea.title : '';
    document.getElementById('formCategory').value = isEdit ? idea.category : '';
    document.getElementById('formPriority').value = isEdit ? idea.priority : 'Sedang';
    document.getElementById('formTargetDate').value = isEdit && idea.target_date ? idea.target_date : '';
    document.getElementById('formTags').value = isEdit ? idea.tags || '' : '';
    document.getElementById('formDescription').value = isEdit ? idea.description || '' : '';
    document.getElementById('formPinned').checked = isEdit ? Number(idea.is_pinned) === 1 : false;

    const targetType = isEdit ? idea.type : 'Project';
    document.querySelectorAll('input[name="type"]').forEach((r) => {
      r.checked = r.value === targetType;
    });

    const targetStatus = isEdit ? idea.status : 'Ide';
    document.querySelectorAll('input[name="status"]').forEach((r) => {
      r.checked = r.value === targetStatus;
    });

    openModal('ideaModal');
    setTimeout(() => document.getElementById('formTitle').focus(), 40);
  }

  function openDetailModal(idea) {
    document.getElementById('detailBadges').innerHTML = `
      <span class="badge badge-status-${escapeHtml(idea.status)}">${escapeHtml(idea.status)}</span>
      <span class="badge badge-type">${escapeHtml(idea.type)}</span>
      <span class="badge badge-prio-${escapeHtml(idea.priority)}">Prioritas ${escapeHtml(idea.priority)}</span>
      <span class="cat-pill">${escapeHtml(idea.category || 'Umum')}</span>
    `;

    document.getElementById('detailBody').innerHTML = `
      <h3 class="detail-title" id="detailTitle">${escapeHtml(idea.title)}</h3>
      <div class="detail-desc">${escapeHtml(idea.description || 'Belum ada deskripsi rinci.')}</div>
      ${renderTags(idea.tags)}
      <div class="detail-meta-grid" style="margin-top:14px;">
        <div><strong>Target Tanggal:</strong> ${escapeHtml(idea.target_date || 'Belum ditentukan')}</div>
        <div><strong>Disematkan:</strong> ${Number(idea.is_pinned) === 1 ? 'Ya (Favorit)' : 'Tidak'}</div>
        <div><strong>Dibuat:</strong> ${escapeHtml(idea.created_at || '-')}</div>
        <div><strong>Diperbarui:</strong> ${escapeHtml(idea.updated_at || '-')}</div>
      </div>
    `;

    const nextSt = nextStatus(idea.status);
    document.getElementById('detailFooter').innerHTML = `
      <button type="button" class="btn btn-outline btn-sm" id="detailMoveBtn">Pindah ke ${escapeHtml(nextSt)}</button>
      <div style="display:flex;gap:8px;">
        <button type="button" class="btn btn-danger btn-sm" id="detailDeleteBtn">Hapus</button>
        <button type="button" class="btn btn-primary btn-sm" id="detailEditBtn">Ubah Ide</button>
      </div>
    `;

    document.getElementById('detailMoveBtn').onclick = async () => {
      closeModal('detailModal');
      await postAction('move_status', { id: idea.id, status: nextSt });
    };
    document.getElementById('detailEditBtn').onclick = () => {
      closeModal('detailModal');
      openIdeaFormModal(idea);
    };
    document.getElementById('detailDeleteBtn').onclick = () => {
      closeModal('detailModal');
      promptDelete(idea);
    };

    openModal('detailModal');
  }

  function promptDelete(idea) {
    state.pendingDeleteId = Number(idea.id);
    document.getElementById('deleteModalText').textContent = `Apakah kamu yakin ingin menghapus "${idea.title}"? Tindakan ini tidak bisa dibatalkan.`;
    openModal('deleteModal');
  }

  async function openServerStatusModal() {
    openModal('serverModal');
    const metaEl = document.getElementById('srvMetaInfo');
    metaEl.textContent = 'Mengambil telemetri langsung dari Web Server & Database Server...';
    try {
      const res = await fetch('api.php?action=health');
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || 'Server bermasalah');
      document.getElementById('srvWebInfo').textContent = `${data.web_server} (PHP ${data.php_version})`;
      document.getElementById('srvDbInfo').textContent = `${data.db_server} • Host: ${data.db_host} • DB: ${data.db_name}`;
      metaEl.textContent = `Koneksi aktif & sehat. Total ${data.total_ideas} ide tersimpan di MariaDB.`;
    } catch (err) {
      metaEl.textContent = `Gagal terhubung ke database: ${err.message}`;
    }
  }

  function resetAllFilters() {
    state.filters = {
      q: '',
      type: '',
      category: '',
      status: '',
      priority: '',
      pinned: '',
      sort: 'newest',
    };
    state.quickMode = 'all';
    els.searchInput.value = '';
    els.priorityFilter.value = '';
    els.sortSelect.value = 'newest';
    syncFilterControlsUI();
    refreshList();
  }

  function syncFilterControlsUI() {
    document.querySelectorAll('#quickFilterList .nav-item').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.quick === state.quickMode);
    });
    document.querySelectorAll('#typeFilterChips .filter-chip').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.type === state.filters.type);
    });
    document.querySelectorAll('.status-tab').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.status === state.filters.status);
    });
  }

  // Event Listeners
  document.getElementById('newIdeaBtn').addEventListener('click', () => openIdeaFormModal());

  document.getElementById('ideaForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const formData = new FormData(ev.target);
    const payload = {
      id: Number(formData.get('id') || 0),
      title: formData.get('title'),
      type: formData.get('type'),
      status: formData.get('status'),
      category: formData.get('category'),
      priority: formData.get('priority'),
      target_date: formData.get('target_date'),
      tags: formData.get('tags'),
      description: formData.get('description'),
      is_pinned: document.getElementById('formPinned').checked ? 1 : 0,
    };
    const res = await postAction('save', payload);
    if (res) closeModal('ideaModal');
  });

  document.getElementById('confirmDeleteBtn').addEventListener('click', async () => {
    if (!state.pendingDeleteId) return;
    const res = await postAction('delete', { id: state.pendingDeleteId });
    if (res) {
      state.pendingDeleteId = 0;
      closeModal('deleteModal');
    }
  });

  document.getElementById('seedSampleBtn').addEventListener('click', () => postAction('seed'));
  document.getElementById('resetFiltersBtn').addEventListener('click', resetAllFilters);
  document.getElementById('serverStatusBtn').addEventListener('click', openServerStatusModal);

  // Theme Toggle
  document.getElementById('themeToggleBtn').addEventListener('click', () => {
    const html = document.documentElement;
    const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('ideavault_theme', next);
  });

  // Export Dropdown
  const exportDropdown = document.getElementById('exportDropdown');
  document.getElementById('exportMenuBtn').addEventListener('click', (ev) => {
    ev.stopPropagation();
    exportDropdown.classList.toggle('open');
  });
  document.addEventListener('click', () => exportDropdown.classList.remove('open'));

  // Search (debounced)
  let searchTimer = null;
  els.searchInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      state.filters.q = els.searchInput.value.trim();
      refreshList();
    }, 220);
  });

  // Priority & Sort
  els.priorityFilter.addEventListener('change', () => {
    state.filters.priority = els.priorityFilter.value;
    refreshList();
  });
  els.sortSelect.addEventListener('change', () => {
    state.filters.sort = els.sortSelect.value;
    refreshList();
  });

  // Status tabs
  document.querySelectorAll('.status-tab').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.filters.status = btn.dataset.status || '';
      syncFilterControlsUI();
      refreshList();
    });
  });

  // View Switcher
  document.querySelectorAll('.view-btn').forEach((btn) => {
    btn.classList.toggle('active', btn.dataset.view === state.view);
    btn.addEventListener('click', () => {
      state.view = btn.dataset.view;
      localStorage.setItem('ideavault_view', state.view);
      document.querySelectorAll('.view-btn').forEach((b) => b.classList.toggle('active', b === btn));
      renderIdeas();
    });
  });

  // Quick Filters
  document.getElementById('quickFilterList').addEventListener('click', (ev) => {
    const btn = ev.target.closest('[data-quick]');
    if (!btn) return;
    const mode = btn.dataset.quick;
    state.quickMode = mode;
    state.filters.pinned = mode === 'pinned' ? '1' : '';
    state.filters.priority = mode === 'high' ? 'Tinggi' : '';
    els.priorityFilter.value = state.filters.priority;
    syncFilterControlsUI();
    refreshList();
  });

  // Type Chips
  document.getElementById('typeFilterChips').addEventListener('click', (ev) => {
    const btn = ev.target.closest('[data-type]');
    if (!btn) return;
    state.filters.type = btn.dataset.type || '';
    syncFilterControlsUI();
    refreshList();
  });

  // Category List
  els.categoryFilterList.addEventListener('click', (ev) => {
    const btn = ev.target.closest('[data-category]');
    if (!btn) return;
    state.filters.category = btn.dataset.category || '';
    refreshList();
  });

  // Clear single active filter chip
  els.activeFiltersBar.addEventListener('click', (ev) => {
    const btn = ev.target.closest('[data-clear-filter]');
    if (!btn) return;
    const key = btn.dataset.clearFilter;
    state.filters[key] = '';
    if (key === 'q') els.searchInput.value = '';
    if (key === 'priority') {
      els.priorityFilter.value = '';
      if (state.quickMode === 'high') state.quickMode = 'all';
    }
    if (key === 'pinned' && state.quickMode === 'pinned') state.quickMode = 'all';
    syncFilterControlsUI();
    refreshList();
  });

  // Ideas Container Delegated Actions
  els.ideasContainer.addEventListener('click', (ev) => {
    if (ev.target.id === 'emptyResetBtn') {
      resetAllFilters();
      return;
    }
    if (ev.target.id === 'emptySeedBtn') {
      postAction('seed');
      return;
    }
    if (ev.target.id === 'emptyNewBtn') {
      openIdeaFormModal();
      return;
    }

    const trigger = ev.target.closest('[data-action]');
    if (!trigger) return;
    const action = trigger.dataset.action;
    const id = Number(trigger.dataset.id || 0);
    const idea = state.ideas.find((i) => Number(i.id) === id);
    if (!idea) return;

    if (action === 'detail') openDetailModal(idea);
    else if (action === 'edit') openIdeaFormModal(idea);
    else if (action === 'pin') postAction('toggle_pin', { id });
    else if (action === 'duplicate') postAction('duplicate', { id });
    else if (action === 'move') postAction('move_status', { id, status: trigger.dataset.status });
    else if (action === 'delete') promptDelete(idea);
  });

  // Close Modals
  document.querySelectorAll('[data-close-modal]').forEach((btn) => {
    btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
  });
  document.querySelectorAll('.modal-backdrop').forEach((backdrop) => {
    backdrop.addEventListener('click', (ev) => {
      if (ev.target === backdrop) backdrop.hidden = true;
    });
  });

  // Mobile Sidebar
  const toggleSidebar = (open) => {
    els.sidebar.classList.toggle('open', open);
    els.sidebarBackdrop.classList.toggle('open', open);
  };
  document.getElementById('mobileSidebarBtn').addEventListener('click', () => toggleSidebar(true));
  document.getElementById('closeSidebarBtn').addEventListener('click', () => toggleSidebar(false));
  els.sidebarBackdrop.addEventListener('click', () => toggleSidebar(false));

  // Keyboard shortcuts
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') {
      document.querySelectorAll('.modal-backdrop').forEach((m) => {
        m.hidden = true;
      });
      toggleSidebar(false);
    }
    const tag = (document.activeElement?.tagName || '').toLowerCase();
    if (ev.key === '/' && tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
      ev.preventDefault();
      els.searchInput.focus();
    }
  });

  // Initial Render
  renderStats();
  renderSidebarFilters();
  renderActiveFilterTags();
  renderIdeas();
})();
