import { apiRequest, requireAuthenticated } from './api.js';
import {
  confirmDialog,
  esc,
  initAdminShell,
  renderEmpty,
  renderError,
  renderLoading,
  showToast,
} from './shell.js';

initAdminShell({
  activeNav: 'footer',
  title: 'Footer Columns & Business Contact',
  eyebrow: 'Global Footer Architecture',
  breadcrumbs: [{ label: 'Footer Builder' }],
  requiredCapabilities: ['cms.footer.view'],
  onReady: async ({ body, hasCapability }) => {
    const canManageFooter = hasCapability('cms.footer.manage');
    const canManageSettings = hasCapability('cms.settings.manage');

    const state = {
      groups: [],
      maxColumns: 2,
      contactSettings: {},
    };

    const loadAll = async () => {
      renderLoading(body, 'Loading footer columns, links, and contact settings...');
      try {
        const footerPromise = apiRequest('/admin/cms/footer.php');
        const settingsPromise = canManageSettings
          ? apiRequest('/admin/cms/settings.php')
          : Promise.resolve({ settings: [] });
        const [fRes, sRes] = await Promise.all([footerPromise, settingsPromise]);
        state.groups = Array.isArray(fRes.footer) ? fRes.footer : [];
        state.maxColumns = Number(fRes.max_columns || 2);
        const settingsList = Array.isArray(sRes.settings) ? sRes.settings : [];
        state.contactSettings = Object.fromEntries(settingsList.map((s) => [s.setting_key, s.setting_value]));
        renderWorkspace();
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(body, error.message || 'Unable to load footer data.');
      }
    };

    const commitReorder = async (groups) => {
      const columnsPayload = groups.map((g, colIdx) => ({
        id: Number(g.column.id),
        display_order: colIdx + 1,
        links: (g.links || []).map((l, lIdx) => ({
          id: Number(l.id),
          display_order: lIdx + 1,
        })),
      }));
      try {
        await apiRequest('/admin/cms/footer-reorder.php', {
          method: 'POST',
          body: { columns: columnsPayload },
        });
        showToast('Footer layout order saved.', 'success');
        await loadAll();
      } catch (error) {
        if (!requireAuthenticated(error)) showToast(error.message || 'Reorder failed.', 'error');
      }
    };

    const renderWorkspace = () => {
      const colCount = state.groups.length;
      const limitReached = colCount >= state.maxColumns;
      const hasExcessColumns = colCount > state.maxColumns;

      body.innerHTML = `
        <div class="admin-alert">
          The approved 4-column desktop footer reserves Column 1 for DGM Brand Identity and Column 4 for Verified Chennai Office details, supporting up to <strong>${esc(state.maxColumns)} dynamic link columns</strong> (Columns 2 &amp; 3). When no dynamic columns are defined, the approved static Company and Our 9 Services columns remain active. Note: Dedicated social profile URL keys (Facebook, Instagram, LinkedIn) are not present in <code>CmsDesignSettingsService::ALLOWED_SETTING_KEYS</code> and require schema/allowlist updates before persistence; footer links with external social URLs can still be placed inside footer link columns if desired.
        </div>

        ${hasExcessColumns ? `
          <div class="admin-alert admin-alert--warning" role="alert">
            Only the first ${esc(state.maxColumns)} ordered columns render on the public website footer. Delete or consolidate excess columns below so admin configuration matches public output.
          </div>
        ` : ''}

        <section class="admin-panel">
          <div class="admin-panel__head">
            <h2>Footer Columns & Links (${esc(colCount)} / ${esc(state.maxColumns)} dynamic slots)</h2>
          </div>

          ${colCount === 0 ? '<div class="admin-state">No custom dynamic footer columns created yet; public fallback columns remain active.</div>' : `
            <div class="admin-list-stack">
              ${state.groups.map((g, colIdx) => {
                const col = g.column;
                const links = Array.isArray(g.links) ? g.links : [];
                const isOverLimitSlot = colIdx >= state.maxColumns;
                return `
                  <article class="admin-item-card">
                    <div class="admin-item-card__head">
                      <div>
                        <strong>Column #${esc(colIdx + 1)}: ${esc(col.title)}</strong>
                        <span class="admin-muted"> • ${esc(links.length)} link(s)</span>
                        ${isOverLimitSlot ? '<span class="admin-badge admin-badge--warning">Inactive on public site</span>' : ''}
                      </div>
                      ${canManageFooter ? `
                        <div class="admin-btn-group">
                          <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-col-move="up" data-col-idx="${esc(colIdx)}" ${colIdx === 0 ? 'disabled' : ''}>Move Column Up</button>
                          <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-col-move="down" data-col-idx="${esc(colIdx)}" ${colIdx === state.groups.length - 1 ? 'disabled' : ''}>Move Column Down</button>
                          <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-col-del="${esc(col.id)}" ${links.length > 0 ? 'disabled' : ''}>Delete Column</button>
                        </div>
                      ` : ''}
                    </div>

                    ${canManageFooter ? `
                      <form class="admin-btn-group" data-col-rename="${esc(col.id)}">
                        <input type="text" name="title" class="admin-input" required maxlength="100" value="${esc(col.title)}" aria-label="Column title">
                        <input type="hidden" name="display_order" value="${esc(col.display_order)}">
                        <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm">Rename Column</button>
                      </form>
                    ` : ''}

                    <div class="admin-list-stack">
                      ${links.length === 0 ? '<p class="admin-muted">No links in this column.</p>' : links.map((link, lIdx) => `
                        <div class="admin-item-card">
                          <div class="admin-item-card__head">
                            <div>
                              <strong>${esc(link.label)}</strong>
                              <span class="admin-muted"> -> <code>${esc(link.url)}</code></span>
                            </div>
                            ${canManageFooter ? `
                              <div class="admin-btn-group">
                                <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-link-move="up" data-col-idx="${esc(colIdx)}" data-link-idx="${esc(lIdx)}" ${lIdx === 0 ? 'disabled' : ''}>Up</button>
                                <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-link-move="down" data-col-idx="${esc(colIdx)}" data-link-idx="${esc(lIdx)}" ${lIdx === links.length - 1 ? 'disabled' : ''}>Down</button>
                                <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-link-del="${esc(link.id)}">Delete Link</button>
                              </div>
                            ` : ''}
                          </div>
                          ${canManageFooter ? `
                            <form class="admin-form-grid" data-link-edit="${esc(link.id)}">
                              <div class="admin-field">
                                <label>Label</label>
                                <input name="label" type="text" required maxlength="120" value="${esc(link.label)}">
                              </div>
                              <div class="admin-field">
                                <label>URL</label>
                                <input name="url" type="text" required maxlength="255" value="${esc(link.url)}">
                              </div>
                              <input name="display_order" type="hidden" value="${esc(link.display_order)}">
                              <div class="admin-btn-group">
                                <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Save Link</button>
                              </div>
                            </form>
                          ` : ''}
                        </div>
                      `).join('')}
                    </div>

                    ${canManageFooter ? `
                      <form class="admin-form-grid" data-link-add="${esc(col.id)}">
                        <div class="admin-field">
                          <label>New Link Label</label>
                          <input name="label" type="text" required maxlength="120" placeholder="e.g. Privacy Policy">
                        </div>
                        <div class="admin-field">
                          <label>New Link URL</label>
                          <input name="url" type="text" required maxlength="255" placeholder="/privacy-policy.html">
                        </div>
                        <div class="admin-btn-group">
                          <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm">+ Add Link</button>
                        </div>
                      </form>
                    ` : ''}
                  </article>
                `;
              }).join('')}
            </div>
          `}

          ${canManageFooter ? `
            <form id="ft-create-col" class="admin-item-card">
              <h3>Add Footer Column</h3>
              ${limitReached ? `
                <p class="admin-alert" id="ft-limit-notice">
                  Maximum of ${esc(state.maxColumns)} dynamic footer columns reached (matching the approved 4-column footer grid). Rename existing columns, reorder them, or delete an unused column to add another.
                </p>
              ` : ''}
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="ft-new-col-title">Column Title *</label>
                  <input id="ft-new-col-title" name="title" type="text" required maxlength="100" placeholder="e.g. Core Services" ${limitReached ? 'disabled' : ''}>
                </div>
              </div>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--primary" id="ft-create-btn" ${limitReached ? 'disabled' : ''}>+ Add Column</button>
              </div>
            </form>
          ` : ''}
        </section>

        <section class="admin-panel">
          <h2>Footer Business Contact Information</h2>
          ${!canManageSettings ? '<p class="admin-muted">Editing global contact details requires the <code>cms.settings.manage</code> (Super Admin) capability.</p>' : `
            <form id="ft-contact-form" class="admin-form">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="fc-email">Support Email</label>
                  <input id="fc-email" name="support_email" type="email" maxlength="160" value="${esc(state.contactSettings.support_email || '')}">
                </div>
                <div class="admin-field">
                  <label for="fc-phone">Contact Phone</label>
                  <input id="fc-phone" name="contact_phone" type="text" maxlength="60" value="${esc(state.contactSettings.contact_phone || '')}">
                </div>
                <div class="admin-field">
                  <label for="fc-hours">Business Hours</label>
                  <input id="fc-hours" name="business_hours" type="text" maxlength="160" value="${esc(state.contactSettings.business_hours || '')}">
                </div>
                <div class="admin-field admin-field--full">
                  <label for="fc-addr">Business Address</label>
                  <textarea id="fc-addr" name="business_address" maxlength="500">${esc(state.contactSettings.business_address || '')}</textarea>
                </div>
              </div>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--primary" id="fc-save">Save Footer Contact Settings</button>
              </div>
            </form>
          `}
        </section>
      `;

      body.querySelector('#ft-create-col')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.groups.length >= state.maxColumns) {
          showToast(`Maximum of ${state.maxColumns} dynamic footer columns is supported by the approved 4-column footer layout.`, 'error');
          return;
        }
        const title = body.querySelector('#ft-new-col-title').value.trim();
        try {
          await apiRequest('/admin/cms/footer-column-create.php', {
            method: 'POST',
            body: { title, display_order: state.groups.length + 1 },
          });
          showToast('Footer column created.', 'success');
          await loadAll();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Could not create column.', 'error');
        }
      });

      for (const form of body.querySelectorAll('[data-col-rename]')) {
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          const id = Number(form.getAttribute('data-col-rename'));
          const fd = new FormData(form);
          try {
            await apiRequest('/admin/cms/footer-column-update.php', {
              method: 'PATCH',
              body: {
                id,
                title: String(fd.get('title') || '').trim(),
                display_order: Number(fd.get('display_order') || 0),
              },
            });
            showToast('Column renamed.', 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Rename failed.', 'error');
          }
        });
      }

      for (const btn of body.querySelectorAll('[data-col-del]')) {
        btn.addEventListener('click', async () => {
          const id = Number(btn.getAttribute('data-col-del'));
          const ok = await confirmDialog({
            title: 'Delete Footer Column',
            message: 'Delete this empty footer column?',
            confirmLabel: 'Delete Column',
            dangerous: true,
          });
          if (!ok) return;
          try {
            await apiRequest('/admin/cms/footer-column-delete.php', { method: 'DELETE', body: { id } });
            showToast('Footer column deleted.', 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Delete failed.', 'error');
          }
        });
      }

      for (const btn of body.querySelectorAll('[data-col-move]')) {
        btn.addEventListener('click', async () => {
          const dir = btn.getAttribute('data-col-move');
          const idx = Number(btn.getAttribute('data-col-idx'));
          const swapIdx = dir === 'up' ? idx - 1 : idx + 1;
          if (swapIdx < 0 || swapIdx >= state.groups.length) return;
          const copy = structuredClone(state.groups);
          const [moved] = copy.splice(idx, 1);
          copy.splice(swapIdx, 0, moved);
          await commitReorder(copy);
        });
      }

      for (const btn of body.querySelectorAll('[data-link-move]')) {
        btn.addEventListener('click', async () => {
          const dir = btn.getAttribute('data-link-move');
          const colIdx = Number(btn.getAttribute('data-col-idx'));
          const linkIdx = Number(btn.getAttribute('data-link-idx'));
          const copy = structuredClone(state.groups);
          const links = copy[colIdx]?.links || [];
          const swapIdx = dir === 'up' ? linkIdx - 1 : linkIdx + 1;
          if (swapIdx < 0 || swapIdx >= links.length) return;
          const [moved] = links.splice(linkIdx, 1);
          links.splice(swapIdx, 0, moved);
          await commitReorder(copy);
        });
      }

      for (const form of body.querySelectorAll('[data-link-add]')) {
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          const colId = Number(form.getAttribute('data-link-add'));
          const fd = new FormData(form);
          const colGroup = state.groups.find((g) => Number(g.column.id) === colId);
          try {
            await apiRequest('/admin/cms/footer-link-create.php', {
              method: 'POST',
              body: {
                column_id: colId,
                label: String(fd.get('label') || '').trim(),
                url: String(fd.get('url') || '').trim(),
                display_order: (colGroup?.links?.length || 0) + 1,
              },
            });
            showToast('Footer link added.', 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Could not add link.', 'error');
          }
        });
      }

      for (const form of body.querySelectorAll('[data-link-edit]')) {
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          const id = Number(form.getAttribute('data-link-edit'));
          const fd = new FormData(form);
          try {
            await apiRequest('/admin/cms/footer-link-update.php', {
              method: 'PATCH',
              body: {
                id,
                label: String(fd.get('label') || '').trim(),
                url: String(fd.get('url') || '').trim(),
                display_order: Number(fd.get('display_order') || 0),
              },
            });
            showToast('Footer link updated.', 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Could not update link.', 'error');
          }
        });
      }

      for (const btn of body.querySelectorAll('[data-link-del]')) {
        btn.addEventListener('click', async () => {
          const id = Number(btn.getAttribute('data-link-del'));
          const ok = await confirmDialog({
            title: 'Delete Footer Link',
            message: 'Remove this link from the website footer?',
            confirmLabel: 'Delete Link',
            dangerous: true,
          });
          if (!ok) return;
          try {
            await apiRequest('/admin/cms/footer-link-delete.php', { method: 'DELETE', body: { id } });
            showToast('Footer link deleted.', 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Could not delete link.', 'error');
          }
        });
      }

      body.querySelector('#ft-contact-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(event.currentTarget);
        const btn = body.querySelector('#fc-save');
        btn.disabled = true;
        try {
          await apiRequest('/admin/cms/settings.php', {
            method: 'PATCH',
            body: {
              settings: {
                support_email: String(fd.get('support_email') || '').trim(),
                contact_phone: String(fd.get('contact_phone') || '').trim(),
                business_hours: String(fd.get('business_hours') || '').trim(),
                business_address: String(fd.get('business_address') || '').trim(),
              },
            },
          });
          showToast('Footer contact details updated.', 'success');
          await loadAll();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Could not save contact settings.', 'error');
          btn.disabled = false;
        }
      });
    };

    await loadAll();
  },
});
