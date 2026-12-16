import { apiRequest, buildQuery, requireAuthenticated, siteUrl } from './api.js';
import {
  confirmDialog,
  esc,
  formatDate,
  initAdminShell,
  openMediaPicker,
  openPreviewModal,
  renderEmpty,
  renderError,
  renderLoading,
  showToast,
  statusBadgeHtml,
} from './shell.js';

function wrapFragmentDocument(fragmentHtml, title, { includeHomeCss = false } = {}) {
  const raw = String(fragmentHtml || '');
  if (raw.toLowerCase().includes('<!doctype') || raw.toLowerCase().includes('<html')) {
    return raw;
  }
  const homeCssLink = includeHomeCss
    ? `\n  <link rel="stylesheet" href="${esc(siteUrl('/assets/css/pages/home.css'))}">`
    : '';
  return `<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>${esc(title)}</title>
  <link rel="icon" href="${esc(siteUrl('/favicon.ico'))}" sizes="any">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap">
  <link rel="stylesheet" href="${esc(siteUrl('/assets/css/root.css'))}">
  <link rel="stylesheet" href="${esc(siteUrl('/assets/css/global.css'))}">
  <link rel="stylesheet" href="${esc(siteUrl('/assets/css/components.css'))}">${homeCssLink}
  <link rel="stylesheet" id="cms-design-tokens" href="${esc(siteUrl('/api/v1/admin/cms/design-tokens.php?format=css'))}">
</head>
<body>${raw}</body>
</html>`;
}

