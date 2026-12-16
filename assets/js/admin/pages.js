import { apiRequest, buildQuery, requireAuthenticated, siteUrl } from './api.js';
import {
  CORE_PUBLIC_SLUGS,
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

const mode = document.querySelector('[data-admin-app]')?.getAttribute('data-pages-mode') || 'list';

function slugify(text) {
  return String(text || '')
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .replace(/-{2,}/g, '-')
    .slice(0, 160);
}

function validatePageForm(values) {
  const title = String(values.title || '').trim();
  const slug = String(values.slug || '').trim();
  const template = String(values.template || 'default');
  const status = String(values.status || 'draft');
  const navOrder = Number(values.nav_order ?? 0);
  const seoTitle = String(values.seo_title || '');
  const seoDescription = String(values.seo_description || '');

  if (title.length < 1 || title.length > 160) {
    return 'Page title must be between 1 and 160 characters.';
  }
  if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug) || slug.length > 160) {
    return 'Page slug must contain only lowercase letters, numbers, and single hyphens (max 160 chars).';
  }
  if (!['default', 'service', 'legal', 'error', 'debug'].includes(template)) {
    return 'Unsupported template selected.';
  }
  if (!['draft', 'published', 'archived'].includes(status)) {
    return 'Unsupported page status selected.';
  }
  if (!Number.isInteger(navOrder) || navOrder < 0 || navOrder > 255) {
    return 'Navigation order must be an integer between 0 and 255.';
  }
  if (seoTitle.length > 160) {
    return 'SEO title must not exceed 160 characters.';
  }
  if (seoDescription.length > 300) {
    return 'SEO description must not exceed 300 characters.';
  }
  return null;
}

async function openSnapshotModal(revision) {
  const previousFocus = document.activeElement;
  const modal = document.createElement('div');
  modal.className = 'admin-modal';
  modal.setAttribute('role', 'dialog');
  modal.setAttribute('aria-modal', 'true');
  modal.innerHTML = `
    <div class="admin-modal__dialog admin-modal__dialog--wide">
      <div class="admin-panel__head">
        <div>
          <p class="admin-eyebrow">CMS Page Revision Snapshot</p>
          <h2>Revision #${esc(revision.revision_number)} — ${esc(revision.title || revision.slug || 'Snapshot')}</h2>
        </div>
        <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-snap-close>Close</button>
      </div>
      <div class="admin-item-card">
        <div class="admin-muted">Status: ${esc(revision.publish_status)} • Saved: ${esc(formatDate(revision.created_at))}</div>
        <pre class="admin-code-box">${esc(JSON.stringify(revision.content_json, null, 2))}</pre>
      </div>
    </div>
  `;
  const close = () => {
    document.removeEventListener('keydown', onKey);
    modal.remove();
    if (previousFocus instanceof HTMLElement) previousFocus.focus();
  };
  const onKey = (e) => {
    if (e.key === 'Escape') close();
  };
  modal.addEventListener('click', (e) => {
    if (e.target === modal) close();
  });
  modal.querySelector('[data-snap-close]').addEventListener('click', close);
  document.addEventListener('keydown', onKey);
  document.body.appendChild(modal);
  modal.querySelector('[data-snap-close]').focus();
}

async function previewPageById(id, title, overrides = null) {
  const res = overrides
    ? await apiRequest('/admin/cms/page-preview.php', {
        method: 'POST',
        body: { id, ...overrides },
      })
    : await apiRequest(`/admin/cms/page-preview.php${buildQuery({ id })}`);

  openPreviewModal({
    title: `Preview: ${res.page?.title || title || 'Page'}`,
    html: res.preview_html || '',
    note: 'Rendered through CmsPublishingPreviewService using current saved sections, navigation, footer, media, and design tokens.',
  });
}

