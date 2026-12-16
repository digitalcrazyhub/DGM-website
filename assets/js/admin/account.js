import { signOut } from './api.js';
import { esc, formatDate, initAdminShell, showToast } from './shell.js';

const mode = document.body.dataset.accountPage === 'settings' ? 'settings' : 'profile';

initAdminShell({
  activeNav: mode === 'settings' ? 'account-settings' : 'profile',
  title: mode === 'settings' ? 'Account Security' : 'My Administrator Profile',
  eyebrow: 'Administration',
  breadcrumbs: [{ label: mode === 'settings' ? 'Account Security' : 'My Profile' }],
  onReady: async ({ admin, capabilities, body }) => {
    body.innerHTML = `
      <div class="admin-grid-2">
        <section class="admin-panel">
          <h2>Authenticated Account</h2>
          <dl class="admin-profile">
            <dt>Full Name</dt><dd>${esc(admin.full_name || 'Not available')}</dd>
            <dt>Email Address</dt><dd>${esc(admin.email || 'Not available')}</dd>
            <dt>Assigned Role</dt><dd><span class="admin-badge admin-badge--info">${esc(admin.role || 'staff')}</span></dd>
            <dt>Status</dt><dd>${admin.is_active ? '<span class="admin-badge admin-badge--published">Active</span>' : '<span class="admin-badge admin-badge--archived">Inactive</span>'}</dd>
            <dt>Last Sign In</dt><dd>${esc(formatDate(admin.last_login_at))}</dd>
          </dl>
          ${mode === 'settings' ? `
            <div class="admin-alert admin-alert--warning">
              Self-service password resets and role promotions are intentionally disabled over HTTP. Administrator provisioning and password rotation are handled server-side via CLI (<code>php backend/database/seeds/seed_admin.php</code>).
            </div>
            <div class="admin-btn-group">
              <button type="button" class="admin-btn admin-btn--danger" data-account-logout>Sign Out This Session</button>
            </div>
          ` : ''}
        </section>
        <section class="admin-panel">
          <h2>Granted Server Capabilities (${esc(capabilities.length)})</h2>
          <div class="admin-btn-group">
            ${capabilities.map((cap) => `<span class="admin-badge">${esc(cap)}</span>`).join('')}
          </div>
        </section>
      </div>
    `;

    body.querySelector('[data-account-logout]')?.addEventListener('click', async (event) => {
      event.currentTarget.disabled = true;
      try {
        await signOut();
      } catch (error) {
        showToast(error.message || 'Sign out failed.', 'error');
        event.currentTarget.disabled = false;
      }
    });
  },
});
