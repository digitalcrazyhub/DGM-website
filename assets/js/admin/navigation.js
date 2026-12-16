import { apiRequest, buildQuery, requireAuthenticated } from './api.js';
import {
  CORE_PUBLIC_SLUGS,
  confirmDialog,
  esc,
  initAdminShell,
  renderEmpty,
  renderError,
  renderLoading,
  showToast,
} from './shell.js';

function sortItemsTree(items) {
  const sorted = [...items].sort((a, b) => Number(a.display_order) - Number(b.display_order) || Number(a.id) - Number(b.id));
  const topLevel = sorted.filter((it) => !it.parent_id);
  const childrenByParent = new Map();
  for (const it of sorted) {
    if (it.parent_id) {
      const pid = Number(it.parent_id);
      if (!childrenByParent.has(pid)) childrenByParent.set(pid, []);
      childrenByParent.get(pid).push(it);
    }
  }
  const flattened = [];
  for (const parent of topLevel) {
    flattened.push({ item: parent, depth: 0, siblings: topLevel });
    const kids = childrenByParent.get(Number(parent.id)) || [];
    for (const kid of kids) {
      flattened.push({ item: kid, depth: 1, siblings: kids });
    }
  }
  // Attach any orphaned deeper items cleanly
  const seen = new Set(flattened.map((row) => Number(row.item.id)));
  for (const rest of sorted) {
    if (!seen.has(Number(rest.id))) {
      flattened.push({ item: rest, depth: 1, siblings: sorted });
    }
  }
  return flattened;
}