async function renderListMode({ body, hasCapability }) {
  const canEdit = hasCapability('cms.pages.manage');
  const canSeo = hasCapability('cms.seo.view');
  const canSections = hasCapability('cms.content.manage');
  const state = {
    pages: [],
    q: '',
    status: '',
    template: '',
  };

  body.innerHTML = `
    <div class="admin-alert">
      Status changes and revisions persist immediately in MySQL and PHP preview snapshots. The 20 core approved public URLs are protected against slug renames or deletion. Static HTML regeneration uses the PHP CLI publisher workflow (<code>scripts/build.php</code>).
    </div>
    <section id="pages-kpis" class="admin-stats" aria-label="Page summary"></section>
    <section class="admin-panel">
      <div class="admin-toolbar">
        <div class="admin-field">
          <label for="pg-q">Search title or slug</label>
          <input id="pg-q" class="admin-input" type="search" placeholder="e.g. electrical-services or Home">
        </div>
        <div class="admin-field">
          <label for="pg-status">Status</label>
          <select id="pg-status" class="admin-select">
            <option value="">All Statuses</option>
            <option value="published">Published</option>
            <option value="draft">Draft</option>
            <option value="archived">Archived</option>
          </select>
        </div>
        <div class="admin-field">
          <label for="pg-template">Template</label>
          <select id="pg-template" class="admin-select">
            <option value="">All Templates</option>
            <option value="default">Default</option>
            <option value="service">Service</option>
            <option value="legal">Legal</option>
            <option value="error">Error</option>
            <option value="debug">Debug</option>
          </select>
        </div>
        <div class="admin-btn-group">
          <button type="button" class="admin-btn admin-btn--secondary" id="pg-refresh">Refresh</button>
          ${canEdit ? `<a class="admin-btn admin-btn--primary" href="${esc(siteUrl('/admin/pages/create.html'))}">+ Create Page</a>` : ''}
        </div>
      </div>
      <div id="pg-list-container"></div>
    </section>
  `;

  const kpisEl = body.querySelector('#pages-kpis');
  const listEl = body.querySelector('#pg-list-container');

  const drawTable = () => {
    const q = state.q.trim().toLowerCase();
    const filtered = state.pages.filter((page) => {
      if (state.status && page.status !== state.status) return false;
      if (state.template && page.template !== state.template) return false;
      if (q) {
        const hay = `${page.title || ''} ${page.slug || ''} ${page.seo_title || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const total = state.pages.length;
    const published = state.pages.filter((p) => p.status === 'published').length;
    const draft = state.pages.filter((p) => p.status === 'draft').length;
    const archived = state.pages.filter((p) => p.status === 'archived').length;
    const protectedCount = state.pages.filter((p) => CORE_PUBLIC_SLUGS.includes(p.slug)).length;

    kpisEl.innerHTML = `
      <div><dt>Total Pages</dt><dd>${esc(total)}</dd></div>
      <div><dt>Published</dt><dd>${esc(published)}</dd></div>
      <div><dt>Drafts</dt><dd>${esc(draft)}</dd></div>
      <div><dt>Archived</dt><dd>${esc(archived)}</dd></div>
      <div><dt>Protected Public URLs</dt><dd>${esc(protectedCount)}</dd></div>
    `;

    if (filtered.length === 0) {
      renderEmpty(listEl, 'No CMS pages match your search filters.');
      return;
    }

    listEl.innerHTML = `
      <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Title & Slug</th>
              <th>Template</th>
              <th>Navigation</th>
              <th>Status</th>
              <th>Updated</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            ${filtered.map((p) => {
              const isCore = CORE_PUBLIC_SLUGS.includes(p.slug);
              const nextPublishStatus = p.status === 'published' ? 'draft' : 'published';
              const nextPublishLabel = p.status === 'published' ? 'Unpublish' : 'Publish';
              const isArchived = p.status === 'archived';
              return `
                <tr>
                  <td>
                    <div><strong>${esc(p.title)}</strong></div>
                    <div class="admin-muted">/${esc(p.slug === 'index' ? '' : `${p.slug}.html`)}</div>
                    ${isCore ? '<span class="admin-badge admin-badge--info">Core Public URL</span>' : ''}
                  </td>
                  <td><code>${esc(p.template)}</code></td>
                  <td>${p.nav_visible ? `Visible (#${esc(p.nav_order)})` : '<span class="admin-muted">Hidden</span>'}</td>
                  <td>${statusBadgeHtml(p.status)}</td>
                  <td>${esc(formatDate(p.updated_at || p.created_at))}</td>
                  <td>
                    <div class="admin-btn-group">
                      <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/pages/edit.html?id=${p.id}`))}">Edit</a>
                      ${canSections ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/sections/index.html?page_id=${p.id}`))}">Sections</a>` : ''}
                      ${canSeo ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/seo/index.html?page_id=${p.id}`))}">SEO</a>` : ''}
                      <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-act="preview" data-id="${esc(p.id)}">Preview</button>
                      ${canEdit ? `<button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-act="duplicate" data-id="${esc(p.id)}">Duplicate</button>` : ''}
                      ${canEdit && !isArchived ? `<button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-act="status" data-next="${esc(nextPublishStatus)}" data-id="${esc(p.id)}">${esc(nextPublishLabel)}</button>` : ''}
                      ${canEdit ? `<button type="button" class="admin-btn ${isArchived ? 'admin-btn--secondary' : 'admin-btn--danger'} admin-btn--sm" data-act="status" data-next="${isArchived ? 'draft' : 'archived'}" data-id="${esc(p.id)}">${isArchived ? 'Restore Draft' : 'Archive'}</button>` : ''}
                      ${canEdit && !isCore ? `<button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-act="delete" data-id="${esc(p.id)}">Delete</button>` : ''}
                    </div>
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    `;

    for (const btn of listEl.querySelectorAll('[data-act]')) {
      btn.addEventListener('click', async () => {
        const action = btn.getAttribute('data-act');
        const id = Number(btn.getAttribute('data-id'));
        const target = state.pages.find((item) => Number(item.id) === id);
        if (!target) return;

        if (action === 'preview') {
          btn.disabled = true;
          try {
            await previewPageById(id, target.title);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Could not render page preview.', 'error');
          } finally {
            btn.disabled = false;
          }
          return;
        }

        if (action === 'delete') {
          if (CORE_PUBLIC_SLUGS.includes(target.slug)) {
            showToast('Core public pages are protected and cannot be deleted.', 'error');
            return;
          }
          const ok = await confirmDialog({
            title: 'Delete CMS Page',
            message: `Delete "${target.title}" (/${target.slug}) and rebuild the public static release?`,
            confirmLabel: 'Delete Page',
            dangerous: true,
          });
          if (!ok) return;
          btn.disabled = true;
          try {
            await apiRequest('/admin/cms/page-delete.php', {
              method: 'DELETE',
              body: { id },
            });
            showToast('CMS page deleted and public release rebuilt.', 'success');
            await loadPages();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Page deletion failed.', 'error');
          } finally {
            btn.disabled = false;
          }
          return;
        }

        if (action === 'duplicate') {
          const ok = await confirmDialog({
            title: 'Duplicate CMS Page',
            message: `Create a draft copy of "${target.title}" including all of its sections?`,
            confirmLabel: 'Duplicate Page',
          });
          if (!ok) return;
          btn.disabled = true;
          try {
            const res = await apiRequest('/admin/cms/page-duplicate.php', {
              method: 'POST',
              body: { id },
            });
            showToast(`Created draft duplicate: ${res.page?.slug || 'copy'}`, 'success');
            await loadPages();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Duplication failed.', 'error');
          } finally {
            btn.disabled = false;
          }
          return;
        }

        if (action === 'status') {
          const nextStatus = btn.getAttribute('data-next');
          const ok = await confirmDialog({
            title: `${nextStatus === 'archived' ? 'Archive' : nextStatus === 'published' ? 'Publish' : 'Set Draft Status'} Page`,
            message: `Change "${target.title}" (/${target.slug}) from "${target.status}" to "${nextStatus}" and ${nextStatus === 'published' ? 'build the public static release' : 'rebuild the public static release'}?`,
            confirmLabel: `Change to ${nextStatus}`,
            dangerous: nextStatus === 'archived',
          });
          if (!ok) return;
          btn.disabled = true;
          try {
            const data = await apiRequest('/admin/cms/page-publish.php', {
              method: 'POST',
              body: { id, status: nextStatus },
            });
            showToast(`Page "${target.title}" released to ${nextStatus}. Built ${data.release.built_pages} pages.`, 'success');
            await loadPages();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Status update failed.', 'error');
          } finally {
            btn.disabled = false;
          }
        }
      });
    }
  };

  const loadPages = async () => {
    renderLoading(listEl, 'Loading CMS pages from MySQL...');
    try {
      const data = await apiRequest('/admin/cms/pages.php');
      state.pages = Array.isArray(data.pages) ? data.pages : [];
      drawTable();
    } catch (error) {
      if (requireAuthenticated(error)) return;
      renderError(listEl, error.message || 'Failed to load CMS pages.');
    }
  };

  body.querySelector('#pg-q').addEventListener('input', (e) => {
    state.q = e.target.value;
    drawTable();
  });
  body.querySelector('#pg-status').addEventListener('change', (e) => {
    state.status = e.target.value;
    drawTable();
  });
  body.querySelector('#pg-template').addEventListener('change', (e) => {
    state.template = e.target.value;
    drawTable();
  });
  body.querySelector('#pg-refresh').addEventListener('click', loadPages);

  await loadPages();
}

async function renderCreateMode({ body, capabilities }) {
  renderLoading(body, 'Loading page templates...');
  let templates = ['default', 'service', 'legal', 'error', 'debug'];
  try {
    const res = await apiRequest('/admin/cms/templates.php');
    if (Array.isArray(res.templates) && res.templates.length > 0) {
      templates = res.templates;
    }
  } catch (error) {
    if (requireAuthenticated(error)) return;
    renderError(body, error.message || 'Unable to load templates.');
    return;
  }

  let selectedOgImageId = null;

  body.innerHTML = `
    <div class="admin-panel">
      <div class="admin-panel__head">
        <h2>New CMS Page Metadata</h2>
        <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/pages/index.html'))}">Back to Pages</a>
      </div>
      <form id="pg-create-form" class="admin-form">
        <div class="admin-form-grid">
          <div class="admin-field">
            <label for="c-title">Page Title *</label>
            <input id="c-title" name="title" type="text" required maxlength="160" placeholder="e.g. Facility Safety Audit">
          </div>
          <div class="admin-field">
            <label for="c-slug">URL Slug *</label>
            <input id="c-slug" name="slug" type="text" required maxlength="160" placeholder="facility-safety-audit">
            <p class="admin-help">Lowercase letters, numbers, and single hyphens only.</p>
          </div>
          <div class="admin-field">
            <label for="c-template">Template</label>
            <select id="c-template" name="template">
              ${templates.map((tpl) => `<option value="${esc(tpl)}">${esc(tpl)}</option>`).join('')}
            </select>
          </div>
          <div class="admin-field">
            <label for="c-status">Initial Status</label>
            <select id="c-status" name="status">
              <option value="draft">Draft</option>
              <option value="published">Published</option>
            </select>
          </div>
          <div class="admin-field">
            <label for="c-nav-order">Navigation Order (0–255)</label>
            <input id="c-nav-order" name="nav_order" type="number" min="0" max="255" value="0">
          </div>
          <div class="admin-field">
            <label class="admin-check-row" for="c-nav-visible">
              <input id="c-nav-visible" name="nav_visible" type="checkbox">
              <span>Show page flag in navigation</span>
            </label>
          </div>
          <div class="admin-field">
            <label for="c-seo-title">SEO Title (optional, max 160)</label>
            <input id="c-seo-title" name="seo_title" type="text" maxlength="160">
          </div>
          <div class="admin-field">
            <label>OpenGraph Image (optional)</label>
            <div class="admin-btn-group">
              <span id="c-og-label" class="admin-muted">None selected</span>
              <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="c-pick-og">Select Media</button>
              <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="c-clear-og" hidden>Clear</button>
            </div>
          </div>
          <div class="admin-field admin-field--full">
            <label for="c-seo-desc">Meta Description (optional, max 300)</label>
            <textarea id="c-seo-desc" name="seo_description" maxlength="300"></textarea>
          </div>
        </div>
        <hr>
        <div class="admin-form-grid">
          <div class="admin-field">
            <label for="c-starter">Optional Starter Section</label>
            <select id="c-starter" name="starter">
              <option value="text_block">Starter Text Block Section</option>
              <option value="hero">Hero Banner Section</option>
              <option value="none">No initial sections (add later in Section Editor)</option>
            </select>
          </div>
          <div class="admin-field">
            <label for="c-starter-heading">Starter Section Heading</label>
            <input id="c-starter-heading" name="starter_heading" type="text" maxlength="160" placeholder="Overview">
          </div>
          <div class="admin-field admin-field--full">
            <label for="c-starter-body">Starter Section Body / Subheading</label>
            <textarea id="c-starter-body" name="starter_body" maxlength="3000" placeholder="Enter initial section copy..."></textarea>
          </div>
        </div>
        <p id="c-msg" class="admin-message" aria-live="polite"></p>
        <div class="admin-btn-group">
          <button type="submit" class="admin-btn admin-btn--primary" id="c-submit">Create CMS Page</button>
          <a class="admin-btn admin-btn--secondary" href="${esc(siteUrl('/admin/pages/index.html'))}">Cancel</a>
        </div>
      </form>
    </div>
  `;

  const titleEl = body.querySelector('#c-title');
  const slugEl = body.querySelector('#c-slug');
  const ogLabelEl = body.querySelector('#c-og-label');
  const clearOgBtn = body.querySelector('#c-clear-og');
  const msgEl = body.querySelector('#c-msg');
  let slugEditedManually = false;

  titleEl.addEventListener('input', () => {
    if (!slugEditedManually) {
      slugEl.value = slugify(titleEl.value);
    }
  });
  slugEl.addEventListener('input', () => {
    slugEditedManually = slugEl.value.trim().length > 0;
  });

  body.querySelector('#c-pick-og').addEventListener('click', () => {
    openMediaPicker({
      capabilities,
      onSelect: (media) => {
        selectedOgImageId = Number(media.id);
        ogLabelEl.textContent = `Media #${media.id}: ${media.original_name || media.stored_filename}`;
        clearOgBtn.hidden = false;
      },
    });
  });

  clearOgBtn.addEventListener('click', () => {
    selectedOgImageId = null;
    ogLabelEl.textContent = 'None selected';
    clearOgBtn.hidden = true;
  });

  body.querySelector('#pg-create-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    msgEl.textContent = '';

    const formData = new FormData(event.currentTarget);
    const requestedStatus = String(formData.get('status') || 'draft');
    const payload = {
      title: String(formData.get('title') || '').trim(),
      slug: String(formData.get('slug') || '').trim(),
      template: String(formData.get('template') || 'default'),
      status: 'draft',
      nav_visible: formData.get('nav_visible') ? 1 : 0,
      nav_order: Number(formData.get('nav_order') || 0),
      seo_title: String(formData.get('seo_title') || '').trim() || null,
      seo_description: String(formData.get('seo_description') || '').trim() || null,
      og_image_id: selectedOgImageId,
      sections: [],
    };

    const validationError = validatePageForm(payload);
    if (validationError) {
      msgEl.textContent = validationError;
      return;
    }

    const starter = String(formData.get('starter') || 'none');
    const starterHeading = String(formData.get('starter_heading') || '').trim() || payload.title;
    const starterBody = String(formData.get('starter_body') || '').trim() || `${payload.title} service information.`;

    if (starter === 'text_block') {
      payload.sections.push({
        section_type: 'text_block',
        sort_order: 0,
        is_enabled: 1,
        background_variant: 'default',
        content_json: {
          heading: starterHeading,
          content: starterBody,
        },
      });
    } else if (starter === 'hero') {
      payload.sections.push({
        section_type: 'hero',
        sort_order: 0,
        is_enabled: 1,
        background_variant: 'dark',
        content_json: {
          heading: starterHeading,
          subheading: starterBody.slice(0, 500),
          cta_text: 'Request Service',
          cta_url: '/contact.html',
        },
      });
    }

    const submitBtn = body.querySelector('#c-submit');
    submitBtn.disabled = true;
    try {
      const res = await apiRequest('/admin/cms/page-create.php', {
        method: 'POST',
        body: payload,
      });
      if (requestedStatus !== 'draft' && res.page?.id) {
        const release = await apiRequest('/admin/cms/page-publish.php', {
          method: 'POST',
          body: { id: res.page.id, status: requestedStatus },
        });
        showToast(`CMS page created and released to ${requestedStatus}. Built ${release.release.built_pages} pages.`, 'success');
      } else {
        showToast('CMS page created and initial revision saved.', 'success');
      }
      if (res.page?.id) {
        window.location.assign(siteUrl(`/admin/pages/edit.html?id=${encodeURIComponent(String(res.page.id))}`));
      } else {
        window.location.assign(siteUrl('/admin/pages/index.html'));
      }
    } catch (error) {
      if (!requireAuthenticated(error)) {
        msgEl.textContent = error.message || 'Page creation failed.';
      }
      submitBtn.disabled = false;
    }
  });
}

