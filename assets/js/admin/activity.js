import { apiRequest, buildQuery } from './api.js';
import {
  esc,
  formatDate,
  initAdminShell,
  renderEmpty,
  renderError,
  renderLoading,
  renderPagination,
} from './shell.js';

initAdminShell({
  activeNav: 'activity',
  title: 'Administrator Activity Audit',
  eyebrow: 'Security & Change Log',
  breadcrumbs: [{ label: 'Activity Logs' }],
  requiredCapabilities: ['activity.view'],
  onReady: async ({ body, hasCapability }) => {
    const state = {
      page: 1,
      per_page: 25,
      actor_id: '',
      action_type: '',
      date_from: '',
      date_to: '',
    };

    let assignees = [];
    if (hasCapability('enquiries.assign')) {
      try {
        const res = await apiRequest('/admin/assignees.php');
        assignees = Array.isArray(res.assignees) ? res.assignees : [];
      } catch {
        assignees = [];
      }
    }

    body.innerHTML = `
      <section class="admin-panel">
        <form id="act-filters" class="admin-toolbar">
          <div class="admin-field">
            <label for="act-actor">Administrator</label>
            <select id="act-actor" class="admin-select">
              <option value="">All Administrators</option>
              ${assignees.map((a) => `<option value="${esc(a.id)}">${esc(a.full_name)} (#${esc(a.id)})</option>`).join('')}
            </select>
          </div>
          <div class="admin-field">
            <label for="act-type">Action Type (exact)</label>
            <input id="act-type" class="admin-input" type="text" placeholder="e.g. cms_page_updated">
          </div>
          <div class="admin-field">
            <label for="act-from">From Date</label>
            <input id="act-from" class="admin-input" type="date">
          </div>
          <div class="admin-field">
            <label for="act-to">To Date</label>
            <input id="act-to" class="admin-input" type="date">
          </div>
          <div class="admin-btn-group">
            <button type="submit" class="admin-btn admin-btn--primary">Filter</button>
            <button type="button" id="act-reset" class="admin-btn admin-btn--secondary">Reset</button>
          </div>
        </form>
        <div id="act-table"></div>
        <div id="act-pagination" class="admin-pagination"></div>
      </section>
    `;

    const tableEl = body.querySelector('#act-table');
    const paginationEl = body.querySelector('#act-pagination');
    const formEl = body.querySelector('#act-filters');

    const load = async () => {
      renderLoading(tableEl, 'Loading audit records...');
      try {
        const data = await apiRequest(`/admin/activity.php${buildQuery(state)}`);
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          renderEmpty(tableEl, 'No audit activity matches these filters.');
          renderPagination(paginationEl, null, () => {});
          return;
        }

        tableEl.innerHTML = `
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Timestamp</th>
                  <th>Administrator</th>
                  <th>Action</th>
                  <th>Entity</th>
                  <th>Details</th>
                </tr>
              </thead>
              <tbody>
                ${items.map((item) => `
                  <tr>
                    <td>#${esc(item.id)}</td>
                    <td>${esc(formatDate(item.created_at))}</td>
                    <td>${esc(item.admin_name || (item.admin_user_id ? `Admin #${item.admin_user_id}` : 'System'))}</td>
                    <td><span class="admin-badge admin-badge--info">${esc(item.action_type)}</span></td>
                    <td>${esc(item.entity_type || '—')}${item.entity_id ? ` #${esc(item.entity_id)}` : ''}</td>
                    <td>${item.details ? `<pre class="admin-code-box">${esc(JSON.stringify(item.details, null, 2))}</pre>` : '<span class="admin-muted">—</span>'}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        `;

        renderPagination(paginationEl, data.pagination, (nextPage) => {
          state.page = nextPage;
          load();
        });
      } catch (error) {
        renderError(tableEl, error.message || 'Could not load activity log.');
      }
    };

    formEl.addEventListener('submit', (event) => {
      event.preventDefault();
      state.page = 1;
      state.actor_id = body.querySelector('#act-actor').value;
      state.action_type = body.querySelector('#act-type').value;
      state.date_from = body.querySelector('#act-from').value;
      state.date_to = body.querySelector('#act-to').value;
      load();
    });

    body.querySelector('#act-reset').addEventListener('click', () => {
      formEl.reset();
      state.page = 1;
      state.actor_id = '';
      state.action_type = '';
      state.date_from = '';
      state.date_to = '';
      load();
    });

    await load();
  },
});