initAdminShell({
  activeNav: 'navigation',
  title: 'Navigation Menu Builder',
  eyebrow: 'Site Menus & Parent-Child Links',
  breadcrumbs: [{ label: 'Navigation' }],
  requiredCapabilities: ['cms.navigation.view'],
  onReady: async ({ body, hasCapability }) => {
    const canManage = hasCapability('cms.navigation.manage');
    const canViewPages = hasCapability('cms.pages.manage');

    const state = {
      menus: [],
      selectedMenuId: null,
      items: [],
      pages: [],
      editingItemId: null,
    };

    const approvedUrls = CORE_PUBLIC_SLUGS.map((slug) => ({
      slug,
      url: slug === 'index' ? '/index.html' : `/${slug}.html`,
    }));

    const loadPagesIfAllowed = async () => {
      if (!canViewPages) return;
      try {
        const res = await apiRequest('/admin/cms/pages.php');
        state.pages = Array.isArray(res.pages) ? res.pages : [];
      } catch {
        state.pages = [];
      }
    };

    const loadMenus = async () => {
      renderLoading(body, 'Loading navigation menus...');
      try {
        const [navRes] = await Promise.all([
          apiRequest('/admin/cms/navigation.php'),
          loadPagesIfAllowed(),
        ]);
        const groups = Array.isArray(navRes.navigation) ? navRes.navigation : [];
        state.menus = groups.map((g) => g.menu);
        if (!state.selectedMenuId && groups.length > 0) {
          state.selectedMenuId = Number(groups[0].menu.id);
        }
        const activeGroup = groups.find((g) => Number(g.menu.id) === state.selectedMenuId) || groups[0] || null;
        state.selectedMenuId = activeGroup ? Number(activeGroup.menu.id) : null;
        state.items = activeGroup ? (activeGroup.items || []) : [];
        renderWorkspace();
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(body, error.message || 'Could not load navigation menus.');
      }
    };

    const loadMenuDetail = async (menuId) => {
      try {
        const res = await apiRequest(`/admin/cms/navigation-detail.php${buildQuery({ id: menuId })}`);
        state.selectedMenuId = Number(menuId);
        state.items = Array.isArray(res.items) ? res.items : [];
        state.editingItemId = null;
        renderWorkspace();
      } catch (error) {
        if (!requireAuthenticated(error)) showToast(error.message || 'Could not switch menu.', 'error');
      }
    };

    const renderWorkspace = () => {
      const currentMenu = state.menus.find((m) => Number(m.id) === state.selectedMenuId) || null;
      const orderedTree = sortItemsTree(state.items);
      const editItem = state.editingItemId
        ? state.items.find((i) => Number(i.id) === state.editingItemId) || null
        : null;

      body.innerHTML = `
        <div class="admin-alert">
          Preserve approved public URLs when modifying top-level navigation items. Circular nesting and deleting parent items with active children are prevented by server validation.
        </div>

        <section class="admin-panel">
          <div class="admin-toolbar">
            <div class="admin-field">
              <label for="nav-menu-select">Active Navigation Menu</label>
              <select id="nav-menu-select" class="admin-select">
                ${state.menus.length === 0 ? '<option value="">No menus found</option>' : state.menus.map((m) => `<option value="${esc(m.id)}" ${Number(m.id) === state.selectedMenuId ? 'selected' : ''}>${esc(m.name)} (${esc(m.slug)})</option>`).join('')}
              </select>
            </div>
            ${canManage && currentMenu ? `
              <form id="nav-menu-rename" class="admin-btn-group">
                <input id="nav-m-name" type="text" class="admin-input" value="${esc(currentMenu.name)}" aria-label="Menu name" required>
                <input id="nav-m-slug" type="text" class="admin-input" value="${esc(currentMenu.slug)}" aria-label="Menu slug" required>
                <button type="submit" class="admin-btn admin-btn--secondary">Update Menu</button>
              </form>
            ` : ''}
          </div>
          ${canManage ? `
            <form id="nav-menu-create" class="admin-item-card">
              <h3>Create Additional Menu</h3>
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="new-m-name">Menu Name</label>
                  <input id="new-m-name" name="name" type="text" required placeholder="e.g. Quick Header Utility">
                </div>
                <div class="admin-field">
                  <label for="new-m-slug">Menu Slug</label>
                  <input id="new-m-slug" name="slug" type="text" required placeholder="utility-header">
                </div>
              </div>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm">+ Create Menu</button>
              </div>
            </form>
          ` : ''}
        </section>

        <div class="admin-split">
          <section class="admin-panel">
            <div class="admin-panel__head">
              <h2>Menu Items (${esc(state.items.length)})</h2>
              ${canManage && state.editingItemId ? '<button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="nav-new-item-mode">+ Add New Item</button>' : ''}
            </div>
            <div id="nav-tree-host">
              ${orderedTree.length === 0 ? '<div class="admin-state">This menu has no navigation items yet.</div>' : `
                <div class="admin-list-stack">
                  ${orderedTree.map(({ item, depth, siblings }) => {
                    const idxInSiblings = siblings.findIndex((s) => Number(s.id) === Number(item.id));
                    return `
                      <article class="admin-item-card ${depth > 0 ? 'admin-tree-child' : ''}">
                        <div class="admin-item-card__head">
                          <div>
                            <strong>${esc(item.label)}</strong>
                            <div class="admin-muted"><code>${esc(item.url)}</code> • Order #${esc(item.display_order)}</div>
                          </div>
                          <div class="admin-btn-group">
                            <span class="admin-badge ${item.is_active ? 'admin-badge--success' : 'admin-badge--archived'}">${item.is_active ? 'Active' : 'Disabled'}</span>
                            ${item.target_blank ? '<span class="admin-badge">New Tab</span>' : ''}
                          </div>
                        </div>
                        ${canManage ? `
                          <div class="admin-btn-group">
                            <button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-ni-edit="${esc(item.id)}">Edit</button>
                            <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-ni-toggle="${esc(item.id)}">${item.is_active ? 'Disable' : 'Enable'}</button>
                            <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-ni-move="up" data-ni-id="${esc(item.id)}" ${idxInSiblings <= 0 ? 'disabled' : ''}>Up</button>
                            <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-ni-move="down" data-ni-id="${esc(item.id)}" ${idxInSiblings >= siblings.length - 1 ? 'disabled' : ''}>Down</button>
                            <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-ni-del="${esc(item.id)}">Delete</button>
                          </div>
                        ` : ''}
                      </article>
                    `;
                  }).join('')}
                </div>
              `}
            </div>
          </section>

          <section class="admin-panel">
            <h2>${editItem ? `Edit Menu Item #${esc(editItem.id)}` : 'Add Navigation Item'}</h2>
            ${!canManage ? '<p class="admin-muted">Your role grants read-only access to website navigation (`cms.navigation.view`).</p>' : `
              <form id="nav-item-form" class="admin-form">
                <div class="admin-field">
                  <label for="ni-label">Menu Label *</label>
                  <input id="ni-label" name="label" type="text" required maxlength="120" value="${esc(editItem?.label || '')}" placeholder="e.g. Services">
                </div>
                <div class="admin-field">
                  <label for="ni-approved-pick">Quick-fill Approved Public URL</label>
                  <select id="ni-approved-pick" class="admin-select">
                    <option value="">Select approved URL (optional helper)...</option>
                    ${approvedUrls.map((u) => `<option value="${esc(u.url)}">${esc(u.url)} (${esc(u.slug)})</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ni-url">Destination URL *</label>
                  <input id="ni-url" name="url" type="text" required maxlength="255" value="${esc(editItem?.url || '')}" placeholder="/services.html">
                </div>
                <div class="admin-field">
                  <label for="ni-parent">Parent Menu Item (optional nesting)</label>
                  <select id="ni-parent" name="parent_id">
                    <option value="">Top-Level Menu Item</option>
                    ${state.items.filter((cand) => !editItem || Number(cand.id) !== Number(editItem.id)).map((cand) => `
                      <option value="${esc(cand.id)}" ${Number(editItem?.parent_id) === Number(cand.id) ? 'selected' : ''}>${esc(cand.label)} (${esc(cand.url)})</option>
                    `).join('')}
                  </select>
                </div>
                ${state.pages.length > 0 ? `
                  <div class="admin-field">
                    <label for="ni-page">Linked CMS Page ID (optional)</label>
                    <select id="ni-page" name="page_id">
                      <option value="">None (custom URL)</option>
                      ${state.pages.map((pg) => `<option value="${esc(pg.id)}" ${Number(editItem?.page_id) === Number(pg.id) ? 'selected' : ''}>${esc(pg.title)} (/${esc(pg.slug)})</option>`).join('')}
                    </select>
                  </div>
                ` : ''}
                <div class="admin-field">
                  <label for="ni-order">Display Order</label>
                  <input id="ni-order" name="display_order" type="number" min="0" max="255" value="${esc(editItem?.display_order ?? state.items.length)}">
                </div>
                <div class="admin-field">
                  <label class="admin-check-row" for="ni-active">
                    <input id="ni-active" name="is_active" type="checkbox" ${editItem ? (editItem.is_active ? 'checked' : '') : 'checked'}>
                    <span>Enabled on public menu</span>
                  </label>
                  <label class="admin-check-row" for="ni-blank">
                    <input id="ni-blank" name="target_blank" type="checkbox" ${editItem?.target_blank ? 'checked' : ''}>
                    <span>Open link in new tab</span>
                  </label>
                </div>
                <p id="ni-msg" class="admin-message" aria-live="polite"></p>
                <div class="admin-btn-group">
                  <button type="submit" class="admin-btn admin-btn--primary" id="ni-submit">${editItem ? 'Save Menu Item' : 'Add Menu Item'}</button>
                  ${editItem ? '<button type="button" class="admin-btn admin-btn--secondary" id="ni-cancel">Cancel Edit</button>' : ''}
                </div>
              </form>
            `}
          </section>
        </div>
      `;

      body.querySelector('#nav-menu-select').addEventListener('change', (e) => {
        const val = Number(e.target.value);
        if (val > 0) loadMenuDetail(val);
      });

      body.querySelector('#nav-menu-rename')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!currentMenu) return;
        const name = body.querySelector('#nav-m-name').value.trim();
        const slug = body.querySelector('#nav-m-slug').value.trim();
        try {
          await apiRequest('/admin/cms/menu-update.php', {
            method: 'PATCH',
            body: { id: currentMenu.id, name, slug },
          });
          showToast('Menu updated.', 'success');
          await loadMenus();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Menu update failed.', 'error');
        }
      });

      body.querySelector('#nav-menu-create')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(event.currentTarget);
        try {
          const res = await apiRequest('/admin/cms/menu-create.php', {
            method: 'POST',
            body: {
              name: String(fd.get('name') || '').trim(),
              slug: String(fd.get('slug') || '').trim(),
            },
          });
          showToast('Navigation menu created.', 'success');
          state.selectedMenuId = Number(res.menu_id || state.selectedMenuId);
          await loadMenus();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Menu creation failed.', 'error');
        }
      });

      body.querySelector('#nav-new-item-mode')?.addEventListener('click', () => {
        state.editingItemId = null;
        renderWorkspace();
      });

      for (const btn of body.querySelectorAll('[data-ni-edit]')) {
        btn.addEventListener('click', () => {
          state.editingItemId = Number(btn.getAttribute('data-ni-edit'));
          renderWorkspace();
        });
      }

      for (const btn of body.querySelectorAll('[data-ni-toggle]')) {
        btn.addEventListener('click', async () => {
          const id = Number(btn.getAttribute('data-ni-toggle'));
          const item = state.items.find((i) => Number(i.id) === id);
          if (!item) return;
          try {
            await apiRequest('/admin/cms/navigation-item-update.php', {
              method: 'PATCH',
              body: { id, is_active: item.is_active ? 0 : 1 },
            });
            showToast(`Item "${item.label}" ${item.is_active ? 'disabled' : 'enabled'}.`, 'success');
            await loadMenuDetail(state.selectedMenuId);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Status toggle failed.', 'error');
          }
        });
      }

      for (const btn of body.querySelectorAll('[data-ni-move]')) {
        btn.addEventListener('click', async () => {
          const dir = btn.getAttribute('data-ni-move');
          const id = Number(btn.getAttribute('data-ni-id'));
          const entry = orderedTree.find((row) => Number(row.item.id) === id);
          if (!entry) return;
          const sibs = [...entry.siblings];
          const idx = sibs.findIndex((s) => Number(s.id) === id);
          const swapIdx = dir === 'up' ? idx - 1 : idx + 1;
          if (swapIdx < 0 || swapIdx >= sibs.length) return;
          const [moved] = sibs.splice(idx, 1);
          sibs.splice(swapIdx, 0, moved);
          const payload = sibs.map((it, i) => ({ id: Number(it.id), display_order: i + 1 }));
          try {
            await apiRequest('/admin/cms/navigation-reorder.php', {
              method: 'POST',
              body: { menu_id: state.selectedMenuId, items: payload },
            });
            showToast('Navigation order saved.', 'success');
            await loadMenuDetail(state.selectedMenuId);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Reorder failed.', 'error');
          }
        });
      }

      for (const btn of body.querySelectorAll('[data-ni-del]')) {
        btn.addEventListener('click', async () => {
          const id = Number(btn.getAttribute('data-ni-del'));
          const item = state.items.find((i) => Number(i.id) === id);
          if (!item) return;
          const ok = await confirmDialog({
            title: 'Delete Navigation Item',
            message: `Delete "${item.label}" from this navigation menu?`,
            confirmLabel: 'Delete Item',
            dangerous: true,
          });
          if (!ok) return;
          try {
            await apiRequest('/admin/cms/navigation-item-delete.php', {
              method: 'DELETE',
              body: { id },
            });
            showToast('Navigation item deleted.', 'success');
            await loadMenuDetail(state.selectedMenuId);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Delete failed.', 'error');
          }
        });
      }

      const approvedPick = body.querySelector('#ni-approved-pick');
      const urlInp = body.querySelector('#ni-url');
      if (approvedPick && urlInp) {
        approvedPick.addEventListener('change', () => {
          if (approvedPick.value) {
            urlInp.value = approvedPick.value;
          }
        });
      }

      body.querySelector('#ni-cancel')?.addEventListener('click', () => {
        state.editingItemId = null;
        renderWorkspace();
      });

      body.querySelector('#nav-item-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!state.selectedMenuId) return;
        const msgEl = body.querySelector('#ni-msg');
        msgEl.textContent = '';

        const fd = new FormData(event.currentTarget);
        const parentRaw = String(fd.get('parent_id') || '').trim();
        const pageRaw = String(fd.get('page_id') || '').trim();
        const payload = {
          label: String(fd.get('label') || '').trim(),
          url: String(fd.get('url') || '').trim(),
          parent_id: parentRaw !== '' ? Number(parentRaw) : null,
          page_id: pageRaw !== '' ? Number(pageRaw) : null,
          display_order: Number(fd.get('display_order') || 0),
          is_active: fd.get('is_active') ? 1 : 0,
          target_blank: fd.get('target_blank') ? 1 : 0,
        };

        const btn = body.querySelector('#ni-submit');
        btn.disabled = true;
        try {
          if (editItem) {
            payload.id = editItem.id;
            await apiRequest('/admin/cms/navigation-item-update.php', { method: 'PATCH', body: payload });
            showToast('Navigation item updated.', 'success');
          } else {
            payload.menu_id = state.selectedMenuId;
            await apiRequest('/admin/cms/navigation-item-create.php', { method: 'POST', body: payload });
            showToast('Navigation item added.', 'success');
          }
          state.editingItemId = null;
          await loadMenuDetail(state.selectedMenuId);
        } catch (error) {
          if (!requireAuthenticated(error)) {
            msgEl.textContent = error.message || 'Could not save navigation item.';
          }
          btn.disabled = false;
        }
      });
    };

    await loadMenus();
  },
});
