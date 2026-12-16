import { apiRequest } from './api.js';
import { esc, initAdminShell } from './shell.js';

const RBAC_MATRIX = [
  { role: 'staff', summary: 'Enquiry handling and personal notifications only', cms: 'Denied', activity: 'Denied', assign: 'Denied' },
  { role: 'manager', summary: 'Full enquiry management, audit logs, and full CMS control', cms: 'Full Access', activity: 'View Access', assign: 'Allowed' },
  { role: 'super_admin', summary: 'All Manager capabilities plus CLI-level admin provisioning authority', cms: 'Full Access', activity: 'View Access', assign: 'Allowed' },
];

initAdminShell({
  activeNav: 'users',
  title: 'Administrator Roles & RBAC Policy',
  eyebrow: 'Security Governance',
  breadcrumbs: [{ label: 'Roles & Access' }],
  requiredCapabilities: ['enquiries.view'],
  onReady: async ({ admin, capabilities, body, hasCapability }) => {
    let assigneesHtml = '<p class="admin-muted">Assignee directory requires Manager or Super Admin access (<code>enquiries.assign</code>).</p>';
    if (hasCapability('enquiries.assign')) {
      try {
        const res = await apiRequest('/admin/assignees.php');
        const list = Array.isArray(res.assignees) ? res.assignees : [];
        assigneesHtml = list.length === 0
          ? '<p class="admin-muted">No active administrators returned.</p>'
          : `
            <div class="admin-table-wrap">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Full Name</th><th>Role</th></tr></thead>
                <tbody>
                  ${list.map((a) => `<tr><td>#${esc(a.id)}</td><td>${esc(a.full_name)}</td><td><span class="admin-badge admin-badge--info">${esc(a.role)}</span></td></tr>`).join('')}
                </tbody>
              </table>
            </div>
          `;
      } catch (error) {
        assigneesHtml = `<div class="admin-alert admin-alert--danger">${esc(error.message)}</div>`;
      }
    }

    body.innerHTML = `
      <div class="admin-alert admin-alert--warning">
        Web user management APIs (create/edit/delete/password reset over HTTP) are intentionally excluded by the DGM security architecture. Administrator accounts are managed strictly via server CLI using <code>php backend/database/seeds/seed_admin.php</code>.
      </div>
      <div class="admin-grid-2">
        <section class="admin-panel">
          <h2>Active Administrators</h2>
          ${assigneesHtml}
        </section>
        <section class="admin-panel">
          <h2>Your Session Permissions (${esc(capabilities.length)})</h2>
          <p class="admin-muted">Signed in as <strong>${esc(admin.full_name || admin.email)}</strong> (${esc(admin.role)}).</p>
          <div class="admin-btn-group">
            ${capabilities.map((cap) => `<span class="admin-badge">${esc(cap)}</span>`).join('')}
          </div>
        </section>
      </div>
      <section class="admin-panel">
        <h2>Server Role Capability Policy</h2>
        <div class="admin-table-wrap">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Role</th>
                <th>Scope</th>
                <th>Enquiry Assign</th>
                <th>Activity Logs</th>
                <th>Website CMS</th>
              </tr>
            </thead>
            <tbody>
              ${RBAC_MATRIX.map((r) => `
                <tr>
                  <td><span class="admin-badge admin-badge--info">${esc(r.role)}</span></td>
                  <td>${esc(r.summary)}</td>
                  <td>${esc(r.assign)}</td>
                  <td>${esc(r.activity)}</td>
                  <td>${esc(r.cms)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </section>
    `;
  },
});