initAdminShell({
  activeNav: 'sections',
  title: 'Sections, Hero & Banner Editor',
  eyebrow: 'Modular Page Composition',
  breadcrumbs: [{ label: 'Sections & Hero' }],
  requiredCapabilities: ['cms.content.manage'],
  onReady: async ({ body, capabilities, hasCapability }) => {
    const params = new URLSearchParams(window.location.search);
    const state = {
      tab: params.get('tab') || 'sections',
      pages: [],
      registry: {},
      focalPositions: ['center', 'top', 'bottom', 'left', 'right', 'right-30', 'right-12', 'right-10', 'right-14'],
      bannerOptions: {
        focal_position: ['center', 'top', 'bottom', 'left', 'right'],
        overlay_strength: ['light', 'medium', 'strong'],
        height: ['compact', 'default', 'tall'],
        alignment: ['left', 'center'],
      },
      selectedPageId: Number(params.get('page_id') || 0) || null,
      sections: [],
      editingSectionId: null,
    };

    renderLoading(body, 'Loading component registry and CMS pages...');
    try {
      const [pagesRes, regRes] = await Promise.all([
        apiRequest('/admin/cms/pages.php'),
        apiRequest('/admin/cms/component-registry.php'),
      ]);
      state.pages = Array.isArray(pagesRes.pages) ? pagesRes.pages : [];
      state.registry = regRes.components || {};
      if (Array.isArray(regRes.hero_carousel_options?.focal_position)) {
        state.focalPositions = regRes.hero_carousel_options.focal_position;
      }
      if (regRes.inner_banner_options) {
        state.bannerOptions = regRes.inner_banner_options;
      }
      if (!state.selectedPageId && state.pages.length > 0) {
        const home = state.pages.find((p) => p.slug === 'index') || state.pages[0];
        state.selectedPageId = Number(home.id);
      }
    } catch (error) {
      if (requireAuthenticated(error)) return;
      renderError(body, error.message || 'Unable to load component schemas.');
      return;
    }

    body.innerHTML = `
      <div class="admin-panel">
        <div class="admin-tabs" role="tablist">
          <button type="button" class="admin-tab" data-main-tab="sections">Page Sections</button>
          <button type="button" class="admin-tab" data-main-tab="hero">Homepage Hero Carousel</button>
          <button type="button" class="admin-tab" data-main-tab="banner">Inner Page Banner</button>
        </div>
        <div id="sec-tab-panel"></div>
      </div>
    `;

    const tabPanel = body.querySelector('#sec-tab-panel');
    const tabBtns = [...body.querySelectorAll('[data-main-tab]')];

    const syncTabButtons = () => {
      for (const btn of tabBtns) {
        btn.classList.toggle('is-active', btn.getAttribute('data-main-tab') === state.tab);
      }
    };

    const renderPageSectionsTab = async () => {
      if (state.pages.length === 0) {
        renderEmpty(tabPanel, 'No CMS pages available. Create a page first.');
        return;
      }

      tabPanel.innerHTML = `
        <div class="admin-toolbar">
          <div class="admin-field">
            <label for="sec-page-select">Target CMS Page</label>
            <select id="sec-page-select" class="admin-select">
              ${state.pages.map((p) => `<option value="${esc(p.id)}" ${Number(p.id) === state.selectedPageId ? 'selected' : ''}>${esc(p.title)} (/${esc(p.slug)}) [${esc(p.status)}]</option>`).join('')}
            </select>
          </div>
          <div class="admin-btn-group">
            <button type="button" class="admin-btn admin-btn--secondary" id="sec-preview-page">Preview Full Page</button>
            <button type="button" class="admin-btn admin-btn--primary" id="sec-new-btn">+ Add Section</button>
            <a class="admin-btn admin-btn--secondary" id="sec-page-link" href="${esc(siteUrl(`/admin/pages/edit.html?id=${state.selectedPageId}`))}">Page Details</a>
          </div>
        </div>
        <div class="admin-split">
          <section id="sec-list-col" class="admin-panel"></section>
          <section id="sec-editor-col" class="admin-panel"></section>
        </div>
      `;

      const listCol = tabPanel.querySelector('#sec-list-col');
      const editorCol = tabPanel.querySelector('#sec-editor-col');

      const loadSections = async () => {
        renderLoading(listCol, 'Loading sections...');
        try {
          const res = await apiRequest(`/admin/cms/sections.php${buildQuery({ page_id: state.selectedPageId })}`);
          state.sections = Array.isArray(res.sections) ? res.sections : [];
          drawSectionsList();
          if (state.editingSectionId) {
            const current = state.sections.find((s) => Number(s.id) === state.editingSectionId);
            drawSectionEditor(current || null);
          } else {
            drawSectionEditor(null);
          }
        } catch (error) {
          if (requireAuthenticated(error)) return;
          renderError(listCol, error.message || 'Could not load sections.');
        }
      };

      const commitReorder = async (ordered) => {
        const items = ordered.map((sec, idx) => ({ id: Number(sec.id), sort_order: idx }));
        try {
          const res = await apiRequest('/admin/cms/section-reorder.php', {
            method: 'POST',
            body: { page_id: state.selectedPageId, items },
          });
          state.sections = Array.isArray(res.sections) ? res.sections : state.sections;
          showToast('Section order updated.', 'success');
          drawSectionsList();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Failed to save order.', 'error');
        }
      };

      const drawSectionsList = () => {
        if (state.sections.length === 0) {
          listCol.innerHTML = '<h2>Page Sections (0)</h2><div class="admin-state">No sections configured on this page yet. Use the editor panel to add one.</div>';
          return;
        }

        listCol.innerHTML = `
          <div class="admin-panel__head">
            <h2>Page Sections (${esc(state.sections.length)})</h2>
          </div>
          <div class="admin-list-stack">
            ${state.sections.map((sec, idx) => {
              const label = state.registry[sec.section_type]?.label || sec.section_type;
              const summary = sec.content_json?.heading || sec.content_json?.title || 'Configured component';
              return `
                <article class="admin-item-card">
                  <div class="admin-item-card__head">
                    <div>
                      <strong>#${esc(idx + 1)} • ${esc(label)}</strong>
                      <div class="admin-muted"><code>${esc(sec.section_type)}</code> • Background: ${esc(sec.background_variant || 'default')}</div>
                    </div>
                    <span class="admin-badge ${sec.is_enabled ? 'admin-badge--success' : 'admin-badge--archived'}">${sec.is_enabled ? 'Enabled' : 'Disabled'}</span>
                  </div>
                  <div class="admin-muted">${esc(summary)}</div>
                  <div class="admin-btn-group">
                    <button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-sec-edit="${esc(sec.id)}">Edit</button>
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-sec-toggle="${esc(sec.id)}">${sec.is_enabled ? 'Disable' : 'Enable'}</button>
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-sec-up="${esc(idx)}" ${idx === 0 ? 'disabled' : ''}>Up</button>
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-sec-down="${esc(idx)}" ${idx === state.sections.length - 1 ? 'disabled' : ''}>Down</button>
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-sec-dup="${esc(sec.id)}">Duplicate</button>
                    <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-sec-del="${esc(sec.id)}">Delete</button>
                  </div>
                </article>
              `;
            }).join('')}
          </div>
        `;

        for (const btn of listCol.querySelectorAll('[data-sec-edit]')) {
          btn.addEventListener('click', () => {
            const id = Number(btn.getAttribute('data-sec-edit'));
            state.editingSectionId = id;
            const sec = state.sections.find((s) => Number(s.id) === id);
            drawSectionEditor(sec || null);
          });
        }

        for (const btn of listCol.querySelectorAll('[data-sec-up], [data-sec-down]')) {
          btn.addEventListener('click', async () => {
            const isUp = btn.hasAttribute('data-sec-up');
            const idx = Number(btn.getAttribute(isUp ? 'data-sec-up' : 'data-sec-down'));
            const swapIdx = isUp ? idx - 1 : idx + 1;
            if (swapIdx < 0 || swapIdx >= state.sections.length) return;
            const copy = [...state.sections];
            const [moved] = copy.splice(idx, 1);
            copy.splice(swapIdx, 0, moved);
            await commitReorder(copy);
          });
        }

        for (const btn of listCol.querySelectorAll('[data-sec-toggle]')) {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-sec-toggle'));
            const sec = state.sections.find((s) => Number(s.id) === id);
            if (!sec) return;
            btn.disabled = true;
            try {
              await apiRequest('/admin/cms/section-update.php', {
                method: 'PATCH',
                body: { id, is_enabled: sec.is_enabled ? 0 : 1 },
              });
              showToast(`Section ${sec.is_enabled ? 'disabled' : 'enabled'}.`, 'success');
              await loadSections();
            } catch (error) {
              if (!requireAuthenticated(error)) showToast(error.message || 'Toggle failed.', 'error');
              btn.disabled = false;
            }
          });
        }

        for (const btn of listCol.querySelectorAll('[data-sec-dup]')) {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-sec-dup'));
            const sec = state.sections.find((s) => Number(s.id) === id);
            if (!sec) return;
            btn.disabled = true;
            try {
              await apiRequest('/admin/cms/section-create.php', {
                method: 'POST',
                body: {
                  page_id: state.selectedPageId,
                  section_type: sec.section_type,
                  background_variant: sec.background_variant || 'default',
                  is_enabled: sec.is_enabled ? 1 : 0,
                  sort_order: state.sections.length,
                  content_json: sec.content_json,
                },
              });
              showToast('Section duplicated.', 'success');
              await loadSections();
            } catch (error) {
              if (!requireAuthenticated(error)) showToast(error.message || 'Duplicate failed.', 'error');
              btn.disabled = false;
            }
          });
        }

        for (const btn of listCol.querySelectorAll('[data-sec-del]')) {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-sec-del'));
            const sec = state.sections.find((s) => Number(s.id) === id);
            if (!sec) return;
            const ok = await confirmDialog({
              title: 'Delete Section',
              message: `Delete section "${sec.section_type}" (#${sec.sort_order}) from this page? This cannot be undone directly unless restored via page revisions.`,
              confirmLabel: 'Delete Section',
              dangerous: true,
            });
            if (!ok) return;
            btn.disabled = true;
            try {
              await apiRequest('/admin/cms/section-delete.php', {
                method: 'DELETE',
                body: { id },
              });
              if (state.editingSectionId === id) {
                state.editingSectionId = null;
              }
              showToast('Section deleted.', 'success');
              await loadSections();
            } catch (error) {
              if (!requireAuthenticated(error)) showToast(error.message || 'Delete failed.', 'error');
              btn.disabled = false;
            }
          });
        }
      };

      const drawSectionEditor = (section) => {
        const isEdit = Boolean(section);
        const componentTypes = Object.keys(state.registry);
        let currentType = isEdit ? section.section_type : (componentTypes.includes('text_block') ? 'text_block' : componentTypes[0]);
        if (!state.registry[currentType] && componentTypes.length > 0) {
          currentType = componentTypes[0];
        }
        let workingContent = isEdit && section.content_json && typeof section.content_json === 'object'
          ? structuredClone(section.content_json)
          : {};

        const renderDynamicFields = (type) => {
          const def = state.registry[type] || { fields: {}, allowed_backgrounds: ['default'] };
          const fields = def.fields || {};
          const htmlParts = [];

          for (const [fieldName, rules] of Object.entries(fields)) {
            const requiredMark = rules.required ? ' *' : '';
            const val = workingContent[fieldName];

            if (type === 'features_list' && fieldName === 'items') {
              const items = Array.isArray(val) && val.length > 0
                ? val
                : [{ title: '', description: '' }];
              htmlParts.push(`
                <div class="admin-field admin-field--full">
                  <label>Feature Items *</label>
                  <div class="admin-list-stack" data-array-host="items">
                    ${items.map((it, idx) => `
                      <div class="admin-item-card" data-array-row>
                        <div class="admin-form-grid">
                          <div class="admin-field">
                            <label>Item Title</label>
                            <input type="text" data-sub-key="title" maxlength="200" value="${esc(typeof it === 'string' ? it : it?.title || '')}" placeholder="Licensed Technicians">
                          </div>
                          <div class="admin-field">
                            <label>Description</label>
                            <input type="text" data-sub-key="description" maxlength="400" value="${esc(typeof it === 'object' && it ? it.description || '' : '')}">
                          </div>
                        </div>
                        <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-array-remove="${idx}">Remove Item</button>
                      </div>
                    `).join('')}
                  </div>
                  <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-array-add="items">+ Add Feature Item</button>
                </div>
              `);
              continue;
            }

            if (type === 'faq_accordion' && fieldName === 'faqs') {
              const faqs = Array.isArray(val) && val.length > 0
                ? val
                : [{ question: '', answer: '' }];
              htmlParts.push(`
                <div class="admin-field admin-field--full">
                  <label>FAQ Entries *</label>
                  <div class="admin-list-stack" data-array-host="faqs">
                    ${faqs.map((it, idx) => `
                      <div class="admin-item-card" data-array-row>
                        <div class="admin-field">
                          <label>Question</label>
                          <input type="text" data-sub-key="question" maxlength="255" value="${esc(it?.question || '')}">
                        </div>
                        <div class="admin-field">
                          <label>Answer</label>
                          <textarea data-sub-key="answer" maxlength="2000">${esc(it?.answer || '')}</textarea>
                        </div>
                        <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-array-remove="${idx}">Remove FAQ</button>
                      </div>
                    `).join('')}
                  </div>
                  <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-array-add="faqs">+ Add FAQ</button>
                </div>
              `);
              continue;
            }

            if (rules.type === 'array') {
              htmlParts.push(`
                <div class="admin-field admin-field--full">
                  <label for="sf-${esc(fieldName)}">${esc(fieldName)}${requiredMark} (JSON array)</label>
                  <textarea id="sf-${esc(fieldName)}" data-field-name="${esc(fieldName)}" data-field-type="json">${esc(JSON.stringify(Array.isArray(val) ? val : [], null, 2))}</textarea>
                  ${type === 'hero_carousel' ? '<p class="admin-help">Tip: Use the Homepage Hero Carousel tab above for the dedicated visual slide manager.</p>' : ''}
                </div>
              `);
              continue;
            }

            if (rules.type === 'bool') {
              htmlParts.push(`
                <div class="admin-field">
                  <label class="admin-check-row" for="sf-${esc(fieldName)}">
                    <input id="sf-${esc(fieldName)}" type="checkbox" data-field-name="${esc(fieldName)}" data-field-type="bool" ${val ? 'checked' : ''}>
                    <span>${esc(fieldName)}</span>
                  </label>
                </div>
              `);
              continue;
            }

            if (fieldName.endsWith('_image_id') || fieldName === 'image_id') {
              htmlParts.push(`
                <div class="admin-field">
                  <label for="sf-${esc(fieldName)}">${esc(fieldName)}${requiredMark}</label>
                  <div class="admin-btn-group">
                    <input id="sf-${esc(fieldName)}" type="number" min="1" data-field-name="${esc(fieldName)}" data-field-type="int" value="${esc(val ?? '')}" placeholder="Media ID">
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-pick-field="${esc(fieldName)}">Pick Media</button>
                  </div>
                </div>
              `);
              continue;
            }

            if (rules.type === 'int') {
              htmlParts.push(`
                <div class="admin-field">
                  <label for="sf-${esc(fieldName)}">${esc(fieldName)}${requiredMark}</label>
                  <input id="sf-${esc(fieldName)}" type="number" data-field-name="${esc(fieldName)}" data-field-type="int" value="${esc(val ?? '')}">
                </div>
              `);
              continue;
            }

            if (rules.type === 'richtext' || (rules.max_length && rules.max_length >= 500)) {
              htmlParts.push(`
                <div class="admin-field admin-field--full">
                  <label for="sf-${esc(fieldName)}">${esc(fieldName)}${requiredMark}</label>
                  <textarea id="sf-${esc(fieldName)}" data-field-name="${esc(fieldName)}" data-field-type="string" ${rules.required ? 'required' : ''} ${rules.max_length ? `maxlength="${esc(rules.max_length)}"` : ''}>${esc(val ?? '')}</textarea>
                </div>
              `);
              continue;
            }

            htmlParts.push(`
              <div class="admin-field">
                <label for="sf-${esc(fieldName)}">${esc(fieldName)}${requiredMark}</label>
                <input id="sf-${esc(fieldName)}" type="text" data-field-name="${esc(fieldName)}" data-field-type="string" value="${esc(val ?? '')}" ${rules.required ? 'required' : ''} ${rules.max_length ? `maxlength="${esc(rules.max_length)}"` : ''}>
              </div>
            `);
          }
          return htmlParts.join('');
        };

        const renderEditorForm = () => {
          const def = state.registry[currentType] || { allowed_backgrounds: ['default'], fields: {} };
          const allowedBgs = def.allowed_backgrounds || ['default'];
          const bgVal = isEdit && allowedBgs.includes(section.background_variant)
            ? section.background_variant
            : allowedBgs[0];

          editorCol.innerHTML = `
            <div class="admin-panel__head">
              <h2>${isEdit ? `Edit Section #${esc(section.id)}` : 'Add New Page Section'}</h2>
              ${isEdit ? '<button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="sec-cancel-edit">Switch to Add Mode</button>' : ''}
            </div>
            <form id="sec-edit-form" class="admin-form">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="sec-type">Component Type</label>
                  <select id="sec-type" name="section_type" ${isEdit ? 'disabled' : ''}>
                    ${componentTypes.map((t) => `<option value="${esc(t)}" ${t === currentType ? 'selected' : ''}>${esc(state.registry[t]?.label || t)} (${esc(t)})</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="sec-bg">Background Variant</label>
                  <select id="sec-bg" name="background_variant">
                    ${allowedBgs.map((bg) => `<option value="${esc(bg)}" ${bg === bgVal ? 'selected' : ''}>${esc(bg)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="sec-order">Sort Order (0–255)</label>
                  <input id="sec-order" name="sort_order" type="number" min="0" max="255" value="${esc(isEdit ? section.sort_order : state.sections.length)}">
                </div>
                <div class="admin-field">
                  <label class="admin-check-row" for="sec-enabled">
                    <input id="sec-enabled" name="is_enabled" type="checkbox" ${(isEdit ? section.is_enabled : true) ? 'checked' : ''}>
                    <span>Section enabled on page</span>
                  </label>
                </div>
              </div>
              <hr>
              <div id="sec-dynamic-fields" class="admin-form-grid">
                ${renderDynamicFields(currentType)}
              </div>
              <p id="sec-form-msg" class="admin-message" aria-live="polite"></p>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--primary" id="sec-save-btn">${isEdit ? 'Save Section' : 'Create Section'}</button>
              </div>
            </form>
          `;

          editorCol.querySelector('#sec-cancel-edit')?.addEventListener('click', () => {
            state.editingSectionId = null;
            drawSectionEditor(null);
          });

          const typeSel = editorCol.querySelector('#sec-type');
          if (!isEdit && typeSel) {
            typeSel.addEventListener('change', () => {
              currentType = typeSel.value;
              workingContent = {};
              renderEditorForm();
            });
          }

          for (const pickBtn of editorCol.querySelectorAll('[data-pick-field]')) {
            pickBtn.addEventListener('click', () => {
              const targetField = pickBtn.getAttribute('data-pick-field');
              openMediaPicker({
                capabilities,
                onSelect: (media) => {
                  const input = editorCol.querySelector(`[data-field-name="${targetField}"]`);
                  if (input) input.value = String(media.id);
                },
              });
            });
          }

          const attachArrayControls = () => {
            const readRows = (host) => [...host.querySelectorAll('[data-array-row]')].map((row) => {
              const obj = {};
              for (const inp of row.querySelectorAll('[data-sub-key]')) {
                obj[inp.getAttribute('data-sub-key')] = inp.value;
              }
              return obj;
            });

            for (const addBtn of editorCol.querySelectorAll('[data-array-add]')) {
              addBtn.addEventListener('click', () => {
                const key = addBtn.getAttribute('data-array-add');
                const host = editorCol.querySelector(`[data-array-host="${key}"]`);
                const rows = host ? readRows(host) : [];
                rows.push(key === 'faqs' ? { question: '', answer: '' } : { title: '', description: '' });
                workingContent[key] = rows;
                const dyn = editorCol.querySelector('#sec-dynamic-fields');
                dyn.innerHTML = renderDynamicFields(currentType);
                attachArrayControls();
              });
            }

            for (const remBtn of editorCol.querySelectorAll('[data-array-remove]')) {
              remBtn.addEventListener('click', () => {
                const idx = Number(remBtn.getAttribute('data-array-remove'));
                const host = remBtn.closest('[data-array-host]');
                const key = host?.getAttribute('data-array-host');
                if (!host || !key) return;
                const rows = readRows(host);
                rows.splice(idx, 1);
                workingContent[key] = rows;
                const dyn = editorCol.querySelector('#sec-dynamic-fields');
                dyn.innerHTML = renderDynamicFields(currentType);
                attachArrayControls();
              });
            }
          };
          attachArrayControls();

          editorCol.querySelector('#sec-edit-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const msgEl = editorCol.querySelector('#sec-form-msg');
            msgEl.textContent = '';

            const payloadContent = {};
            for (const inp of editorCol.querySelectorAll('[data-field-name]')) {
              const name = inp.getAttribute('data-field-name');
              const fType = inp.getAttribute('data-field-type');
              if (fType === 'bool') {
                payloadContent[name] = inp.checked;
              } else if (fType === 'int') {
                if (String(inp.value).trim() !== '') {
                  payloadContent[name] = Number(inp.value);
                }
              } else if (fType === 'json') {
                try {
                  payloadContent[name] = JSON.parse(inp.value || '[]');
                } catch {
                  msgEl.textContent = `Invalid JSON in field "${name}".`;
                  return;
                }
              } else if (String(inp.value).trim() !== '') {
                payloadContent[name] = inp.value;
              }
            }

            for (const host of editorCol.querySelectorAll('[data-array-host]')) {
              const key = host.getAttribute('data-array-host');
              const items = [...host.querySelectorAll('[data-array-row]')].map((row) => {
                const obj = {};
                for (const sub of row.querySelectorAll('[data-sub-key]')) {
                  obj[sub.getAttribute('data-sub-key')] = sub.value.trim();
                }
                return obj;
              }).filter((item) => Object.values(item).some((v) => v !== ''));
              payloadContent[key] = items;
            }

            const sortOrder = Number(editorCol.querySelector('#sec-order').value || 0);
            const backgroundVariant = editorCol.querySelector('#sec-bg').value;
            const isEnabled = editorCol.querySelector('#sec-enabled').checked ? 1 : 0;

            const saveBtn = editorCol.querySelector('#sec-save-btn');
            saveBtn.disabled = true;
            try {
              if (isEdit) {
                await apiRequest('/admin/cms/section-update.php', {
                  method: 'PATCH',
                  body: {
                    id: section.id,
                    background_variant: backgroundVariant,
                    sort_order: sortOrder,
                    is_enabled: isEnabled,
                    content_json: payloadContent,
                  },
                });
                showToast('Section updated.', 'success');
              } else {
                await apiRequest('/admin/cms/section-create.php', {
                  method: 'POST',
                  body: {
                    page_id: state.selectedPageId,
                    section_type: currentType,
                    background_variant: backgroundVariant,
                    sort_order: sortOrder,
                    is_enabled: isEnabled,
                    content_json: payloadContent,
                  },
                });
                showToast('Section created.', 'success');
              }
              await loadSections();
            } catch (error) {
              if (!requireAuthenticated(error)) {
                msgEl.textContent = error.message || 'Could not save section.';
              }
              saveBtn.disabled = false;
            }
          });
        };

        renderEditorForm();
      };

      tabPanel.querySelector('#sec-page-select').addEventListener('change', async (e) => {
        state.selectedPageId = Number(e.target.value);
        state.editingSectionId = null;
        tabPanel.querySelector('#sec-page-link').href = `/admin/pages/edit.html?id=${encodeURIComponent(String(state.selectedPageId))}`;
        await loadSections();
      });

      tabPanel.querySelector('#sec-new-btn').addEventListener('click', () => {
        state.editingSectionId = null;
        drawSectionEditor(null);
      });

      tabPanel.querySelector('#sec-preview-page').addEventListener('click', async () => {
        try {
          const res = await apiRequest(`/admin/cms/page-preview.php${buildQuery({ id: state.selectedPageId })}`);
          openPreviewModal({
            title: `Page Preview: ${res.page?.title || 'CMS Page'}`,
            html: res.preview_html || '',
          });
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Preview failed.', 'error');
        }
      });

      await loadSections();
    };

    const renderHeroCarouselTab = async () => {
      renderLoading(tabPanel, 'Loading Homepage Hero Carousel configuration...');
      let carousel;
      try {
        const res = await apiRequest('/admin/cms/hero-carousel.php');
        carousel = res.carousel;
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(tabPanel, error.message || 'Could not load hero carousel.');
        return;
      }

      const slides = Array.isArray(carousel?.slides) ? carousel.slides : [];

      tabPanel.innerHTML = `
        <div class="admin-stack-lg">
          <div class="admin-panel__head">
            <div>
              <h2>Homepage Full-Width Hero Carousel (400px)</h2>
              <p class="admin-muted">Manages homepage overlay text, autoplay behavior, transition timing, and ordered carousel slides.</p>
            </div>
            <button type="button" class="admin-btn admin-btn--secondary" id="hc-preview-btn">Preview Carousel</button>
          </div>

          <form id="hc-settings-form" class="admin-item-card">
            <h3>Carousel Overlay & Playback</h3>
            <div class="admin-form-grid">
              <div class="admin-field">
                <label for="hc-heading">Main Hero Heading</label>
                <input id="hc-heading" name="heading" type="text" maxlength="255" value="${esc(carousel.heading || '')}">
              </div>
              <div class="admin-field">
                <label for="hc-subtitle">Hero Subtitle</label>
                <input id="hc-subtitle" name="subtitle" type="text" maxlength="500" value="${esc(carousel.subtitle || '')}">
              </div>
              <div class="admin-field">
                <label for="hc-cta-text">CTA Button Label</label>
                <input id="hc-cta-text" name="cta_text" type="text" maxlength="100" value="${esc(carousel.cta_text || '')}">
              </div>
              <div class="admin-field">
                <label for="hc-cta-url">CTA URL</label>
                <input id="hc-cta-url" name="cta_url" type="text" maxlength="255" value="${esc(carousel.cta_url || '/contact.html')}">
              </div>
              <div class="admin-field">
                <label for="hc-interval">Interval (2–30 seconds)</label>
                <input id="hc-interval" name="interval_seconds" type="number" min="2" max="30" value="${esc(carousel.interval_seconds ?? 5)}">
              </div>
              <div class="admin-field">
                <label for="hc-effect">Transition Effect</label>
                <select id="hc-effect" name="transition_effect">
                  ${['slide', 'wipe', 'fade'].map((ef) => `<option value="${ef}" ${carousel.transition_effect === ef ? 'selected' : ''}>${ef}</option>`).join('')}
                </select>
              </div>
              <div class="admin-field">
                <label for="hc-dur">Transition Duration (200–2000 ms)</label>
                <input id="hc-dur" name="transition_duration_ms" type="number" min="200" max="2000" value="${esc(carousel.transition_duration_ms ?? 700)}">
              </div>
              <div class="admin-field">
                <label class="admin-check-row" for="hc-autoplay">
                  <input id="hc-autoplay" name="autoplay" type="checkbox" ${carousel.autoplay ? 'checked' : ''}>
                  <span>Autoplay enabled</span>
                </label>
                <label class="admin-check-row" for="hc-enabled">
                  <input id="hc-enabled" name="enabled" type="checkbox" ${carousel.enabled ? 'checked' : ''}>
                  <span>Hero carousel enabled</span>
                </label>
              </div>
            </div>
            <div class="admin-btn-group">
              <button type="submit" class="admin-btn admin-btn--primary" id="hc-save-settings">Save Overlay & Playback</button>
            </div>
          </form>

          <section class="admin-panel">
            <h3>Carousel Slides (${esc(slides.length)})</h3>
            <div class="admin-list-stack">
              ${slides.map((s, idx) => `
                <form class="admin-item-card" data-slide-form="${esc(s.id)}">
                  <div class="admin-item-card__head">
                    <strong>Slide #${esc(idx + 1)} (ID ${esc(s.id)})</strong>
                    <div class="admin-btn-group">
                      <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-slide-up="${esc(idx)}" ${idx === 0 ? 'disabled' : ''}>Up</button>
                      <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-slide-down="${esc(idx)}" ${idx === slides.length - 1 ? 'disabled' : ''}>Down</button>
                      <button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-slide-del="${esc(s.id)}" ${slides.length <= 1 ? 'disabled' : ''}>Delete</button>
                    </div>
                  </div>
                  <div class="admin-form-grid">
                    <div class="admin-field">
                      <img class="admin-preview-img" src="${esc(siteUrl(s.image_path))}" alt="${esc(s.alt_text || s.title || 'Carousel slide')}">
                    </div>
                    <div class="admin-field">
                      <label>Slide Title</label>
                      <input name="title" type="text" maxlength="255" value="${esc(s.title || '')}">
                      <label>Alt Text</label>
                      <input name="alt_text" type="text" maxlength="255" value="${esc(s.alt_text || '')}">
                    </div>
                    <div class="admin-field">
                      <label>Image Path</label>
                      <input name="image_path" type="text" maxlength="500" value="${esc(s.image_path || '')}">
                      <input name="media_id" type="hidden" value="${esc(s.media_id || '')}">
                      <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-slide-pick="${esc(s.id)}">Choose from Media Library</button>
                    </div>
                    <div class="admin-field">
                      <label>Focal Position</label>
                      <select name="focal_position">
                        ${state.focalPositions.map((fp) => `<option value="${esc(fp)}" ${s.focal_position === fp ? 'selected' : ''}>${esc(fp)}</option>`).join('')}
                      </select>
                      <label class="admin-check-row">
                        <input name="is_active" type="checkbox" ${s.is_active !== false ? 'checked' : ''}>
                        <span>Slide active</span>
                      </label>
                    </div>
                  </div>
                  <div class="admin-btn-group">
                    <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Update Slide</button>
                  </div>
                </form>
              `).join('')}
            </div>
          </section>

          <form id="hc-add-slide-form" class="admin-item-card">
            <h3>Add New Carousel Slide</h3>
            <div class="admin-form-grid">
              <div class="admin-field">
                <label for="new-sl-title">Slide Title</label>
                <input id="new-sl-title" name="title" type="text" maxlength="255" placeholder="e.g. Preventive AC Maintenance">
              </div>
              <div class="admin-field">
                <label for="new-sl-alt">Alt Text *</label>
                <input id="new-sl-alt" name="alt_text" type="text" required maxlength="255" placeholder="Technician inspecting split AC unit">
              </div>
              <div class="admin-field">
                <label for="new-sl-path">Image Path or Media Selection *</label>
                <div class="admin-btn-group">
                  <input id="new-sl-path" name="image_path" type="text" maxlength="500" placeholder="/assets/images/hero/herobanner1.png">
                  <input id="new-sl-mid" name="media_id" type="hidden" value="">
                  <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="new-sl-pick">Pick Media</button>
                </div>
              </div>
              <div class="admin-field">
                <label for="new-sl-focal">Focal Position</label>
                <select id="new-sl-focal" name="focal_position">
                  ${state.focalPositions.map((fp) => `<option value="${esc(fp)}">${esc(fp)}</option>`).join('')}
                </select>
              </div>
            </div>
            <div class="admin-btn-group">
              <button type="submit" class="admin-btn admin-btn--primary">+ Add Slide</button>
            </div>
          </form>
        </div>
      `;

      tabPanel.querySelector('#hc-preview-btn').addEventListener('click', async () => {
        const form = tabPanel.querySelector('#hc-settings-form');
        const fd = new FormData(form);
        try {
          const prevRes = await apiRequest('/admin/cms/hero-carousel-preview.php', {
            method: 'POST',
            body: {
              heading: fd.get('heading'),
              subtitle: fd.get('subtitle'),
              cta_text: fd.get('cta_text'),
              cta_url: fd.get('cta_url'),
              interval_seconds: Number(fd.get('interval_seconds') || 5),
              transition_effect: fd.get('transition_effect'),
              transition_duration_ms: Number(fd.get('transition_duration_ms') || 700),
              autoplay: Boolean(fd.get('autoplay')),
              enabled: Boolean(fd.get('enabled')),
              slides,
            },
          });
          openPreviewModal({
            title: 'Homepage Hero Carousel Preview',
            html: wrapFragmentDocument(prevRes.preview_html || '', 'Hero Carousel Preview', { includeHomeCss: true }),
          });
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Could not render preview.', 'error');
        }
      });

      tabPanel.querySelector('#hc-settings-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(event.currentTarget);
        const btn = tabPanel.querySelector('#hc-save-settings');
        btn.disabled = true;
        try {
          await apiRequest('/admin/cms/hero-carousel.php', {
            method: 'PUT',
            body: {
              heading: String(fd.get('heading') || '').trim(),
              subtitle: String(fd.get('subtitle') || '').trim(),
              cta_text: String(fd.get('cta_text') || '').trim(),
              cta_url: String(fd.get('cta_url') || '/contact.html').trim(),
              interval_seconds: Number(fd.get('interval_seconds') || 5),
              transition_effect: String(fd.get('transition_effect') || 'slide'),
              transition_duration_ms: Number(fd.get('transition_duration_ms') || 700),
              autoplay: Boolean(fd.get('autoplay')),
              enabled: Boolean(fd.get('enabled')),
              slides,
            },
          });
          showToast('Carousel settings saved.', 'success');
          await renderHeroCarouselTab();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Save failed.', 'error');
          btn.disabled = false;
        }
      });

      for (const pickBtn of tabPanel.querySelectorAll('[data-slide-pick]')) {
        pickBtn.addEventListener('click', () => {
          const slideForm = pickBtn.closest('form');
          openMediaPicker({
            capabilities,
            onSelect: (media) => {
              slideForm.querySelector('[name="media_id"]').value = String(media.id);
              slideForm.querySelector('[name="image_path"]').value = media.public_url || '';
              if (media.alt_text && !slideForm.querySelector('[name="alt_text"]').value) {
                slideForm.querySelector('[name="alt_text"]').value = media.alt_text;
              }
              const img = slideForm.querySelector('.admin-preview-img');
              if (img && media.public_url) img.src = media.public_url;
            },
          });
        });
      }

      for (const slideForm of tabPanel.querySelectorAll('[data-slide-form]')) {
        slideForm.addEventListener('submit', async (event) => {
          event.preventDefault();
          const slideId = Number(slideForm.getAttribute('data-slide-form'));
          const fd = new FormData(slideForm);
          const mediaIdRaw = String(fd.get('media_id') || '').trim();
          const submitBtn = slideForm.querySelector('[type="submit"]');
          submitBtn.disabled = true;
          try {
            const body = {
              slide_id: slideId,
              title: String(fd.get('title') || '').trim(),
              alt_text: String(fd.get('alt_text') || '').trim(),
              image_path: String(fd.get('image_path') || '').trim(),
              focal_position: String(fd.get('focal_position') || 'right-30'),
              is_active: Boolean(fd.get('is_active')),
            };
            if (mediaIdRaw !== '') body.media_id = Number(mediaIdRaw);
            await apiRequest('/admin/cms/hero-carousel-slide.php', { method: 'PATCH', body });
            showToast(`Slide #${slideId} updated.`, 'success');
            await renderHeroCarouselTab();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Could not update slide.', 'error');
            submitBtn.disabled = false;
          }
        });
      }

      for (const moveBtn of tabPanel.querySelectorAll('[data-slide-up], [data-slide-down]')) {
        moveBtn.addEventListener('click', async () => {
          const isUp = moveBtn.hasAttribute('data-slide-up');
          const idx = Number(moveBtn.getAttribute(isUp ? 'data-slide-up' : 'data-slide-down'));
          const swapIdx = isUp ? idx - 1 : idx + 1;
          if (swapIdx < 0 || swapIdx >= slides.length) return;
          const copy = [...slides];
          const [moved] = copy.splice(idx, 1);
          copy.splice(swapIdx, 0, moved);
          const order = copy.map((s) => Number(s.id));
          try {
            await apiRequest('/admin/cms/hero-carousel-reorder.php', { method: 'POST', body: { order } });
            showToast('Slide order saved.', 'success');
            await renderHeroCarouselTab();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Reorder failed.', 'error');
          }
        });
      }

      for (const delBtn of tabPanel.querySelectorAll('[data-slide-del]')) {
        delBtn.addEventListener('click', async () => {
          const slideId = Number(delBtn.getAttribute('data-slide-del'));
          const ok = await confirmDialog({
            title: 'Delete Carousel Slide',
            message: `Remove slide #${slideId} from the homepage hero carousel?`,
            confirmLabel: 'Delete Slide',
            dangerous: true,
          });
          if (!ok) return;
          delBtn.disabled = true;
          try {
            await apiRequest('/admin/cms/hero-carousel-slide.php', {
              method: 'DELETE',
              body: { slide_id: slideId },
            });
            showToast('Slide removed.', 'success');
            await renderHeroCarouselTab();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Delete failed.', 'error');
            delBtn.disabled = false;
          }
        });
      }

      tabPanel.querySelector('#new-sl-pick').addEventListener('click', () => {
        openMediaPicker({
          capabilities,
          onSelect: (media) => {
            tabPanel.querySelector('#new-sl-mid').value = String(media.id);
            tabPanel.querySelector('#new-sl-path').value = media.public_url || '';
            if (media.alt_text && !tabPanel.querySelector('#new-sl-alt').value) {
              tabPanel.querySelector('#new-sl-alt').value = media.alt_text;
            }
          },
        });
      });

      tabPanel.querySelector('#hc-add-slide-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(event.currentTarget);
        const mid = String(fd.get('media_id') || '').trim();
        const body = {
          title: String(fd.get('title') || '').trim(),
          alt_text: String(fd.get('alt_text') || '').trim(),
          image_path: String(fd.get('image_path') || '').trim(),
          focal_position: String(fd.get('focal_position') || 'right-30'),
          is_active: true,
        };
        if (mid !== '') body.media_id = Number(mid);
        try {
          await apiRequest('/admin/cms/hero-carousel-slide.php', { method: 'POST', body });
          showToast('New slide added to hero carousel.', 'success');
          await renderHeroCarouselTab();
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Could not add slide.', 'error');
        }
      });
    };

    const renderInnerBannerTab = async () => {
      const innerPages = state.pages.filter((p) => !['index', 'home'].includes(String(p.slug || '').toLowerCase()));
      const canManageSettings = hasCapability('cms.settings.manage');
      let targetPageId = Number(innerPages[0]?.id || 0);
      if (state.selectedPageId && innerPages.some((p) => Number(p.id) === state.selectedPageId)) {
        targetPageId = state.selectedPageId;
      }

      tabPanel.innerHTML = `
        <div class="admin-stack-lg">
          <div class="admin-alert">
            The Common Inner Page Banner applies consistently across inner public pages. Homepage (<code>/index.html</code>) uses the Hero Carousel and is excluded from inner banner assignment.
          </div>
          <section id="ib-global-box" class="admin-item-card"></section>
          <section id="ib-page-box" class="admin-panel"></section>
        </div>
      `;

      const globalBox = tabPanel.querySelector('#ib-global-box');
      const pageBox = tabPanel.querySelector('#ib-page-box');

      if (!canManageSettings) {
        globalBox.innerHTML = `
          <h3>Global Inner Banner Defaults</h3>
          <p class="admin-muted">Updating global default banner settings requires the <code>cms.settings.manage</code> (Super Admin) capability. Per-page banner customization remains available below.</p>
        `;
      } else {
        try {
          const gRes = await apiRequest('/admin/cms/inner-banner-settings.php');
          const gs = gRes.settings || {};
          const opts = gRes.options || state.bannerOptions;
          const overlays = opts.overlay_strengths || state.bannerOptions.overlay_strength || ['light', 'medium', 'strong'];
          const heights = opts.heights || state.bannerOptions.height || ['compact', 'default', 'tall'];
          const aligns = opts.alignments || state.bannerOptions.alignment || ['left', 'center'];
          const focals = opts.focal_positions || state.bannerOptions.focal_position || ['center', 'top', 'bottom', 'left', 'right'];

          globalBox.innerHTML = `
            <h3>Global Inner Banner Defaults</h3>
            <form id="ib-global-form" class="admin-form">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="ibg-path">Default Image Path</label>
                  <div class="admin-btn-group">
                    <input id="ibg-path" name="default_image_path" type="text" value="${esc(gs.default_image_path || '')}">
                    <input id="ibg-id" name="default_image_id" type="hidden" value="${esc(gs.default_image_id || '')}">
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="ibg-pick">Pick Media</button>
                  </div>
                </div>
                <div class="admin-field">
                  <label for="ibg-alt">Default Alt Text</label>
                  <input id="ibg-alt" name="default_alt_text" type="text" maxlength="255" value="${esc(gs.default_alt_text || '')}">
                </div>
                <div class="admin-field">
                  <label for="ibg-overlay">Overlay Strength</label>
                  <select id="ibg-overlay" name="overlay_strength">
                    ${overlays.map((o) => `<option value="${esc(o)}" ${gs.overlay_strength === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ibg-height">Banner Height</label>
                  <select id="ibg-height" name="height">
                    ${heights.map((h) => `<option value="${esc(h)}" ${gs.height === h ? 'selected' : ''}>${esc(h)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ibg-align">Alignment</label>
                  <select id="ibg-align" name="alignment">
                    ${aligns.map((a) => `<option value="${esc(a)}" ${gs.alignment === a ? 'selected' : ''}>${esc(a)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ibg-focal">Focal Position</label>
                  <select id="ibg-focal" name="focal_position">
                    ${focals.map((f) => `<option value="${esc(f)}" ${gs.focal_position === f ? 'selected' : ''}>${esc(f)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label class="admin-check-row" for="ibg-enabled">
                    <input id="ibg-enabled" name="enabled" type="checkbox" ${gs.enabled !== false ? 'checked' : ''}>
                    <span>Inner page banner enabled globally</span>
                  </label>
                </div>
              </div>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--primary">Save Global Defaults</button>
              </div>
            </form>
          `;

          globalBox.querySelector('#ibg-pick').addEventListener('click', () => {
            openMediaPicker({
              capabilities,
              onSelect: (media) => {
                globalBox.querySelector('#ibg-id').value = String(media.id);
                globalBox.querySelector('#ibg-path').value = media.public_url || '';
                if (media.alt_text && !globalBox.querySelector('#ibg-alt').value) {
                  globalBox.querySelector('#ibg-alt').value = media.alt_text;
                }
              },
            });
          });

          globalBox.querySelector('#ib-global-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const fd = new FormData(event.currentTarget);
            const payload = {
              enabled: Boolean(fd.get('enabled')),
              default_image_path: String(fd.get('default_image_path') || '').trim() || null,
              default_image_id: String(fd.get('default_image_id') || '').trim() ? Number(fd.get('default_image_id')) : null,
              default_alt_text: String(fd.get('default_alt_text') || '').trim(),
              overlay_strength: String(fd.get('overlay_strength') || 'medium'),
              height: String(fd.get('height') || 'default'),
              alignment: String(fd.get('alignment') || 'left'),
              focal_position: String(fd.get('focal_position') || 'center'),
            };
            try {
              await apiRequest('/admin/cms/inner-banner-settings.php', { method: 'PUT', body: payload });
              showToast('Global inner banner defaults saved.', 'success');
            } catch (error) {
              if (!requireAuthenticated(error)) showToast(error.message || 'Save failed.', 'error');
            }
          });
        } catch (error) {
          if (!requireAuthenticated(error)) {
            globalBox.innerHTML = `<div class="admin-alert admin-alert--danger">${esc(error.message || 'Could not load global banner settings.')}</div>`;
          }
        }
      }

      if (innerPages.length === 0) {
        renderEmpty(pageBox, 'No inner CMS pages available.');
        return;
      }

      const loadPageBanner = async () => {
        renderLoading(pageBox, 'Loading per-page banner overrides and revisions...');
        try {
          const [bRes, revRes] = await Promise.all([
            apiRequest(`/admin/cms/inner-banner-page.php${buildQuery({ page_id: targetPageId })}`),
            apiRequest(`/admin/cms/inner-banner-revisions.php${buildQuery({ page_id: targetPageId })}`),
          ]);
          const b = bRes.banner || {};
          const revisions = Array.isArray(revRes.revisions) ? revRes.revisions : [];
          const focals = state.bannerOptions.focal_position || ['center', 'top', 'bottom', 'left', 'right'];
          const overlays = state.bannerOptions.overlay_strength || ['light', 'medium', 'strong'];
          const heights = state.bannerOptions.height || ['compact', 'default', 'tall'];
          const aligns = state.bannerOptions.alignment || ['left', 'center'];

          pageBox.innerHTML = `
            <div class="admin-panel__head">
              <h2>Per-Page Inner Banner Override</h2>
              <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="ibp-preview-btn">Preview Banner</button>
            </div>
            <div class="admin-toolbar">
              <div class="admin-field">
                <label for="ibp-select">Select Inner Page</label>
                <select id="ibp-select" class="admin-select">
                  ${innerPages.map((p) => `<option value="${esc(p.id)}" ${Number(p.id) === targetPageId ? 'selected' : ''}>${esc(p.title)} (/${esc(p.slug)})</option>`).join('')}
                </select>
              </div>
            </div>
            <form id="ibp-form" class="admin-form">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label class="admin-check-row" for="ibp-enabled">
                    <input id="ibp-enabled" name="enabled" type="checkbox" ${b.enabled !== false ? 'checked' : ''}>
                    <span>Enable inner banner on this page</span>
                  </label>
                </div>
                <div class="admin-field">
                  <label class="admin-check-row" for="ibp-defaults">
                    <input id="ibp-defaults" name="use_global_defaults" type="checkbox" ${b.use_global_defaults !== false ? 'checked' : ''}>
                    <span>Inherit global image & visual defaults</span>
                  </label>
                </div>
                <div class="admin-field">
                  <label for="ibp-title">Banner Title</label>
                  <input id="ibp-title" name="title" type="text" maxlength="255" value="${esc(b.title || '')}">
                </div>
                <div class="admin-field">
                  <label for="ibp-crumb">Breadcrumb Label</label>
                  <input id="ibp-crumb" name="breadcrumb_label" type="text" maxlength="120" value="${esc(b.breadcrumb_label || '')}">
                </div>
                <div class="admin-field">
                  <label for="ibp-parent-lbl">Parent Breadcrumb Label</label>
                  <input id="ibp-parent-lbl" name="parent_label" type="text" maxlength="120" value="${esc(b.parent_label || '')}">
                </div>
                <div class="admin-field">
                  <label for="ibp-parent-url">Parent Breadcrumb URL</label>
                  <input id="ibp-parent-url" name="parent_url" type="text" maxlength="255" value="${esc(b.parent_url || '')}">
                </div>
                <div class="admin-field">
                  <label for="ibp-img-path">Custom Banner Image</label>
                  <div class="admin-btn-group">
                    <input id="ibp-img-path" name="image_path" type="text" maxlength="500" value="${esc(b.image_path || '')}">
                    <input id="ibp-img-id" name="image_id" type="hidden" value="${esc(b.image_id || '')}">
                    <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="ibp-pick">Pick Media</button>
                  </div>
                </div>
                <div class="admin-field">
                  <label for="ibp-alt">Banner Image Alt Text</label>
                  <input id="ibp-alt" name="alt_text" type="text" maxlength="255" value="${esc(b.alt_text || '')}">
                </div>
                <div class="admin-field">
                  <label for="ibp-focal">Focal Position</label>
                  <select id="ibp-focal" name="focal_position">
                    ${focals.map((f) => `<option value="${esc(f)}" ${b.focal_position === f ? 'selected' : ''}>${esc(f)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ibp-overlay">Overlay Strength</label>
                  <select id="ibp-overlay" name="overlay_strength">
                    ${overlays.map((o) => `<option value="${esc(o)}" ${b.overlay_strength === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ibp-height">Height</label>
                  <select id="ibp-height" name="height">
                    ${heights.map((h) => `<option value="${esc(h)}" ${b.height === h ? 'selected' : ''}>${esc(h)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="ibp-align">Alignment</label>
                  <select id="ibp-align" name="alignment">
                    ${aligns.map((a) => `<option value="${esc(a)}" ${b.alignment === a ? 'selected' : ''}>${esc(a)}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field admin-field--full">
                  <label for="ibp-desc">Banner Subtitle / Description</label>
                  <textarea id="ibp-desc" name="description" maxlength="500">${esc(b.description || '')}</textarea>
                </div>
              </div>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--secondary" data-ibp-action="draft">Save Banner Draft</button>
                <button type="submit" class="admin-btn admin-btn--primary" data-ibp-action="published">Save & Publish Banner</button>
              </div>
            </form>
            <hr>
            <h3>Page Revisions (${esc(revisions.length)})</h3>
            ${revisions.length === 0 ? '<p class="admin-muted">No revisions saved yet.</p>' : `
              <div class="admin-table-wrap">
                <table class="admin-table">
                  <thead><tr><th>Revision</th><th>Status</th><th>Saved At</th><th>Action</th></tr></thead>
                  <tbody>
                    ${revisions.slice(0, 8).map((rev) => `
                      <tr>
                        <td>Rev #${esc(rev.revision_number)}</td>
                        <td>${statusBadgeHtml(rev.publish_status)}</td>
                        <td>${esc(formatDate(rev.created_at))}</td>
                        <td><button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-ib-restore="${esc(rev.id)}">Restore</button></td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            `}
          `;

          pageBox.querySelector('#ibp-select').addEventListener('change', async (e) => {
            targetPageId = Number(e.target.value);
            await loadPageBanner();
          });

          pageBox.querySelector('#ibp-pick').addEventListener('click', () => {
            openMediaPicker({
              capabilities,
              onSelect: (media) => {
                pageBox.querySelector('#ibp-img-id').value = String(media.id);
                pageBox.querySelector('#ibp-img-path').value = media.public_url || '';
                if (media.alt_text && !pageBox.querySelector('#ibp-alt').value) {
                  pageBox.querySelector('#ibp-alt').value = media.alt_text;
                }
              },
            });
          });

          pageBox.querySelector('#ibp-preview-btn').addEventListener('click', async () => {
            try {
              const pRes = await apiRequest(`/admin/cms/inner-banner-preview.php${buildQuery({ page_id: targetPageId })}`);
              if (pRes.excluded) {
                showToast(pRes.reason || 'Excluded page.', 'info');
                return;
              }
              openPreviewModal({
                title: 'Inner Page Banner Preview',
                html: wrapFragmentDocument(pRes.preview_html || '', 'Inner Banner Preview'),
              });
            } catch (error) {
              if (!requireAuthenticated(error)) showToast(error.message || 'Banner preview failed.', 'error');
            }
          });

          let submitStatus = 'draft';
          for (const actBtn of pageBox.querySelectorAll('[data-ibp-action]')) {
            actBtn.addEventListener('click', () => {
              submitStatus = actBtn.getAttribute('data-ibp-action') || 'draft';
            });
          }

          pageBox.querySelector('#ibp-form').addEventListener('submit', async (event) => {
            event.preventDefault();
            const fd = new FormData(event.currentTarget);
            const payload = {
              page_id: targetPageId,
              enabled: Boolean(fd.get('enabled')),
              use_global_defaults: Boolean(fd.get('use_global_defaults')),
              title: String(fd.get('title') || '').trim(),
              description: String(fd.get('description') || '').trim(),
              breadcrumb_label: String(fd.get('breadcrumb_label') || '').trim(),
              parent_label: String(fd.get('parent_label') || '').trim(),
              parent_url: String(fd.get('parent_url') || '').trim(),
              image_path: String(fd.get('image_path') || '').trim(),
              alt_text: String(fd.get('alt_text') || '').trim(),
              focal_position: String(fd.get('focal_position') || 'center'),
              overlay_strength: String(fd.get('overlay_strength') || 'medium'),
              height: String(fd.get('height') || 'default'),
              alignment: String(fd.get('alignment') || 'left'),
              publish_status: submitStatus,
            };
            const imgIdRaw = String(fd.get('image_id') || '').trim();
            if (imgIdRaw !== '') payload.image_id = Number(imgIdRaw);

            try {
              await apiRequest('/admin/cms/inner-banner-page.php', { method: 'PUT', body: payload });
              showToast(`Inner banner saved (${submitStatus}) and revision created.`, 'success');
              await loadPageBanner();
            } catch (error) {
              if (!requireAuthenticated(error)) showToast(error.message || 'Save failed.', 'error');
            }
          });

          for (const restBtn of pageBox.querySelectorAll('[data-ib-restore]')) {
            restBtn.addEventListener('click', async () => {
              const revId = Number(restBtn.getAttribute('data-ib-restore'));
              const ok = await confirmDialog({
                title: 'Restore Inner Banner Revision',
                message: 'Restore this saved page revision snapshot?',
                confirmLabel: 'Restore',
                dangerous: true,
              });
              if (!ok) return;
              try {
                await apiRequest('/admin/cms/inner-banner-revisions.php', {
                  method: 'POST',
                  body: { page_id: targetPageId, revision_id: revId },
                });
                showToast('Revision restored.', 'success');
                await loadPageBanner();
              } catch (error) {
                if (!requireAuthenticated(error)) showToast(error.message || 'Restore failed.', 'error');
              }
            });
          }
        } catch (error) {
          if (!requireAuthenticated(error)) renderError(pageBox, error.message || 'Could not load inner banner data.');
        }
      };

      await loadPageBanner();
    };

    const loadCurrentTab = async () => {
      syncTabButtons();
      if (state.tab === 'hero') {
        await renderHeroCarouselTab();
      } else if (state.tab === 'banner') {
        await renderInnerBannerTab();
      } else {
        await renderPageSectionsTab();
      }
    };

    for (const btn of tabBtns) {
      btn.addEventListener('click', () => {
        state.tab = btn.getAttribute('data-main-tab') || 'sections';
        loadCurrentTab();
      });
    }

    await loadCurrentTab();
  },
});
