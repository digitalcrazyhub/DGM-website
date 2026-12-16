import { apiRequest, buildQuery, requireAuthenticated, siteUrl } from './api.js';
import {
  confirmDialog,
  esc,
  formatBytes,
  formatDate,
  initAdminShell,
  renderEmpty,
  renderError,
  renderLoading,
  showToast,
} from './shell.js';

const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

initAdminShell({
  activeNav: 'media',
  title: 'Media Library',
  eyebrow: 'Sanitized Image Assets',
  breadcrumbs: [{ label: 'Media Library' }],
  requiredCapabilities: ['cms.media.view'],
  onReady: async ({ body, hasCapability }) => {
    const canUpload = hasCapability('cms.media.upload');
    const canUpdate = hasCapability('cms.media.update');
    const canDelete = hasCapability('cms.media.delete');

    const params = new URLSearchParams(window.location.search);
    const state = {
      items: [],
      q: '',
      folder: '',
      mime: '',
      selectedId: Number(params.get('id') || 0) || null,
    };

    body.innerHTML = `
      <div class="admin-alert">
        Uploaded JPEG, PNG, and WebP images are stored outside the webroot and served via <code>/api/v1/media/serve.php</code> after EXIF stripping and GD re-encoding. Note: Filename renaming and moving items across custom folders are not supported by the current media API (<code>media-update.php</code> edits alt text; replacement updates the binary asset).
      </div>

      ${canUpload ? `
        <section class="admin-panel">
          <h2>Upload Sanitized Image</h2>
          <form id="med-upload-form" class="admin-form">
            <div class="admin-form-grid">
              <div class="admin-field">
                <label for="med-file">Image File (JPEG, PNG, or WebP — max 5 MB) *</label>
                <input id="med-file" name="file" type="file" accept="image/jpeg,image/png,image/webp" required>
              </div>
              <div class="admin-field">
                <label for="med-alt">Alt Text (max 255 characters)</label>
                <input id="med-alt" name="alt_text" type="text" maxlength="255" placeholder="Describe the service photo for accessibility and SEO">
              </div>
            </div>
            <div id="med-upload-preview" hidden>
              <img id="med-preview-img" class="admin-preview-img" src="" alt="Selected upload preview">
            </div>
            <p id="med-upload-msg" class="admin-message" aria-live="polite"></p>
            <div class="admin-btn-group">
              <button type="submit" class="admin-btn admin-btn--primary" id="med-upload-btn">Upload & Strip EXIF Metadata</button>
            </div>
          </form>
        </section>
      ` : ''}

      <div class="admin-split">
        <section class="admin-panel">
          <div class="admin-toolbar">
            <div class="admin-field">
              <label for="med-q">Search filename or alt text</label>
              <input id="med-q" class="admin-input" type="search" placeholder="Search assets...">
            </div>
            <div class="admin-field">
              <label for="med-folder">Folder</label>
              <select id="med-folder" class="admin-select">
                <option value="">All Folders</option>
              </select>
            </div>
            <div class="admin-field">
              <label for="med-mime">File Type</label>
              <select id="med-mime" class="admin-select">
                <option value="">All Formats</option>
                <option value="image/jpeg">JPEG</option>
                <option value="image/png">PNG</option>
                <option value="image/webp">WebP</option>
              </select>
            </div>
            <button type="button" class="admin-btn admin-btn--secondary" id="med-refresh">Refresh</button>
          </div>
          <div id="med-grid-host"></div>
        </section>

        <aside id="med-detail-host" class="admin-panel" aria-live="polite"></aside>
      </div>
    `;

    const gridHost = body.querySelector('#med-grid-host');
    const detailHost = body.querySelector('#med-detail-host');
    const folderSel = body.querySelector('#med-folder');

    const syncFolderOptions = () => {
      const folders = [...new Set(state.items.map((item) => item.folder || 'uploads').filter(Boolean))].sort();
      const prev = state.folder;
      folderSel.innerHTML = `<option value="">All Folders</option>${folders.map((f) => `<option value="${esc(f)}" ${f === prev ? 'selected' : ''}>${esc(f)}</option>`).join('')}`;
    };

    const drawGrid = () => {
      const q = state.q.trim().toLowerCase();
      const filtered = state.items.filter((item) => {
        if (state.folder && (item.folder || 'uploads') !== state.folder) return false;
        if (state.mime && item.mime_type !== state.mime) return false;
        if (q) {
          const hay = `${item.original_name || ''} ${item.stored_filename || ''} ${item.alt_text || ''} ${item.id}`.toLowerCase();
          if (!hay.includes(q)) return false;
        }
        return true;
      });

      if (filtered.length === 0) {
        renderEmpty(gridHost, state.items.length === 0 ? 'No media uploaded yet.' : 'No media items match the current filters.');
        return;
      }

      gridHost.innerHTML = `
        <div class="admin-media-grid">
          ${filtered.map((item) => `
            <article class="admin-media-card">
              <div class="admin-media-card__thumb">
                <img src="${esc(siteUrl(item.public_url))}" alt="${esc(item.alt_text || item.original_name || 'Media image')}" loading="lazy">
              </div>
              <div class="admin-media-card__body">
                <strong>${esc(item.original_name || item.stored_filename)}</strong>
                <div class="admin-muted">ID #${esc(item.id)} • ${esc(item.folder || 'uploads')}</div>
                <div class="admin-muted">${esc(item.width || '?')}×${esc(item.height || '?')} • ${esc(formatBytes(item.file_size))}</div>
                <div class="admin-muted">${esc(item.alt_text || 'No alt text')}</div>
                <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-inspect-media="${esc(item.id)}">Inspect / Manage</button>
              </div>
            </article>
          `).join('')}
        </div>
      `;

      for (const btn of gridHost.querySelectorAll('[data-inspect-media]')) {
        btn.addEventListener('click', () => {
          loadDetail(Number(btn.getAttribute('data-inspect-media')));
        });
      }
    };

    const loadDetail = async (id) => {
      state.selectedId = id;
      if (!id) {
        renderEmpty(detailHost, 'Select a media card on the left to inspect metadata, edit alt text, replace the image, or delete unreferenced files.');
        return;
      }

      renderLoading(detailHost, `Checking details and references for Media #${id}...`);
      try {
        const res = await apiRequest(`/admin/cms/media-detail.php${buildQuery({ id })}`);
        const item = res.media;
        const referenced = Boolean(item.is_referenced);

        detailHost.innerHTML = `
          <div class="admin-stack-lg">
            <div class="admin-panel__head">
              <div>
                <h3>Media #${esc(item.id)}</h3>
                <div class="admin-muted">${esc(item.original_name || item.stored_filename)}</div>
              </div>
              <span class="admin-badge ${referenced ? 'admin-badge--warning' : 'admin-badge--success'}">
                ${referenced ? 'Referenced in CMS Content' : 'Unreferenced'}
              </span>
            </div>

            <img class="admin-preview-img" src="${esc(siteUrl(item.public_url))}" alt="${esc(item.alt_text || item.original_name || 'Media detail preview')}">

            <dl class="admin-profile">
              <dt>MIME Type</dt><dd>${esc(item.mime_type)}</dd>
              <dt>Dimensions</dt><dd>${esc(item.width || '?')} × ${esc(item.height || '?')} px</dd>
              <dt>File Size</dt><dd>${esc(formatBytes(item.file_size))}</dd>
              <dt>Folder</dt><dd>${esc(item.folder || 'uploads')}</dd>
              <dt>Uploaded At</dt><dd>${esc(formatDate(item.created_at))}</dd>
              <dt>Public URL</dt><dd><code>${esc(item.public_url)}</code></dd>
            </dl>

            <div class="admin-btn-group">
              <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="med-copy-url">Copy Public URL</button>
              <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" id="med-copy-id">Copy Media ID</button>
            </div>

            ${canUpdate ? `
              <form id="med-alt-form" class="admin-item-card">
                <h4>Edit Alt Text</h4>
                <div class="admin-field">
                  <label for="med-detail-alt">Alt Text (max 255 characters)</label>
                  <input id="med-detail-alt" name="alt_text" type="text" maxlength="255" value="${esc(item.alt_text || '')}">
                </div>
                <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Save Alt Text</button>
              </form>

              <form id="med-replace-form" class="admin-item-card">
                <h4>Replace Image File</h4>
                <p class="admin-help">Preserves Media ID #${esc(item.id)} across existing pages while updating the sanitized image binary.</p>
                <div class="admin-field">
                  <label for="med-replace-file">Replacement Image (JPEG/PNG/WebP)</label>
                  <input id="med-replace-file" name="file" type="file" accept="image/jpeg,image/png,image/webp" required>
                </div>
                <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm">Replace File</button>
              </form>
            ` : ''}

            ${canDelete ? `
              <div class="admin-item-card">
                <button type="button" class="admin-btn admin-btn--danger" id="med-delete-btn" ${referenced ? 'disabled' : ''}>Delete Media Asset</button>
                ${referenced ? '<p class="admin-help">Deletion is blocked while sections, pages, banners, or settings still reference this Media ID.</p>' : ''}
              </div>
            ` : ''}
          </div>
        `;

        detailHost.querySelector('#med-copy-url')?.addEventListener('click', async () => {
          try {
            await navigator.clipboard.writeText(item.public_url || '');
            showToast('Copied public serve URL.', 'success');
          } catch {
            showToast(`Public URL: ${item.public_url}`, 'info');
          }
        });
        detailHost.querySelector('#med-copy-id')?.addEventListener('click', async () => {
          try {
            await navigator.clipboard.writeText(String(item.id));
            showToast(`Copied Media ID #${item.id}.`, 'success');
          } catch {
            showToast(`Media ID: ${item.id}`, 'info');
          }
        });

        detailHost.querySelector('#med-alt-form')?.addEventListener('submit', async (event) => {
          event.preventDefault();
          const altVal = detailHost.querySelector('#med-detail-alt').value.trim();
          try {
            await apiRequest('/admin/cms/media-update.php', {
              method: 'PATCH',
              body: { id: item.id, alt_text: altVal },
            });
            showToast('Alt text updated.', 'success');
            await loadMedia();
            await loadDetail(item.id);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Alt text update failed.', 'error');
          }
        });

        detailHost.querySelector('#med-replace-form')?.addEventListener('submit', async (event) => {
          event.preventDefault();
          const fileInput = detailHost.querySelector('#med-replace-file');
          const file = fileInput?.files?.[0];
          if (!file) return;
          if (!ALLOWED_TYPES.includes(file.type) || file.size > MAX_UPLOAD_BYTES) {
            showToast('Replacement must be JPEG/PNG/WebP under 5 MB.', 'error');
            return;
          }
          const fd = new FormData();
          fd.append('id', String(item.id));
          fd.append('file', file);
          try {
            await apiRequest('/admin/cms/media-replace.php', { method: 'POST', body: fd });
            showToast('Media binary replaced safely.', 'success');
            await loadMedia();
            await loadDetail(item.id);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Replacement failed.', 'error');
          }
        });

        detailHost.querySelector('#med-delete-btn')?.addEventListener('click', async () => {
          const ok = await confirmDialog({
            title: `Delete Media #${item.id}`,
            message: `Permanently delete "${item.original_name || item.stored_filename}"?`,
            confirmLabel: 'Delete Media',
            dangerous: true,
          });
          if (!ok) return;
          try {
            await apiRequest('/admin/cms/media-delete.php', {
              method: 'DELETE',
              body: { id: item.id },
            });
            showToast('Media asset deleted.', 'success');
            state.selectedId = null;
            await loadMedia();
            await loadDetail(null);
          } catch (error) {
            if (!requireAuthenticated(error)) showToast(error.message || 'Delete failed.', 'error');
          }
        });
      } catch (error) {
        if (!requireAuthenticated(error)) {
          renderError(detailHost, error.message || 'Failed to inspect media asset.');
        }
      }
    };

    const loadMedia = async () => {
      renderLoading(gridHost, 'Loading media assets...');
      try {
        const res = await apiRequest('/admin/cms/media.php');
        state.items = Array.isArray(res.media) ? res.media : [];
        syncFolderOptions();
        drawGrid();
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(gridHost, error.message || 'Could not load media library.');
      }
    };

    const uploadForm = body.querySelector('#med-upload-form');
    if (uploadForm) {
      const fileInp = uploadForm.querySelector('#med-file');
      const prevWrap = uploadForm.querySelector('#med-upload-preview');
      const prevImg = uploadForm.querySelector('#med-preview-img');
      const msgEl = uploadForm.querySelector('#med-upload-msg');
      let objUrl = null;

      fileInp.addEventListener('change', () => {
        msgEl.textContent = '';
        if (objUrl) {
          URL.revokeObjectURL(objUrl);
          objUrl = null;
        }
        const file = fileInp.files?.[0];
        if (!file) {
          prevWrap.hidden = true;
          return;
        }
        if (!ALLOWED_TYPES.includes(file.type)) {
          msgEl.textContent = 'Unsupported format. Choose JPEG, PNG, or WebP.';
          prevWrap.hidden = true;
          return;
        }
        if (file.size > MAX_UPLOAD_BYTES) {
          msgEl.textContent = 'File exceeds maximum allowed upload size of 5 MB.';
          prevWrap.hidden = true;
          return;
        }
        objUrl = URL.createObjectURL(file);
        prevImg.src = objUrl;
        prevWrap.hidden = false;
      });

      uploadForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        msgEl.textContent = '';
        const file = fileInp.files?.[0];
        if (!file) {
          msgEl.textContent = 'Choose an image file to upload.';
          return;
        }
        if (!ALLOWED_TYPES.includes(file.type) || file.size > MAX_UPLOAD_BYTES) {
          msgEl.textContent = 'File must be JPEG, PNG, or WebP and 5 MB or smaller.';
          return;
        }
        const btn = uploadForm.querySelector('#med-upload-btn');
        btn.disabled = true;
        try {
          const res = await apiRequest('/admin/cms/media-upload.php', {
            method: 'POST',
            body: new FormData(uploadForm),
          });
          showToast('Image sanitized and uploaded.', 'success');
          uploadForm.reset();
          prevWrap.hidden = true;
          await loadMedia();
          if (res.media?.id) {
            await loadDetail(Number(res.media.id));
          }
        } catch (error) {
          if (!requireAuthenticated(error)) {
            msgEl.textContent = error.message || 'Upload failed.';
          }
        } finally {
          btn.disabled = false;
        }
      });
    }

    body.querySelector('#med-q').addEventListener('input', (e) => {
      state.q = e.target.value;
      drawGrid();
    });
    folderSel.addEventListener('change', (e) => {
      state.folder = e.target.value;
      drawGrid();
    });
    body.querySelector('#med-mime').addEventListener('change', (e) => {
      state.mime = e.target.value;
      drawGrid();
    });
    body.querySelector('#med-refresh').addEventListener('click', loadMedia);

    await loadMedia();
    await loadDetail(state.selectedId);
  },
});
