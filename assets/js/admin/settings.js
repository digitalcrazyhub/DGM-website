import { apiRequest, requireAuthenticated, siteUrl } from './api.js';
import {
  confirmDialog,
  esc,
  formatDate,
  initAdminShell,
  renderError,
  renderLoading,
  showToast,
} from './shell.js';

const SETTING_META = [
  { key: 'company_name', label: 'Business Name', type: 'text', max: 160, placeholder: 'DGM Facility Services' },
  { key: 'tagline', label: 'Tagline', type: 'text', max: 200, placeholder: 'One Call. DGM at Your Door' },
  { key: 'support_email', label: 'Support Email', type: 'email', max: 160, placeholder: 'support@dgmfacilityservices.com' },
  { key: 'contact_phone', label: 'Contact Phone', type: 'text', max: 80, placeholder: '+91 44 ...' },
  { key: 'business_hours', label: 'Business Hours', type: 'text', max: 160, placeholder: 'Mon–Sat: 8:00 AM – 8:00 PM' },
  { key: 'business_address', label: 'Business Address', type: 'textarea', max: 500, placeholder: 'Chennai, Tamil Nadu' },
];

initAdminShell({
  activeNav: 'settings',
  title: 'Website Settings',
  eyebrow: 'Global Business Configuration',
  breadcrumbs: [{ label: 'Settings' }],
  requiredCapabilities: ['cms.settings.manage'],
  onReady: async ({ body }) => {
    const loadSettings = async () => {
      renderLoading(body, 'Loading global website settings...');
      try {
        const res = await apiRequest('/admin/cms/settings.php');
        const list = Array.isArray(res.settings) ? res.settings : [];
        const map = new Map(list.map((s) => [s.setting_key, s]));

        let latestUpdated = null;
        for (const item of list) {
          if (item.updated_at && (!latestUpdated || item.updated_at > latestUpdated)) {
            latestUpdated = item.updated_at;
          }
        }

        body.innerHTML = `
          <div class="admin-alert admin-alert--warning">
            Runtime Environment Controls: Public enquiry submissions remain disabled (<code>ENQUIRY_SUBMISSIONS_ENABLED=false</code>) and SMTP delivery remains disabled (<code>MAIL_ENABLED=false</code>).
          </div>

          <div class="admin-split">
            <section class="admin-panel">
              <div class="admin-panel__head">
                <h2>Global Business Details</h2>
                <span class="admin-muted">Updated: ${esc(latestUpdated ? formatDate(latestUpdated) : 'Seed defaults')}</span>
              </div>

              <form id="set-form" class="admin-form">
                <div class="admin-form-grid">
                  ${SETTING_META.map((item) => {
                    const currentVal = map.get(item.key)?.setting_value ?? '';
                    if (item.type === 'textarea') {
                      return `
                        <div class="admin-field admin-field--full">
                          <label for="st-${esc(item.key)}">${esc(item.label)}</label>
                          <textarea id="st-${esc(item.key)}" name="${esc(item.key)}" maxlength="${esc(item.max)}" placeholder="${esc(item.placeholder)}">${esc(currentVal)}</textarea>
                        </div>
                      `;
                    }
                    return `
                      <div class="admin-field">
                        <label for="st-${esc(item.key)}">${esc(item.label)}</label>
                        <input id="st-${esc(item.key)}" name="${esc(item.key)}" type="${esc(item.type)}" maxlength="${esc(item.max)}" value="${esc(currentVal)}" placeholder="${esc(item.placeholder)}">
                      </div>
                    `;
                  }).join('')}
                </div>

                <p id="set-msg" class="admin-message" aria-live="polite"></p>
                <div class="admin-btn-group">
                  <button type="submit" class="admin-btn admin-btn--primary" id="set-save">Save Website Settings</button>
                </div>
              </form>
            </section>

            <aside class="admin-panel">
              <h2>API Capability Scope</h2>
              <div class="admin-list-stack">
                <div class="admin-item-card">
                  <strong>Persisted in <code>cms_settings</code> (6 keys)</strong>
                  <div class="admin-muted"><code>company_name</code>, <code>tagline</code>, <code>support_email</code>, <code>contact_phone</code>, <code>business_address</code>, and <code>business_hours</code> are validated by <code>CmsDesignSettingsService</code>.</div>
                </div>
                <div class="admin-item-card">
                  <strong>Not Supported by Current Schema</strong>
                  <ul class="admin-muted">
                    <li>Dedicated WhatsApp contact field</li>
                    <li>Separate social media profile link fields</li>
                    <li>Global SEO title suffix / fallback template</li>
                  </ul>
                  <div class="admin-muted">These fields are excluded from <code>CmsDesignSettingsService::ALLOWED_SETTING_KEYS</code> and are not persisted in Migrations 001–014.</div>
                </div>
                <div class="admin-item-card">
                  <strong>Related Configuration Panels</strong>
                  <div class="admin-btn-group">
                    <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/sections/index.html?tab=banner'))}">Inner Banner Defaults</a>
                    <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/design/index.html'))}">Design Tokens</a>
                    <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/seo/index.html'))}">Page SEO</a>
                  </div>
                </div>
              </div>
            </aside>
          </div>
        `;

        const form = body.querySelector('#set-form');
        const msgEl = body.querySelector('#set-msg');

        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          msgEl.textContent = '';

          const fd = new FormData(form);
          const payload = {};
          for (const meta of SETTING_META) {
            const raw = String(fd.get(meta.key) || '').trim();
            if (raw.length > meta.max) {
              msgEl.textContent = `${meta.label} cannot exceed ${meta.max} characters.`;
              return;
            }
            if (meta.key === 'support_email' && raw !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(raw)) {
              msgEl.textContent = 'Support email must be a valid email address.';
              return;
            }
            payload[meta.key] = raw;
          }

          const ok = await confirmDialog({
            title: 'Save Website Settings',
            message: 'Save updated global business information to MySQL?',
            confirmLabel: 'Save Settings',
          });
          if (!ok) return;

          const btn = body.querySelector('#set-save');
          btn.disabled = true;
          try {
            await apiRequest('/admin/cms/settings.php', {
              method: 'PATCH',
              body: { settings: payload },
            });
            showToast('Website settings updated.', 'success');
            await loadSettings();
          } catch (error) {
            if (!requireAuthenticated(error)) {
              msgEl.textContent = error.message || 'Could not update settings.';
            }
            btn.disabled = false;
          }
        });
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(body, error.message || 'Unable to load website settings.');
      }
    };

    await loadSettings();
  },
});
