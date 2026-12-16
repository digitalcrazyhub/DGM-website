import { apiRequest, buildQuery, siteUrl } from './api.js';
import {
  esc,
  formatDate,
  initAdminShell,
  renderEmpty,
  renderError,
  renderLoading,
  renderPagination,
  showToast,
} from './shell.js';

initAdminShell({
  activeNav: 'notifications',
  title: 'Admin Notifications',
  eyebrow: 'Alerts & Assignments',
  breadcrumbs: [{ label: 'Notifications' }],
  requiredCapabilities: ['notifications.manage_own'],
  onReady: async ({ body, refreshNotificationsBadge }) => {
    const state = { unreadOnly: false, page: 1 };

    body.innerHTML = `
      <section class="admin-panel">
        <div class="admin-panel__head">
          <div class="admin-tabs">
            <button type="button" class="admin-tab is-active" data-notif-filter="all">All Notifications</button>
            <button type="button" class="admin-tab" data-notif-filter="unread">Unread Only (<span data-unread-summary>0</span>)</button>
          </div>
          <span class="admin-muted">Filtered strictly to your administrator account and broadcasts.</span>
        </div>
        <div id="notif-list"></div>
        <div id="notif-pagination" class="admin-pagination"></div>
      </section>
    `;

    const listEl = body.querySelector('#notif-list');
    const paginationEl = body.querySelector('#notif-pagination');
    const unreadEl = body.querySelector('[data-unread-summary]');

    const load = async () => {
      renderLoading(listEl, 'Loading notifications...');
      try {
        const data = await apiRequest(`/admin/notifications.php${buildQuery({
          unread_only: state.unreadOnly ? 1 : 0,
          page: state.page,
          per_page: 20,
        })}`);
        unreadEl.textContent = String(Number(data.unread_count || 0));
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          renderEmpty(listEl, state.unreadOnly ? 'No unread notifications.' : 'No notifications found.');
          renderPagination(paginationEl, null, () => {});
          return;
        }

        listEl.innerHTML = `
          <div class="admin-list-stack">
            ${items.map((n) => `
              <article class="admin-item-card">
                <div class="admin-item-card__head">
                  <div>
                    <strong>${esc(n.title)}</strong>
                    <span class="admin-badge admin-badge--info">${esc(n.type)}</span>
                  </div>
                  ${n.is_read ? '<span class="admin-badge">Read</span>' : '<span class="admin-badge admin-badge--new">Unread</span>'}
                </div>
                <p>${esc(n.message)}</p>
                <div class="admin-item-card__head">
                  <span class="admin-muted">Received: ${esc(formatDate(n.created_at))}${n.read_at ? ` • Read: ${esc(formatDate(n.read_at))}` : ''}</span>
                  <div class="admin-btn-group">
                    ${n.entity_type === 'enquiry' && n.entity_id ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/enquiries/index.html${buildQuery({ id: n.entity_id })}`))}">Inspect Enquiry #${esc(n.entity_id)}</a>` : ''}
                    ${!n.is_read ? `<button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-mark-read="${esc(n.id)}">Mark Read</button>` : ''}
                  </div>
                </div>
              </article>
            `).join('')}
          </div>
        `;

        for (const btn of listEl.querySelectorAll('[data-mark-read]')) {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-mark-read'));
            btn.disabled = true;
            try {
              await apiRequest('/admin/notification-read.php', { method: 'PATCH', body: { id } });
              showToast('Notification marked as read.', 'success');
              await Promise.all([load(), refreshNotificationsBadge()]);
            } catch (error) {
              showToast(error.message || 'Could not mark notification read.', 'error');
              btn.disabled = false;
            }
          });
        }

        renderPagination(paginationEl, data.pagination, (nextPage) => {
          state.page = nextPage;
          load();
        });
      } catch (error) {
        renderError(listEl, error.message || 'Failed to load notifications.');
      }
    };

    for (const tab of body.querySelectorAll('[data-notif-filter]')) {
      tab.addEventListener('click', () => {
        for (const t of body.querySelectorAll('[data-notif-filter]')) {
          t.classList.remove('is-active');
        }
        tab.classList.add('is-active');
        state.unreadOnly = tab.getAttribute('data-notif-filter') === 'unread';
        state.page = 1;
        load();
      });
    }

    await load();
  },
});
