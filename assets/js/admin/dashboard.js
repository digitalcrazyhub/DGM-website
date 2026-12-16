import { apiRequest, buildQuery, siteUrl } from './api.js';
import {
  esc,
  formatDate,
  initAdminShell,
  renderEmpty,
  renderError,
  renderLoading,
  showToast,
  statusBadgeHtml,
} from './shell.js';

initAdminShell({
  activeNav: 'dashboard',
  title: 'Operations Dashboard',
  eyebrow: 'DGM Facility Services Overview',
  breadcrumbs: [{ label: 'Dashboard' }],
  requiredCapabilities: ['enquiries.view'],
  pageActionsHtml: `
    <a class="admin-btn admin-btn--secondary" href="${esc(siteUrl('/admin/enquiries/index.html'))}">Manage Enquiries</a>
    <a class="admin-btn admin-btn--primary" href="${esc(siteUrl('/admin/pages/index.html'))}">Manage Website Pages</a>
  `,
  onReady: async ({ admin, body, hasCapability, refreshNotificationsBadge }) => {
    body.innerHTML = `
      <div class="admin-alert">
        Signed in as <strong>${esc(admin.full_name || admin.email)}</strong> (${esc(admin.role)}). All statistics below are queried live from MySQL via <code>/api/v1/admin/dashboard.php</code>.
      </div>
      <dl id="dash-stats" class="admin-stats" aria-live="polite">
        <div class="admin-stat-card"><dt>Total Enquiries</dt><dd>—</dd></div>
        <div class="admin-stat-card"><dt>New</dt><dd>—</dd></div>
        <div class="admin-stat-card"><dt>In Progress</dt><dd>—</dd></div>
        <div class="admin-stat-card"><dt>Converted</dt><dd>—</dd></div>
        <div class="admin-stat-card"><dt>Closed</dt><dd>—</dd></div>
      </dl>
      <section class="admin-panel">
        <div class="admin-panel__head">
          <h2>Recent Enquiries</h2>
          <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/enquiries/index.html'))}">All Enquiries</a>
        </div>
        <div id="dash-recent-enquiries"></div>
      </section>
      <div class="admin-grid-2">
        <section class="admin-panel">
          <div class="admin-panel__head">
            <h2>Notifications</h2>
            <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/notifications/index.html'))}">Inbox</a>
          </div>
          <div id="dash-notifications"></div>
        </section>
        <section class="admin-panel">
          <div class="admin-panel__head">
            <h2>Recent Activity</h2>
            ${hasCapability('activity.view') ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/activity/index.html'))}">Full Audit Log</a>` : ''}
          </div>
          <div id="dash-activity"></div>
        </section>
      </div>
    `;

    const statsEl = body.querySelector('#dash-stats');
    const enquiriesEl = body.querySelector('#dash-recent-enquiries');
    const notifEl = body.querySelector('#dash-notifications');
    const activityEl = body.querySelector('#dash-activity');

    renderLoading(enquiriesEl, 'Loading recent enquiries...');
    renderLoading(notifEl, 'Loading notifications...');
    renderLoading(activityEl, 'Loading activity history...');

    const loadDashboardSummary = async () => {
      try {
        const data = await apiRequest('/admin/dashboard.php');
        const metrics = [
          ['Total Enquiries', data.total],
          ['New', data.new],
          ['In Progress', data.in_progress],
          ['Converted', data.converted],
          ['Closed', data.closed],
        ];
        statsEl.innerHTML = metrics.map(([label, val]) => `
          <div class="admin-stat-card">
            <dt>${esc(label)}</dt>
            <dd>${esc(Number.isFinite(Number(val)) ? Number(val) : 0)}</dd>
          </div>
        `).join('');

        const recent = Array.isArray(data.recent_enquiries) ? data.recent_enquiries : [];
        if (recent.length === 0) {
          renderEmpty(enquiriesEl, 'No enquiries have been recorded yet.');
          return;
        }

        enquiriesEl.innerHTML = `
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Customer</th>
                  <th>Type / Service</th>
                  <th>Status</th>
                  <th>Assigned</th>
                  <th>Received</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                ${recent.map((row) => `
                  <tr>
                    <td><strong>${esc(row.reference_code)}</strong></td>
                    <td>${esc(row.full_name)}<br><span class="admin-muted">${esc(row.email)}</span></td>
                    <td>${esc(String(row.enquiry_type || '').replaceAll('_', ' '))}<br><span class="admin-muted">${esc(row.service_name || 'General Enquiry')}</span></td>
                    <td>${statusBadgeHtml(row.status)}</td>
                    <td>${esc(row.assigned_admin_name || 'Unassigned')}</td>
                    <td>${esc(formatDate(row.created_at))}</td>
                    <td><a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/enquiries/index.html${buildQuery({ id: row.id })}`))}">Inspect</a></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        `;
      } catch (error) {
        renderError(enquiriesEl, error.message || 'Unable to load dashboard summary.');
      }
    };

    const loadNotifications = async () => {
      if (!hasCapability('notifications.manage_own')) {
        renderEmpty(notifEl, 'Your role does not use notification feeds.');
        return;
      }
      try {
        const data = await apiRequest(`/admin/notifications.php${buildQuery({ per_page: 5 })}`);
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          renderEmpty(notifEl, 'You have no notifications.');
          return;
        }
        notifEl.innerHTML = `
          <div class="admin-list-stack">
            ${items.map((n) => `
              <article class="admin-item-card">
                <div class="admin-item-card__head">
                  <strong>${esc(n.title)}</strong>
                  ${n.is_read ? '<span class="admin-badge">Read</span>' : '<span class="admin-badge admin-badge--new">Unread</span>'}
                </div>
                <p class="admin-muted">${esc(n.message)}</p>
                <div class="admin-item-card__head">
                  <span class="admin-muted">${esc(formatDate(n.created_at))}</span>
                  <div class="admin-btn-group">
                    ${n.entity_type === 'enquiry' && n.entity_id ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/enquiries/index.html${buildQuery({ id: n.entity_id })}`))}">Open Enquiry</a>` : ''}
                    ${!n.is_read ? `<button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-dash-mark-read="${esc(n.id)}">Mark Read</button>` : ''}
                  </div>
                </div>
              </article>
            `).join('')}
          </div>
        `;
        for (const btn of notifEl.querySelectorAll('[data-dash-mark-read]')) {
          btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-dash-mark-read'));
            btn.disabled = true;
            try {
              await apiRequest('/admin/notification-read.php', { method: 'PATCH', body: { id } });
              showToast('Notification marked as read.', 'success');
              await Promise.all([loadNotifications(), refreshNotificationsBadge()]);
            } catch (error) {
              showToast(error.message || 'Could not update notification.', 'error');
              btn.disabled = false;
            }
          });
        }
      } catch (error) {
        renderError(notifEl, error.message || 'Unable to load notifications.');
      }
    };

    const loadActivity = async () => {
      if (!hasCapability('activity.view')) {
        renderEmpty(activityEl, 'Activity audit history requires Manager or Super Admin access.');
        return;
      }
      try {
        const data = await apiRequest(`/admin/activity.php${buildQuery({ per_page: 8 })}`);
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          renderEmpty(activityEl, 'No admin activity logged yet.');
          return;
        }
        activityEl.innerHTML = `
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>Action</th>
                  <th>Actor</th>
                  <th>Target</th>
                  <th>When</th>
                </tr>
              </thead>
              <tbody>
                ${items.map((item) => `
                  <tr>
                    <td><span class="admin-badge admin-badge--info">${esc(item.action_type)}</span></td>
                    <td>${esc(item.admin_name || `Admin #${item.admin_user_id ?? '—'}`)}</td>
                    <td>${esc(item.entity_type || '—')}${item.entity_id ? ` #${esc(item.entity_id)}` : ''}</td>
                    <td>${esc(formatDate(item.created_at))}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        `;
      } catch (error) {
        renderError(activityEl, error.message || 'Unable to load recent activity.');
      }
    };

    await Promise.all([loadDashboardSummary(), loadNotifications(), loadActivity()]);
  },
});
