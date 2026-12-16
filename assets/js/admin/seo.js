import { apiRequest, buildQuery, requireAuthenticated, siteUrl } from './api.js';
import {
  esc,
  initAdminShell,
  openMediaPicker,
  renderEmpty,
  renderError,
  renderLoading,
  showToast,
} from './shell.js';

initAdminShell({
  activeNav: 'seo',
  title: 'SEO & Structured Data Manager',
  eyebrow: 'Search Metadata & Validation',
  breadcrumbs: [{ label: 'SEO Manager' }],
  requiredCapabilities: ['cms.seo.view'],
  onReady: async ({ body, capabilities, hasCapability }) => {
    const canManage = hasCapability('cms.seo.manage');
    const canValidate = hasCapability('cms.seo.validate');
    const params = new URLSearchParams(window.location.search);

    const state = {
      overview: null,
      pages: [],
      selectedPageId: Number(params.get('page_id') || 0) || null,
      search: '',
    };

    const loadAll = async () => {
      renderLoading(body, 'Loading SEO audit overview and page metadata...');
      try {
        const [ovRes, listRes] = await Promise.all([
          apiRequest('/admin/cms/seo-overview.php'),
          apiRequest('/admin/cms/seo.php'),
        ]);
        state.overview = ovRes.overview || null;
        state.pages = Array.isArray(listRes.pages) ? listRes.pages : [];
        if (!state.selectedPageId && state.pages.length > 0) {
          state.selectedPageId = Number(state.pages[0].id);
        }
        renderWorkspace();
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(body, error.message || 'Unable to load SEO records.');
      }
    };

    const renderWorkspace = async () => {
      const ov = state.overview || {};
      const q = state.search.trim().toLowerCase();
      const filteredPages = state.pages.filter((p) => {
        if (!q) return true;
        return `${p.title || ''} ${p.slug || ''} ${p.seo_title || ''}`.toLowerCase().includes(q);
      });

      body.innerHTML = `
        <section class="admin-stats" aria-label="SEO coverage summary">
          <div><dt>Total Pages</dt><dd>${esc(ov.total_pages ?? 0)}</dd></div>
          <div><dt>With SEO Titles</dt><dd>${esc(ov.pages_with_seo_titles ?? 0)}</dd></div>
          <div><dt>Missing Descriptions</dt><dd>${esc(ov.pages_missing_descriptions ?? 0)}</dd></div>
          <div><dt>Missing Canonicals</dt><dd>${esc(ov.missing_canonical_urls ?? 0)}</dd></div>
          <div><dt>Missing Social Image</dt><dd>${esc(ov.missing_social_images ?? 0)}</dd></div>
          <div><dt>Non-Published / Excluded</dt><dd>${esc(ov.pages_excluded_from_indexing ?? 0)}</dd></div>
        </section>

        <div class="admin-alert">
          <strong>Schema Scope Notice:</strong> Supported MySQL SEO fields are <code>seo_title</code>, <code>seo_description</code>, <code>canonical_url</code>, <code>og_image_id</code>, and JSON-LD <code>structured_data</code>. Robots directives (<code>index, follow</code> vs <code>noindex, nofollow</code>) are derived automatically from page slug/template/status, while <code>sitemap.xml</code> is statically released (<code>${esc(ov.sitemap_inclusion_status || 'static_sitemap_managed_by_release')}</code>). Dedicated per-page <code>og:title</code>, <code>og:description</code>, <code>twitter:*</code>, and custom <code>robots</code> override columns are not present in migrations 001–014.
        </div>

        <div class="admin-split">
          <section class="admin-panel">
            <div class="admin-toolbar">
              <div class="admin-field">
                <label for="seo-search">Filter pages</label>
                <input id="seo-search" class="admin-input" type="search" value="${esc(state.search)}" placeholder="Search title or slug...">
              </div>
            </div>
            ${filteredPages.length === 0 ? '<div class="admin-state">No pages match your search.</div>' : `
              <div class="admin-table-wrap">
                <table class="admin-table">
                  <thead>
                    <tr>
                      <th>Page</th>
                      <th>SEO Title</th>
                      <th>Meta Desc</th>
                      <th>Canonical</th>
                      <th>OG Img</th>
                      <th>Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    ${filteredPages.map((p) => `
                      <tr>
                        <td><strong>${esc(p.title)}</strong><div class="admin-muted">/${esc(p.slug)}</div></td>
                        <td><span class="admin-badge ${p.seo_title ? 'admin-badge--success' : 'admin-badge--warning'}">${p.seo_title ? 'Set' : 'Missing'}</span></td>
                        <td><span class="admin-badge ${p.seo_description ? 'admin-badge--success' : 'admin-badge--warning'}">${p.seo_description ? 'Set' : 'Missing'}</span></td>
                        <td><span class="admin-badge ${p.canonical_url ? 'admin-badge--success' : 'admin-badge--warning'}">${p.canonical_url ? 'Custom' : 'Default'}</span></td>
                        <td>${p.og_image_id ? `#${esc(p.og_image_id)}` : '<span class="admin-muted">None</span>'}</td>
                        <td><button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-seo-select="${esc(p.id)}">Edit</button></td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            `}
          </section>

          <section id="seo-detail-host" class="admin-panel" aria-live="polite"></section>
        </div>
      `;

      body.querySelector('#seo-search').addEventListener('input', (e) => {
        state.search = e.target.value;
        renderWorkspace();
      });

      for (const btn of body.querySelectorAll('[data-seo-select]')) {
        btn.addEventListener('click', () => {
          loadSeoDetail(Number(btn.getAttribute('data-seo-select')));
        });
      }

      if (state.selectedPageId) {
        await loadSeoDetail(state.selectedPageId);
      } else {
        renderEmpty(body.querySelector('#seo-detail-host'), 'Select a page to edit its SEO metadata.');
      }
    };

    const loadSeoDetail = async (pageId) => {
      state.selectedPageId = pageId;
      const host = body.querySelector('#seo-detail-host');
      renderLoading(host, `Loading SEO details for Page #${pageId}...`);

      try {
        const res = await apiRequest(`/admin/cms/seo-detail.php${buildQuery({ page_id: pageId })}`);
        const seo = res.seo || {};
        const isNoIndexSlug = ['404', 'foundation-preview'].includes(String(seo.slug || '').toLowerCase()) || seo.template === 'debug' || seo.status !== 'published';
        let ogImageId = seo.og_image_id ? Number(seo.og_image_id) : null;
        const structuredFormatted = seo.structured_data
          ? (typeof seo.structured_data === 'string' ? seo.structured_data : JSON.stringify(seo.structured_data, null, 2))
          : '';

        host.innerHTML = `
          <div class="admin-panel__head">
            <div>
              <h2>${esc(seo.title || 'Page SEO')}</h2>
              <div class="admin-muted">Slug: <code>/${esc(seo.slug)}</code> • Derived Robots: <code>${isNoIndexSlug ? 'noindex, nofollow' : 'index, follow'}</code></div>
            </div>
            <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/pages/edit.html?id=${pageId}`))}">Open Page</a>
          </div>

          <form id="seo-edit-form" class="admin-form">
            <div class="admin-field">
              <label for="sd-title">SEO Title (max 160 chars)</label>
              <input id="sd-title" name="seo_title" type="text" maxlength="160" value="${esc(seo.seo_title || '')}" ${canManage ? '' : 'disabled'}>
            </div>
            <div class="admin-field">
              <label for="sd-desc">Meta Description (max 300 chars)</label>
              <textarea id="sd-desc" name="seo_description" maxlength="300" ${canManage ? '' : 'disabled'}>${esc(seo.seo_description || '')}</textarea>
            </div>
            <div class="admin-field">
              <label for="sd-canonical">Canonical URL (same-site path or HTTPS on dgmfacilityservices.com)</label>
              <input id="sd-canonical" name="canonical_url" type="text" maxlength="255" value="${esc(seo.canonical_url || '')}" placeholder="/electrical-services.html" ${canManage ? '' : 'disabled'}>
            </div>
            <div class="admin-field">
              <label>OpenGraph Image (og_image_id)</label>
              <div class="admin-btn-group">
                <span id="sd-og-lbl" class="admin-muted">${ogImageId ? `Media #${esc(ogImageId)}` : 'None selected'}</span>
                ${canManage ? `
                  <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="sd-pick-og">Select Media</button>
                  <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="sd-clear-og" ${ogImageId ? '' : 'hidden'}>Clear</button>
                ` : ''}
              </div>
            </div>
            <div class="admin-field">
              <label for="sd-schema">Structured Data (JSON-LD)</label>
              <textarea id="sd-schema" name="structured_data" placeholder='{"@context":"https://schema.org","@type":"Service","name":"..."}' ${canManage ? '' : 'disabled'}>${esc(structuredFormatted)}</textarea>
              <p class="admin-help">Allowed @type schemas: Organization, LocalBusiness, Service, WebSite, WebPage, BreadcrumbList, FAQPage.</p>
            </div>

            <div class="admin-item-card">
              <strong>Derived / Schema-Gated Metadata (Read-only)</strong>
              <div class="admin-muted">Robots directive: <code>${isNoIndexSlug ? 'noindex, nofollow' : 'index, follow'}</code> (derived from publish status & template; no standalone column)</div>
              <div class="admin-muted">OG Title / OG Description / Twitter overrides: fall back to SEO Title & Meta Description (not stored as separate columns).</div>
            </div>

            <div id="sd-val-box" hidden></div>
            <p id="sd-msg" class="admin-message" aria-live="polite"></p>
            <div class="admin-btn-group">
              ${canValidate ? '<button type="button" class="admin-btn admin-btn--secondary" id="sd-validate">Run SEO Validation</button>' : ''}
              ${canManage ? '<button type="submit" class="admin-btn admin-btn--primary" id="sd-save">Save SEO Metadata</button>' : ''}
            </div>
          </form>
        `;

        const form = host.querySelector('#seo-edit-form');
        const msgEl = host.querySelector('#sd-msg');
        const valBox = host.querySelector('#sd-val-box');
        const ogLbl = host.querySelector('#sd-og-lbl');
        const clearBtn = host.querySelector('#sd-clear-og');

        host.querySelector('#sd-pick-og')?.addEventListener('click', () => {
          openMediaPicker({
            capabilities,
            onSelect: (media) => {
              ogImageId = Number(media.id);
              ogLbl.textContent = `Media #${media.id}: ${media.original_name || media.stored_filename}`;
              if (clearBtn) clearBtn.hidden = false;
            },
          });
        });
        clearBtn?.addEventListener('click', () => {
          ogImageId = null;
          ogLbl.textContent = 'None selected';
          clearBtn.hidden = true;
        });

        const collectPayload = () => {
          const fd = new FormData(form);
          const rawSchema = String(fd.get('structured_data') || '').trim();
          let structured = null;
          if (rawSchema !== '') {
            try {
              structured = JSON.parse(rawSchema);
            } catch {
              throw new Error('Structured data must be valid JSON syntax.');
            }
          }
          return {
            page_id: pageId,
            seo_title: String(fd.get('seo_title') || '').trim() || null,
            seo_description: String(fd.get('seo_description') || '').trim() || null,
            canonical_url: String(fd.get('canonical_url') || '').trim() || null,
            og_image_id: ogImageId,
            structured_data: structured,
          };
        };

        host.querySelector('#sd-validate')?.addEventListener('click', async () => {
          msgEl.textContent = '';
          valBox.hidden = true;
          let payload;
          try {
            payload = collectPayload();
          } catch (err) {
            msgEl.textContent = err.message;
            return;
          }
          try {
            const vRes = await apiRequest('/admin/cms/seo-validate.php', {
              method: 'POST',
              body: {
                id: pageId,
                seo_title: payload.seo_title,
                seo_description: payload.seo_description,
                canonical_url: payload.canonical_url,
                structured_data: payload.structured_data,
              },
            });
            valBox.hidden = false;
            if (vRes.valid) {
              valBox.className = 'admin-alert admin-alert--success';
              valBox.textContent = 'All SEO checks passed (unique title, description length, canonical format, and schema checks).';
            } else {
              const errs = Array.isArray(vRes.errors) ? vRes.errors : ['Validation issues detected.'];
              valBox.className = 'admin-alert admin-alert--warning';
              valBox.innerHTML = `<strong>Validation Findings:</strong><ul>${errs.map((e) => `<li>${esc(e)}</li>`).join('')}</ul>`;
            }
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Validation check failed.', 'error');
          }
        });

        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          if (!canManage) return;
          msgEl.textContent = '';

          let payload;
          try {
            payload = collectPayload();
          } catch (err) {
            msgEl.textContent = err.message;
            return;
          }

          const btn = host.querySelector('#sd-save');
          btn.disabled = true;
          try {
            await apiRequest('/admin/cms/seo-update.php', {
              method: 'PATCH',
              body: payload,
            });
            showToast('SEO metadata validated and saved.', 'success');
            await loadAll();
          } catch (error) {
            if (!requireAuthenticated(error)) {
              msgEl.textContent = error.message || 'Could not update SEO metadata.';
            }
            btn.disabled = false;
          }
        });
      } catch (error) {
        if (!requireAuthenticated(error)) {
          renderError(host, error.message || 'Could not load SEO detail.');
        }
      }
    };

    await loadAll();
  },
});