async function renderEditMode({ body, capabilities, hasCapability }) {
  const canEdit = hasCapability('cms.pages.manage');
  const canSections = hasCapability('cms.content.manage');
  const canSeo = hasCapability('cms.seo.view');
  const params = new URLSearchParams(window.location.search);
  const pageId = Number(params.get('id') || 0);

  if (pageId <= 0) {
    renderLoading(body, 'Loading available CMS pages...');
    try {
      const listRes = await apiRequest('/admin/cms/pages.php');
      const pages = Array.isArray(listRes.pages) ? listRes.pages : [];
      if (pages.length === 0) {
        renderEmpty(body, 'No CMS pages found. Create one first.');
        return;
      }
      body.innerHTML = `
        <section class="admin-panel">
          <div class="admin-panel__head">
            <h2>Select a CMS Page to Edit</h2>
            <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/pages/index.html'))}">View All Pages</a>
          </div>
          <div class="admin-list-stack">
            ${pages.map((p) => `
              <div class="admin-item-card">
                <div class="admin-item-card__head">
                  <div>
                    <strong>${esc(p.title)}</strong>
                    <div class="admin-muted">/${esc(p.slug)}</div>
                  </div>
                  <div class="admin-btn-group">
                    ${statusBadgeHtml(p.status)}
                    <a class="admin-btn admin-btn--primary admin-btn--sm" href="${esc(siteUrl(`/admin/pages/edit.html?id=${p.id}`))}">Open Editor</a>
                  </div>
                </div>
              </div>
            `).join('')}
          </div>
        </section>
      `;
    } catch (error) {
      if (!requireAuthenticated(error)) renderError(body, error.message || 'Could not load CMS pages.');
    }
    return;
  }

  let pageData = null;
  let sectionsData = [];
  let revisionsData = [];
  let templates = ['default', 'service', 'legal', 'error', 'debug'];
  let activeTab = params.get('tab') || 'details';

  const loadAll = async () => {
    renderLoading(body, 'Loading page details and revision history...');
    try {
      const [pageRes, tplRes, revRes] = await Promise.all([
        apiRequest(`/admin/cms/page.php${buildQuery({ id: pageId })}`),
        apiRequest('/admin/cms/templates.php'),
        apiRequest(`/admin/cms/page-revisions.php${buildQuery({ page_id: pageId })}`),
      ]);
      pageData = pageRes.page;
      sectionsData = Array.isArray(pageRes.sections) ? pageRes.sections : [];
      revisionsData = Array.isArray(revRes.revisions) ? revRes.revisions : [];
      if (Array.isArray(tplRes.templates) && tplRes.templates.length > 0) {
        templates = tplRes.templates;
      }
      renderWorkspace();
    } catch (error) {
      if (requireAuthenticated(error)) return;
      renderError(body, error.message || 'Failed to load CMS page.');
    }
  };

  const renderWorkspace = () => {
    const p = pageData;
    const isCore = CORE_PUBLIC_SLUGS.includes(p.slug);
    let selectedOgImageId = p.og_image_id ? Number(p.og_image_id) : null;

    body.innerHTML = `
      <div class="admin-panel">
        <div class="admin-panel__head">
          <div>
            <div class="admin-btn-group">
              ${statusBadgeHtml(p.status)}
              ${isCore ? '<span class="admin-badge admin-badge--info">Protected Core Public URL</span>' : ''}
              <span class="admin-muted">ID #${esc(p.id)} • Slug: <code>${esc(p.slug)}</code></span>
            </div>
          </div>
          <div class="admin-btn-group">
            <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/pages/index.html'))}">All Pages</a>
            ${canSections ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/sections/index.html?page_id=${p.id}`))}">Section Editor (${esc(sectionsData.length)})</a>` : ''}
            ${canSeo ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/seo/index.html?page_id=${p.id}`))}">SEO Settings</a>` : ''}
            <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="ed-preview">Preview Page</button>
            ${canEdit ? '<button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="ed-duplicate">Duplicate</button>' : ''}
          </div>
        </div>

        <div class="admin-tabs" role="tablist">
          <button type="button" class="admin-tab ${activeTab === 'details' ? 'is-active' : ''}" data-tab="details">Page Metadata & Status</button>
          <button type="button" class="admin-tab ${activeTab === 'sections' ? 'is-active' : ''}" data-tab="sections">Sections Summary (${esc(sectionsData.length)})</button>
          <button type="button" class="admin-tab ${activeTab === 'revisions' ? 'is-active' : ''}" data-tab="revisions">Revisions (${esc(revisionsData.length)})</button>
        </div>

        <div id="ed-tab-body"></div>
      </div>
    `;

    for (const tabBtn of body.querySelectorAll('[data-tab]')) {
      tabBtn.addEventListener('click', () => {
        activeTab = tabBtn.getAttribute('data-tab');
        renderWorkspace();
      });
    }

    body.querySelector('#ed-preview').addEventListener('click', async () => {
      const form = body.querySelector('#ed-meta-form');
      const overrides = form
        ? {
            title: form.querySelector('#e-title')?.value,
            seo_title: form.querySelector('#e-seo-title')?.value,
            seo_description: form.querySelector('#e-seo-desc')?.value,
          }
        : null;
      try {
        await previewPageById(p.id, p.title, overrides);
      } catch (error) {
        if (!requireAuthenticated(error)) showToast(error.message || 'Preview failed.', 'error');
      }
    });

    const dupBtn = body.querySelector('#ed-duplicate');
    if (dupBtn) {
      dupBtn.addEventListener('click', async () => {
        const ok = await confirmDialog({
          title: 'Duplicate Page',
          message: `Create a draft duplicate of "${p.title}" and open its editor?`,
          confirmLabel: 'Duplicate',
        });
        if (!ok) return;
        dupBtn.disabled = true;
        try {
          const res = await apiRequest('/admin/cms/page-duplicate.php', {
            method: 'POST',
            body: { id: p.id },
          });
          showToast('Page duplicated.', 'success');
          if (res.page?.id) {
            window.location.assign(siteUrl(`/admin/pages/edit.html?id=${encodeURIComponent(String(res.page.id))}`));
          }
        } catch (error) {
          if (!requireAuthenticated(error)) showToast(error.message || 'Duplication failed.', 'error');
          dupBtn.disabled = false;
        }
      });
    }

    const tabBody = body.querySelector('#ed-tab-body');

    if (activeTab === 'details') {
      tabBody.innerHTML = `
        <form id="ed-meta-form" class="admin-form">
          <div class="admin-form-grid">
            <div class="admin-field">
              <label for="e-title">Page Title *</label>
              <input id="e-title" name="title" type="text" required maxlength="160" value="${esc(p.title)}" ${canEdit ? '' : 'disabled'}>
            </div>
            <div class="admin-field">
              <label for="e-slug">URL Slug *</label>
              <input id="e-slug" name="slug" type="text" required maxlength="160" value="${esc(p.slug)}" ${isCore || !canEdit ? 'readonly' : ''}>
              ${isCore ? '<p class="admin-help">Locked because this is one of the 20 approved public URLs.</p>' : ''}
            </div>
            <div class="admin-field">
              <label for="e-template">Template</label>
              <select id="e-template" name="template" ${canEdit ? '' : 'disabled'}>
                ${templates.map((tpl) => `<option value="${esc(tpl)}" ${p.template === tpl ? 'selected' : ''}>${esc(tpl)}</option>`).join('')}
              </select>
            </div>
            <div class="admin-field">
              <label for="e-status">Status</label>
              <select id="e-status" name="status" ${canEdit ? '' : 'disabled'}>
                <option value="draft" ${p.status === 'draft' ? 'selected' : ''}>Draft</option>
                <option value="published" ${p.status === 'published' ? 'selected' : ''}>Published</option>
                <option value="archived" ${p.status === 'archived' ? 'selected' : ''}>Archived</option>
              </select>
            </div>
            <div class="admin-field">
              <label for="e-nav-order">Navigation Order (0–255)</label>
              <input id="e-nav-order" name="nav_order" type="number" min="0" max="255" value="${esc(p.nav_order ?? 0)}" ${canEdit ? '' : 'disabled'}>
            </div>
            <div class="admin-field">
              <label class="admin-check-row" for="e-nav-visible">
                <input id="e-nav-visible" name="nav_visible" type="checkbox" ${p.nav_visible ? 'checked' : ''} ${canEdit ? '' : 'disabled'}>
                <span>Visible in page navigation metadata</span>
              </label>
            </div>
            <div class="admin-field">
              <label for="e-seo-title">SEO Title (max 160)</label>
              <input id="e-seo-title" name="seo_title" type="text" maxlength="160" value="${esc(p.seo_title || '')}" ${canEdit ? '' : 'disabled'}>
            </div>
            <div class="admin-field">
              <label>OpenGraph Image ID</label>
              <div class="admin-btn-group">
                <span id="e-og-label" class="admin-muted">${selectedOgImageId ? `Media #${esc(selectedOgImageId)}` : 'None selected'}</span>
                ${canEdit ? `<button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="e-pick-og">Select Media</button>
                <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="e-clear-og" ${selectedOgImageId ? '' : 'hidden'}>Clear</button>` : ''}
              </div>
            </div>
            <div class="admin-field admin-field--full">
              <label for="e-seo-desc">Meta Description (max 300)</label>
              <textarea id="e-seo-desc" name="seo_description" maxlength="300" ${canEdit ? '' : 'disabled'}>${esc(p.seo_description || '')}</textarea>
            </div>
          </div>
          <p id="e-msg" class="admin-message" aria-live="polite"></p>
          ${canEdit ? `
            <div class="admin-btn-group">
              <button type="submit" class="admin-btn admin-btn--primary" id="e-save">Save Changes & Create Revision</button>
            </div>
          ` : ''}
        </form>
      `;

      const msgEl = tabBody.querySelector('#e-msg');
      const ogLabel = tabBody.querySelector('#e-og-label');
      const clearOg = tabBody.querySelector('#e-clear-og');

      tabBody.querySelector('#e-pick-og')?.addEventListener('click', () => {
        openMediaPicker({
          capabilities,
          onSelect: (media) => {
            selectedOgImageId = Number(media.id);
            ogLabel.textContent = `Media #${media.id}: ${media.original_name || media.stored_filename}`;
            if (clearOg) clearOg.hidden = false;
          },
        });
      });
      clearOg?.addEventListener('click', () => {
        selectedOgImageId = null;
        ogLabel.textContent = 'None selected';
        clearOg.hidden = true;
      });

      tabBody.querySelector('#ed-meta-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!canEdit) return;
        msgEl.textContent = '';

        const formData = new FormData(event.currentTarget);
        const payload = {
          id: p.id,
          title: String(formData.get('title') || '').trim(),
          slug: isCore ? p.slug : String(formData.get('slug') || '').trim(),
          template: String(formData.get('template') || 'default'),
          status: String(formData.get('status') || 'draft'),
          nav_visible: formData.get('nav_visible') ? 1 : 0,
          nav_order: Number(formData.get('nav_order') || 0),
          seo_title: String(formData.get('seo_title') || '').trim() || null,
          seo_description: String(formData.get('seo_description') || '').trim() || null,
          og_image_id: selectedOgImageId,
        };

        const errMsg = validatePageForm(payload);
        if (errMsg) {
          msgEl.textContent = errMsg;
          return;
        }

        const saveBtn = tabBody.querySelector('#e-save');
        saveBtn.disabled = true;
        try {
          await apiRequest('/admin/cms/page-update.php', {
            method: 'PATCH',
            body: { ...payload, status: p.status },
          });
          const data = await apiRequest('/admin/cms/page-publish.php', {
            method: 'POST',
            body: { id: p.id, status: payload.status },
          });
          showToast(`Page updated and released to ${payload.status}. Built ${data.release.built_pages} pages.`, 'success');
          await loadAll();
        } catch (error) {
          if (!requireAuthenticated(error)) {
            msgEl.textContent = error.message || 'Page update failed.';
          }
          saveBtn.disabled = false;
        }
      });
    } else if (activeTab === 'sections') {
      tabBody.innerHTML = `
        <div class="admin-stack-lg">
          <div class="admin-panel__head">
            <p class="admin-muted">Sections render in ascending sort order on this page. Use the Section Editor to add, reorder, toggle, or edit component fields.</p>
            ${canSections ? `<a class="admin-btn admin-btn--primary admin-btn--sm" href="${esc(siteUrl(`/admin/sections/index.html?page_id=${p.id}`))}">Manage Sections in Editor</a>` : ''}
          </div>
          ${sectionsData.length === 0 ? '<div class="admin-state">No CMS sections assigned to this page yet.</div>' : `
            <div class="admin-list-stack">
              ${sectionsData.map((sec) => `
                <div class="admin-item-card">
                  <div class="admin-item-card__head">
                    <div>
                      <strong>#${esc(sec.sort_order)} — <code>${esc(sec.section_type)}</code></strong>
                      <span class="admin-muted"> • Background: ${esc(sec.background_variant || 'default')}</span>
                    </div>
                    <span class="admin-badge ${sec.is_enabled ? 'admin-badge--success' : 'admin-badge--archived'}">${sec.is_enabled ? 'Enabled' : 'Disabled'}</span>
                  </div>
                  <div class="admin-muted">${esc(sec.content_json?.heading || sec.content_json?.title || 'Section block')}</div>
                </div>
              `).join('')}
            </div>
          `}
        </div>
      `;
    } else {
      tabBody.innerHTML = revisionsData.length === 0
        ? '<div class="admin-state">No saved revisions for this page yet.</div>'
        : `
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>Revision</th>
                  <th>Title / Slug</th>
                  <th>Status</th>
                  <th>Sections</th>
                  <th>Saved At</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                ${revisionsData.map((rev) => {
                  const snapSections = Array.isArray(rev.content_json?.sections) ? rev.content_json.sections.length : '—';
                  return `
                    <tr>
                      <td><strong>Rev #${esc(rev.revision_number)}</strong></td>
                      <td>${esc(rev.title || p.title)} <div class="admin-muted">/${esc(rev.slug || p.slug)}</div></td>
                      <td>${statusBadgeHtml(rev.publish_status)}</td>
                      <td>${esc(snapSections)}</td>
                      <td>${esc(formatDate(rev.created_at))}</td>
                      <td>
                        <div class="admin-btn-group">
                          <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-rev-inspect="${esc(rev.id)}">Inspect Snapshot</button>
                          ${canEdit ? `<button type="button" class="admin-btn admin-btn--danger admin-btn--sm" data-rev-restore="${esc(rev.id)}">Restore</button>` : ''}
                        </div>
                      </td>
                    </tr>
                  `;
                }).join('')}
              </tbody>
            </table>
          </div>
        `;

      for (const btn of tabBody.querySelectorAll('[data-rev-inspect]')) {
        btn.addEventListener('click', () => {
          const revId = Number(btn.getAttribute('data-rev-inspect'));
          const rev = revisionsData.find((r) => Number(r.id) === revId);
          if (rev) openSnapshotModal(rev);
        });
      }

      for (const btn of tabBody.querySelectorAll('[data-rev-restore]')) {
        btn.addEventListener('click', async () => {
          const revId = Number(btn.getAttribute('data-rev-restore'));
          const rev = revisionsData.find((r) => Number(r.id) === revId);
          if (!rev) return;
          const ok = await confirmDialog({
            title: `Restore Revision #${rev.revision_number}`,
            message: 'Restoring replaces current page metadata and all sections with the saved snapshot, then records a new revision.',
            confirmLabel: 'Restore Revision',
            dangerous: true,
          });
          if (!ok) return;
          btn.disabled = true;
          try {
            await apiRequest('/admin/cms/page-restore.php', {
              method: 'POST',
              body: { page_id: p.id, revision_id: revId },
            });
            showToast(`Restored Revision #${rev.revision_number}.`, 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Restore failed.', 'error');
            btn.disabled = false;
          }
        });
      }
    }
  };

  await loadAll();
}

const configByMode = {
  list: {
    title: 'CMS Pages',
    eyebrow: 'Website Content Structure',
    breadcrumbs: [{ label: 'Pages' }],
  },
  create: {
    title: 'Create CMS Page',
    eyebrow: 'Website Content Structure',
    breadcrumbs: [{ label: 'Pages', href: '/admin/pages/index.html' }, { label: 'Create Page' }],
  },
  edit: {
    title: 'Edit CMS Page',
    eyebrow: 'Website Content Structure',
    breadcrumbs: [{ label: 'Pages', href: '/admin/pages/index.html' }, { label: 'Edit Page' }],
  },
}[mode] || {
  title: 'CMS Pages',
  eyebrow: 'Website Content Structure',
  breadcrumbs: [{ label: 'Pages' }],
};

initAdminShell({
  activeNav: 'pages',
  title: configByMode.title,
  eyebrow: configByMode.eyebrow,
  breadcrumbs: configByMode.breadcrumbs,
  requiredCapabilities: ['cms.pages.manage'],
  onReady: async (context) => {
    if (mode === 'create') {
      await renderCreateMode(context);
    } else if (mode === 'edit') {
      await renderEditMode(context);
    } else {
      await renderListMode(context);
    }
  },
});
