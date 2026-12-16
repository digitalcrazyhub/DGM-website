import { apiRequest, buildQuery, requireAuthenticated, signOut, siteUrl } from './api.js';

export function esc(value) {
  return String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

export function formatDate(value) {
  if (!value) return '—';
  const raw = String(value);
  const parsed = new Date(raw.includes('T') ? raw : raw.replace(' ', 'T') + 'Z');
  if (Number.isNaN(parsed.getTime())) return raw;
  return parsed.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function formatBytes(bytes) {
  const n = Number(bytes || 0);
  if (!Number.isFinite(n) || n <= 0) return '0 B';
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

export function statusBadgeHtml(status) {
  const safe = String(status || 'unknown').toLowerCase();
  const label = safe.replaceAll('_', ' ');
  return `<span class="admin-badge admin-badge--${esc(safe)}">${esc(label)}</span>`;
}

export const CORE_PUBLIC_SLUGS = [
  'index',
  'about',
  'services',
  'residential',
  'commercial',
  'maintenance-contracts',
  'gallery',
  'contact',
  'electrical-services',
  'plumbing-services',
  'ac-services',
  'deep-cleaning',
  'pest-control-services',
  'painting-services',
  'carpentry-services',
  'structural-repairs',
  'waterproofing-services',
  'privacy-policy',
  'terms',
  '404',
];

const NAV_GROUPS = [
  {
    label: 'Operations',
    items: [
      { id: 'dashboard', label: 'Dashboard', href: '/admin/dashboard.html', icon: 'icon-home', cap: 'enquiries.view' },
      { id: 'enquiries', label: 'Enquiries', href: '/admin/enquiries/index.html', icon: 'icon-mail', cap: 'enquiries.view' },
      { id: 'notifications', label: 'Notifications', href: '/admin/notifications/index.html', icon: 'icon-alert-circle', cap: 'notifications.manage_own' },
      { id: 'activity', label: 'Activity Logs', href: '/admin/activity/index.html', icon: 'icon-clipboard-list', cap: 'activity.view' },
    ],
  },
  {
    label: 'Website CMS',
    items: [
      { id: 'pages', label: 'Pages', href: '/admin/pages/index.html', icon: 'icon-layers', cap: 'cms.pages.manage' },
      { id: 'sections', label: 'Sections & Hero', href: '/admin/sections/index.html', icon: 'icon-sparkles', cap: 'cms.content.manage' },
      { id: 'media', label: 'Media Library', href: '/admin/media/index.html', icon: 'icon-file-check', cap: 'cms.media.view' },
      { id: 'navigation', label: 'Navigation', href: '/admin/navigation/index.html', icon: 'icon-map-pin', cap: 'cms.navigation.view' },
      { id: 'footer', label: 'Footer Builder', href: '/admin/footer/index.html', icon: 'icon-building-2', cap: 'cms.footer.view' },
      { id: 'design', label: 'Design Tokens', href: '/admin/design/index.html', icon: 'icon-paintbrush', cap: 'cms.design.manage' },
      { id: 'seo', label: 'SEO Manager', href: '/admin/seo/index.html', icon: 'icon-zap', cap: 'cms.seo.view' },
      { id: 'services', label: 'Services Catalog', href: '/admin/services/index.html', icon: 'icon-hammer', cap: 'cms.pages.manage' },
      { id: 'settings', label: 'Site Settings', href: '/admin/settings/index.html', icon: 'icon-hard-hat', cap: 'cms.settings.manage' },
    ],
  },
  {
    label: 'Administration',
    items: [
      { id: 'users', label: 'Roles & Access', href: '/admin/users/index.html', icon: 'icon-shield-check', cap: 'enquiries.view' },
      { id: 'profile', label: 'My Profile', href: '/account/profile.html', icon: 'icon-users', cap: null },
      { id: 'account-settings', label: 'Account Security', href: '/account/settings.html', icon: 'icon-check-circle-2', cap: null },
    ],
  },
];

let toastHost = null;
function ensureToastHost() {
  if (!toastHost) {
    toastHost = document.createElement('div');
    toastHost.className = 'admin-toast-stack';
    toastHost.setAttribute('aria-live', 'polite');
    document.body.appendChild(toastHost);
  }
  return toastHost;
}

export function showToast(message, type = 'info') {
  const host = ensureToastHost();
  const el = document.createElement('div');
  el.className = `admin-toast admin-toast--${type}`;
  el.setAttribute('role', 'status');

  const text = document.createElement('span');
  text.textContent = String(message);

  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'admin-toast__close';
  btn.textContent = '×';
  btn.setAttribute('aria-label', 'Dismiss notice');
  btn.addEventListener('click', () => el.remove());

  el.append(text, btn);
  host.appendChild(el);
  window.setTimeout(() => el.remove(), 4500);
}

export function confirmDialog({
  title = 'Confirm action',
  message = 'Are you sure you want to proceed?',
  confirmLabel = 'Confirm',
  cancelLabel = 'Cancel',
  dangerous = false,
} = {}) {
  return new Promise((resolve) => {
    const previousFocus = document.activeElement;
    const modal = document.createElement('div');
    modal.className = 'admin-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.innerHTML = `
      <div class="admin-modal__dialog">
        <div class="admin-panel__head">
          <h2>${esc(title)}</h2>
        </div>
        <p class="admin-muted">${esc(message)}</p>
        <div class="admin-modal__foot">
          <button type="button" class="admin-btn admin-btn--secondary" data-modal-cancel>${esc(cancelLabel)}</button>
          <button type="button" class="admin-btn ${dangerous ? 'admin-btn--danger' : 'admin-btn--primary'}" data-modal-confirm>${esc(confirmLabel)}</button>
        </div>
      </div>
    `;

    const cleanup = (result) => {
      document.removeEventListener('keydown', onKeyDown);
      modal.remove();
      if (previousFocus instanceof HTMLElement) {
        previousFocus.focus();
      }
      resolve(result);
    };

    const onKeyDown = (event) => {
      if (event.key === 'Escape') cleanup(false);
    };

    modal.addEventListener('click', (event) => {
      if (event.target === modal) cleanup(false);
    });
    modal.querySelector('[data-modal-cancel]').addEventListener('click', () => cleanup(false));
    modal.querySelector('[data-modal-confirm]').addEventListener('click', () => cleanup(true));
    document.addEventListener('keydown', onKeyDown);
    document.body.appendChild(modal);
    modal.querySelector('[data-modal-confirm]').focus();
  });
}

export function openMediaPicker({ onSelect, capabilities = [] } = {}) {
  const canUpload = capabilities.includes('cms.media.upload');
  const previousFocus = document.activeElement;
  const modal = document.createElement('div');
  modal.className = 'admin-modal';
  modal.setAttribute('role', 'dialog');
  modal.setAttribute('aria-modal', 'true');
  modal.innerHTML = `
    <div class="admin-modal__dialog admin-modal__dialog--wide">
      <div class="admin-panel__head">
        <div>
          <p class="admin-eyebrow">CMS Media Library</p>
          <h2>Select Image Media</h2>
        </div>
        <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-picker-close>Close</button>
      </div>
      <div class="admin-toolbar">
        <div class="admin-field">
          <label for="picker-search">Search filename or alt text</label>
          <input id="picker-search" class="admin-input" type="search" placeholder="Search media...">
        </div>
      </div>
      ${canUpload ? `
        <form class="admin-item-card" data-picker-upload>
          <div class="admin-form-grid">
            <div class="admin-field">
              <label for="picker-file">Quick upload (JPEG/PNG/WebP, max 5MB, EXIF auto-stripped)</label>
              <input id="picker-file" name="file" type="file" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <div class="admin-field">
              <label for="picker-alt">Alt text</label>
              <input id="picker-alt" name="alt_text" type="text" maxlength="255" placeholder="Describe the maintenance photo">
            </div>
          </div>
          <div class="admin-btn-group">
            <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Upload & Select</button>
          </div>
        </form>
      ` : ''}
      <div data-picker-body class="admin-state">Loading media library...</div>
    </div>
  `;

  const closeModal = () => {
    document.removeEventListener('keydown', onKeyDown);
    modal.remove();
    if (previousFocus instanceof HTMLElement) {
      previousFocus.focus();
    }
  };
  const onKeyDown = (event) => {
    if (event.key === 'Escape') closeModal();
  };

  modal.addEventListener('click', (event) => {
    if (event.target === modal) closeModal();
  });
  modal.querySelector('[data-picker-close]').addEventListener('click', closeModal);
  document.addEventListener('keydown', onKeyDown);
  document.body.appendChild(modal);

  const bodyEl = modal.querySelector('[data-picker-body]');
  const searchEl = modal.querySelector('#picker-search');
  let allMedia = [];

  const renderGrid = () => {
    const q = searchEl.value.trim().toLowerCase();
    const filtered = allMedia.filter((item) => {
      if (!q) return true;
      return `${item.original_name || ''} ${item.stored_filename || ''} ${item.alt_text || ''}`
        .toLowerCase()
        .includes(q);
    });

    if (filtered.length === 0) {
      bodyEl.className = 'admin-state';
      bodyEl.textContent = allMedia.length === 0 ? 'No media uploaded yet.' : 'No media matches your search.';
      return;
    }

    bodyEl.className = 'admin-media-grid';
    bodyEl.innerHTML = filtered.map((item) => `
      <article class="admin-media-card">
        <div class="admin-media-card__thumb">
          <img src="${esc(siteUrl(item.public_url))}" alt="${esc(item.alt_text || item.original_name || 'CMS media')}" loading="lazy">
        </div>
        <div class="admin-media-card__body">
          <strong>${esc(item.original_name || item.stored_filename)}</strong>
          <span class="admin-muted">ID #${esc(item.id)} • ${esc(item.width || '?')}×${esc(item.height || '?')} • ${esc(formatBytes(item.file_size))}</span>
          <span class="admin-muted">${esc(item.alt_text || 'No alt text')}</span>
          <button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-select-media="${esc(item.id)}">Use Image</button>
        </div>
      </article>
    `).join('');

    for (const btn of bodyEl.querySelectorAll('[data-select-media]')) {
      btn.addEventListener('click', () => {
        const chosenId = Number(btn.getAttribute('data-select-media'));
        const item = allMedia.find((m) => Number(m.id) === chosenId);
        if (item && typeof onSelect === 'function') {
          onSelect(item);
        }
        closeModal();
      });
    }
  };

  const loadMedia = async () => {
    try {
      const data = await apiRequest('/admin/cms/media.php');
      allMedia = Array.isArray(data.media) ? data.media : [];
      renderGrid();
    } catch (error) {
      if (requireAuthenticated(error)) return;
      bodyEl.className = 'admin-alert admin-alert--danger';
      bodyEl.textContent = error.message || 'Could not load media library.';
    }
  };

  searchEl.addEventListener('input', renderGrid);

  const uploadForm = modal.querySelector('[data-picker-upload]');
  if (uploadForm) {
    uploadForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const submit = uploadForm.querySelector('[type="submit"]');
      submit.disabled = true;
      try {
        const formData = new FormData(uploadForm);
        const res = await apiRequest('/admin/cms/media-upload.php', {
          method: 'POST',
          body: formData,
        });
        if (res.media) {
          showToast('Image sanitized and uploaded.', 'success');
          if (typeof onSelect === 'function') {
            onSelect(res.media);
          }
          closeModal();
          return;
        }
        await loadMedia();
      } catch (error) {
        showToast(error.message || 'Image upload failed.', 'error');
      } finally {
        submit.disabled = false;
      }
    });
  }

  loadMedia();
}

export function openPreviewModal({ title = 'CMS Preview', html = '', note = '' } = {}) {
  const previousFocus = document.activeElement;
  const modal = document.createElement('div');
  modal.className = 'admin-modal';
  modal.setAttribute('role', 'dialog');
  modal.setAttribute('aria-modal', 'true');
  modal.innerHTML = `
    <div class="admin-modal__dialog admin-modal__dialog--wide">
      <div class="admin-panel__head">
        <div>
          <p class="admin-eyebrow">PHP Publishing Preview</p>
          <h2>${esc(title)}</h2>
        </div>
        <div class="admin-btn-group">
          <button type="button" class="admin-btn admin-btn--sm admin-btn--primary" data-preview-vp="desktop">Desktop</button>
          <button type="button" class="admin-btn admin-btn--sm admin-btn--secondary" data-preview-vp="tablet">Tablet</button>
          <button type="button" class="admin-btn admin-btn--sm admin-btn--secondary" data-preview-vp="mobile">Mobile</button>
          <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-preview-close>Close</button>
        </div>
      </div>
      ${note ? `<div class="admin-alert">${esc(note)}</div>` : ''}
      <iframe class="admin-preview-frame" title="${esc(title)}" sandbox="allow-same-origin"></iframe>
    </div>
  `;

  const iframe = modal.querySelector('iframe');
  iframe.srcdoc = html || '<!doctype html><html><body><p>Empty preview.</p></body></html>';

  const vpButtons = [...modal.querySelectorAll('[data-preview-vp]')];
  for (const btn of vpButtons) {
    btn.addEventListener('click', () => {
      const vp = btn.getAttribute('data-preview-vp');
      iframe.classList.toggle('admin-preview-frame--tablet', vp === 'tablet');
      iframe.classList.toggle('admin-preview-frame--mobile', vp === 'mobile');
      for (const other of vpButtons) {
        const active = other === btn;
        other.classList.toggle('admin-btn--primary', active);
        other.classList.toggle('admin-btn--secondary', !active);
      }
    });
  }

  const closeModal = () => {
    document.removeEventListener('keydown', onKeyDown);
    modal.remove();
    if (previousFocus instanceof HTMLElement) {
      previousFocus.focus();
    }
  };
  const onKeyDown = (event) => {
    if (event.key === 'Escape') closeModal();
  };

  modal.addEventListener('click', (event) => {
    if (event.target === modal) closeModal();
  });
  modal.querySelector('[data-preview-close]').addEventListener('click', closeModal);
  document.addEventListener('keydown', onKeyDown);
  document.body.appendChild(modal);
  modal.querySelector('[data-preview-close]').focus();
}

export function renderLoading(target, text = 'Loading records...') {
  target.innerHTML = `<div class="admin-state" role="status">${esc(text)}</div>`;
}

export function renderEmpty(target, text = 'No records match the current filters.') {
  target.innerHTML = `<div class="admin-state">${esc(text)}</div>`;
}

export function renderError(target, message) {
  target.innerHTML = `<div class="admin-alert admin-alert--danger" role="alert">${esc(message || 'An unexpected error occurred.')}</div>`;
}

export function renderPagination(container, pagination, onPageChange) {
  if (!pagination || Number(pagination.total_pages || 0) <= 1) {
    container.innerHTML = pagination
      ? `<span>Showing page ${esc(pagination.page || 1)} (${esc(pagination.total || 0)} total)</span>`
      : '';
    return;
  }

  const page = Number(pagination.page || 1);
  const totalPages = Number(pagination.total_pages || 1);
  const total = Number(pagination.total || 0);

  container.innerHTML = `
    <span>Page ${esc(page)} of ${esc(totalPages)} (${esc(total)} total records)</span>
    <div class="admin-btn-group">
      <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-page-prev ${page <= 1 ? 'disabled' : ''}>Previous</button>
      <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-page-next ${page >= totalPages ? 'disabled' : ''}>Next</button>
    </div>
  `;

  container.querySelector('[data-page-prev]')?.addEventListener('click', () => onPageChange(page - 1));
  container.querySelector('[data-page-next]')?.addEventListener('click', () => onPageChange(page + 1));
}

function buildSidebarNav(activeNav, capabilities) {
  return NAV_GROUPS.map((group) => {
    const visibleItems = group.items.filter((item) => !item.cap || capabilities.includes(item.cap));
    if (visibleItems.length === 0) return '';
    return `
      <div class="admin-sidebar__group">
        <p class="admin-sidebar__group-label">${esc(group.label)}</p>
        <ul class="admin-sidebar__list">
          ${visibleItems.map((item) => `
            <li>
              <a class="admin-sidebar__link ${item.id === activeNav ? 'is-active' : ''}" href="${esc(siteUrl(item.href))}" ${item.id === activeNav ? 'aria-current="page"' : ''}>
                <svg class="admin-sidebar__icon" aria-hidden="true" focusable="false">
                  <use href="${esc(siteUrl(`/assets/icons/lucide-sprite.svg#${item.icon}`))}"></use>
                </svg>
                <span class="admin-sidebar__link-text">${esc(item.label)}</span>
                ${item.id === 'notifications' ? '<span class="admin-sidebar__badge" data-sidebar-notif-badge hidden>0</span>' : ''}
              </a>
            </li>
          `).join('')}
        </ul>
      </div>
    `;
  }).join('');
}

export async function initAdminShell({
  activeNav = 'dashboard',
  title = 'Admin Workspace',
  eyebrow = 'DGM Facility Services',
  breadcrumbs = [],
  requiredCapabilities = [],
  pageActionsHtml = '',
  onReady,
} = {}) {
  const root = document.querySelector('[data-admin-app]');
  if (!root) return null;

  root.className = 'admin-app';
  root.innerHTML = `
    <div class="admin-workspace" data-admin-loading>
      <main class="admin-content">
        <div class="admin-state" role="status">Verifying administrator session...</div>
      </main>
    </div>
  `;

  let sessionData;
  try {
    sessionData = await apiRequest('/admin/me.php');
  } catch (error) {
    if (requireAuthenticated(error)) return null;
    root.innerHTML = `
      <main class="admin-content">
        <div class="admin-alert admin-alert--danger" role="alert">
          ${esc(error.message || 'Unable to verify administrator session.')}
        </div>
        <p><a class="admin-btn admin-btn--secondary" href="${esc(siteUrl('/auth/login.html'))}">Return to Sign In</a></p>
      </main>
    `;
    return null;
  }

  const admin = sessionData.admin || {};
  const capabilities = Array.isArray(sessionData.capabilities) ? sessionData.capabilities : [];
  const hasAllRequired = requiredCapabilities.every((cap) => capabilities.includes(cap));

  const trailHtml = [
    `<a href="${esc(siteUrl('/admin/dashboard.html'))}">Admin</a>`,
    ...breadcrumbs.map((crumb) => (
      crumb.href
        ? `<span aria-hidden="true">/</span><a href="${esc(siteUrl(crumb.href))}">${esc(crumb.label)}</a>`
        : `<span aria-hidden="true">/</span><span>${esc(crumb.label)}</span>`
    )),
  ].join('');

  root.innerHTML = `
    <aside id="admin-sidebar" class="admin-sidebar" aria-label="Admin navigation">
      <div class="admin-sidebar__brand">
        <a class="admin-sidebar__brand-link" href="${esc(siteUrl('/admin/dashboard.html'))}">
          <img class="admin-sidebar__logo" src="${esc(siteUrl('/assets/images/brand/DGM%20Logo.png'))}" alt="DGM Logo" width="34" height="34">
          <span class="admin-sidebar__brand-text">
            <span>DGM Admin</span>
            <span class="admin-sidebar__brand-sub">Facility CMS</span>
          </span>
        </a>
        <button type="button" class="admin-sidebar__close" data-mobile-close aria-label="Close navigation menu">×</button>
      </div>
      <nav class="admin-sidebar__nav">
        ${buildSidebarNav(activeNav, capabilities)}
      </nav>
      <div class="admin-sidebar__footer">
        <a class="admin-sidebar__link" href="${esc(siteUrl('/index.html'))}" target="_blank" rel="noopener">
          <span class="admin-sidebar__link-text">Open Public Website</span>
        </a>
      </div>
    </aside>
    <div class="admin-backdrop" data-admin-backdrop></div>
    <div class="admin-workspace">
      <header class="admin-topbar">
        <div class="admin-topbar__left">
          <button type="button" class="admin-icon-btn admin-mobile-toggle" data-mobile-open aria-expanded="false" aria-controls="admin-sidebar" aria-label="Open navigation menu">Menu</button>
          <button type="button" class="admin-icon-btn admin-desktop-collapse" data-desktop-collapse aria-label="Toggle sidebar">⇄</button>
          <nav class="admin-breadcrumb" aria-label="Breadcrumb">${trailHtml}</nav>
        </div>
        <div class="admin-topbar__right">
          ${capabilities.includes('notifications.manage_own') ? `
            <div class="admin-notif-wrap">
              <button type="button" class="admin-icon-btn" data-notif-toggle aria-expanded="false" aria-label="Notifications">
                <span>Alerts</span>
                <span class="admin-notif-count" data-topbar-notif-count hidden>0</span>
              </button>
              <div class="admin-notif-popover" data-notif-popover hidden>
                <div class="admin-panel__head">
                  <strong>Unread Notifications</strong>
                  <a href="/admin/notifications/index.html">View all</a>
                </div>
                <div data-notif-popover-list class="admin-muted">Loading...</div>
              </div>
            </div>
          ` : ''}
          <span class="admin-user-pill">
            <span>${esc(admin.full_name || admin.email || 'Admin')}</span>
            <span class="admin-badge admin-badge--info">${esc(admin.role || 'staff')}</span>
          </span>
          <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-logout>Sign out</button>
        </div>
      </header>
      <main id="admin-workspace-main" class="admin-content">
        <div class="admin-page-head">
          <div>
            <p class="admin-eyebrow">${esc(eyebrow)}</p>
            <h1>${esc(title)}</h1>
          </div>
          ${pageActionsHtml ? `<div class="admin-page-head__actions">${pageActionsHtml}</div>` : ''}
        </div>
        <div id="admin-page-body"></div>
      </main>
    </div>
  `;

  const closeMobile = () => {
    root.classList.remove('is-mobile-open');
    root.querySelector('[data-admin-backdrop]')?.classList.remove('is-open');
    root.querySelector('[data-mobile-open]')?.setAttribute('aria-expanded', 'false');
  };

  root.querySelector('[data-mobile-open]')?.addEventListener('click', () => {
    root.classList.add('is-mobile-open');
    root.querySelector('[data-admin-backdrop]')?.classList.add('is-open');
    root.querySelector('[data-mobile-open]')?.setAttribute('aria-expanded', 'true');
  });
  root.querySelector('[data-mobile-close]')?.addEventListener('click', closeMobile);
  root.querySelector('[data-admin-backdrop]')?.addEventListener('click', closeMobile);

  root.querySelector('[data-desktop-collapse]')?.addEventListener('click', () => {
    root.classList.toggle('is-sidebar-collapsed');
  });

  root.querySelector('[data-logout]')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
      await signOut();
    } catch (error) {
      showToast(error.message || 'Sign out failed.', 'error');
      button.disabled = false;
    }
  });

  const refreshNotificationsBadge = async () => {
    if (!capabilities.includes('notifications.manage_own')) return;
    const topBadge = root.querySelector('[data-topbar-notif-count]');
    const sideBadge = root.querySelector('[data-sidebar-notif-badge]');
    const popoverList = root.querySelector('[data-notif-popover-list]');
    try {
      const data = await apiRequest(`/admin/notifications.php${buildQuery({ unread_only: 1, per_page: 5 })}`);
      const unread = Number(data.unread_count || 0);
      for (const badge of [topBadge, sideBadge]) {
        if (!badge) continue;
        badge.textContent = String(unread);
        badge.hidden = unread <= 0;
      }
      if (popoverList) {
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          popoverList.textContent = 'No unread notifications.';
        } else {
          popoverList.innerHTML = `<div class="admin-list-stack">${items.map((item) => `
            <div class="admin-item-card">
              <strong>${esc(item.title)}</strong>
              <span class="admin-muted">${esc(item.message)}</span>
              <span class="admin-muted">${esc(formatDate(item.created_at))}</span>
            </div>
          `).join('')}</div>`;
        }
      }
    } catch {
      if (popoverList) popoverList.textContent = 'Notifications unavailable.';
    }
  };

  const notifToggle = root.querySelector('[data-notif-toggle]');
  const notifPopover = root.querySelector('[data-notif-popover]');
  if (notifToggle && notifPopover) {
    notifToggle.addEventListener('click', (event) => {
      event.stopPropagation();
      const willOpen = notifPopover.hasAttribute('hidden');
      notifPopover.toggleAttribute('hidden', !willOpen);
      notifToggle.setAttribute('aria-expanded', String(willOpen));
    });
    document.addEventListener('click', (event) => {
      if (!notifPopover.hasAttribute('hidden') && !notifPopover.contains(event.target) && event.target !== notifToggle) {
        notifPopover.setAttribute('hidden', '');
        notifToggle.setAttribute('aria-expanded', 'false');
      }
    });
  }

  refreshNotificationsBadge();

  const bodyContainer = root.querySelector('#admin-page-body');
  if (!hasAllRequired) {
    bodyContainer.innerHTML = `
      <div class="admin-alert admin-alert--danger" role="alert">
        Access restricted. Your account role (<strong>${esc(admin.role || 'staff')}</strong>) does not have the required server permissions (${esc(requiredCapabilities.join(', '))}) for this section.
      </div>
      <p><a class="admin-btn admin-btn--secondary" href="${esc(siteUrl('/admin/dashboard.html'))}">Back to Dashboard</a></p>
    `;
    return { admin, capabilities, body: bodyContainer, hasCapability: (c) => capabilities.includes(c), refreshNotificationsBadge };
  }

  const context = {
    admin,
    capabilities,
    body: bodyContainer,
    hasCapability: (cap) => capabilities.includes(cap),
    refreshNotificationsBadge,
  };

  if (typeof onReady === 'function') {
    await onReady(context);
  }

  return context;
}
