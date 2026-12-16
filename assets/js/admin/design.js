import { apiRequest, requireAuthenticated } from './api.js';
import {
  confirmDialog,
  esc,
  formatDate,
  initAdminShell,
  renderError,
  renderLoading,
  showToast,
} from './shell.js';

const TOKEN_META = [
  { key: 'primary_color', label: 'Primary Brand Navy', type: 'color', fallback: '#102d55', desc: 'Headers, primary dark bands, footer chrome.' },
  { key: 'secondary_color', label: 'Secondary Action Blue', type: 'color', fallback: '#2563eb', desc: 'Interactive buttons, highlights, links.' },
  { key: 'accent_color', label: 'Accent Gold', type: 'color', fallback: '#f2c34b', desc: 'Attention highlights and badge accents.' },
  { key: 'bg_light', label: 'Light Surface Background', type: 'color', fallback: '#f8fafc', desc: 'Alternating light sections and content bands.' },
  { key: 'text_color', label: 'Body Text Color', type: 'color', fallback: '#0f172a', desc: 'Standard body prose contrast color.' },
  { key: 'heading_color', label: 'Heading Text Color', type: 'color', fallback: '#0b1f3a', desc: 'Section headings and card titles.' },
  { key: 'font_family_base', label: 'Base Typography Stack', type: 'font', fallback: "'Nunito', system-ui, sans-serif", desc: 'Approved Nunito stack used across CMS previews.' },
  { key: 'border_radius_base', label: 'Base Border Radius', type: 'length', fallback: '8px', desc: 'Valid CSS length (px, rem, em, %) for cards & buttons.' },
];

const HEX_RE = /^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/;
const LENGTH_RE = /^\d+(?:\.\d+)?(?:px|rem|em|%)$/;

function expandHex(hex) {
  if (/^#[A-Fa-f0-9]{3}$/.test(hex)) {
    return `#${hex[1]}${hex[1]}${hex[2]}${hex[2]}${hex[3]}${hex[3]}`.toLowerCase();
  }
  return hex.toLowerCase();
}

initAdminShell({
  activeNav: 'design',
  title: 'Design System Tokens',
  eyebrow: 'Visual Theme & Brand Colors',
  breadcrumbs: [{ label: 'Design Tokens' }],
  requiredCapabilities: ['cms.design.manage'],
  onReady: async ({ body }) => {
    const state = {
      tokens: new Map(),
      updatedAt: null,
    };

    const loadTokens = async () => {
      renderLoading(body, 'Loading design system tokens...');
      try {
        const res = await apiRequest('/admin/cms/design-tokens.php');
        const list = Array.isArray(res.design_tokens) ? res.design_tokens : [];
        state.tokens.clear();
        state.updatedAt = null;
        for (const row of list) {
          state.tokens.set(row.token_key, row.token_value);
          if (row.updated_at && (!state.updatedAt || row.updated_at > state.updatedAt)) {
            state.updatedAt = row.updated_at;
          }
        }
        renderWorkspace();
      } catch (error) {
        if (requireAuthenticated(error)) return;
        renderError(body, error.message || 'Unable to load design tokens.');
      }
    };

    const renderWorkspace = () => {
      const getVal = (key, fallback) => state.tokens.get(key) || fallback;

      body.innerHTML = `
        <div class="admin-alert">
          All 8 theme tokens in <code>cms_design_tokens</code> are validated against strict CSS allowlists in <code>CmsDesignSettingsService</code> (hex colors, CSS lengths, and script-free font declarations).
          Arbitrary raw CSS injection is blocked. Additional design categories (separate card padding, shadow presets, spacing scales, borders, and container max-widths) are governed in static stylesheets (<code>assets/css/root.css</code>) and are not exposed in the current Migration 009 token schema.
        </div>

        <div class="admin-split">
          <section class="admin-panel">
            <div class="admin-panel__head">
              <h2>Supported Design Tokens (8)</h2>
              <span class="admin-muted">Last saved: ${esc(state.updatedAt ? formatDate(state.updatedAt) : 'Seed defaults')}</span>
            </div>

            <form id="des-form" class="admin-form">
              <div class="admin-form-grid">
                ${TOKEN_META.map((tok) => {
                  const val = getVal(tok.key, tok.fallback);
                  if (tok.type === 'color') {
                    const pickerHex = HEX_RE.test(val) ? expandHex(val) : tok.fallback;
                    return `
                      <div class="admin-field">
                        <label for="tok-${esc(tok.key)}">${esc(tok.label)}</label>
                        <div class="admin-color-row">
                          <input type="color" id="pick-${esc(tok.key)}" value="${esc(pickerHex)}" aria-label="${esc(tok.label)} color picker">
                          <input type="text" id="tok-${esc(tok.key)}" name="${esc(tok.key)}" value="${esc(val)}" maxlength="7" required pattern="^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$">
                        </div>
                        <p class="admin-help">${esc(tok.desc)}</p>
                      </div>
                    `;
                  }
                  return `
                    <div class="admin-field">
                      <label for="tok-${esc(tok.key)}">${esc(tok.label)}</label>
                      <input type="text" id="tok-${esc(tok.key)}" name="${esc(tok.key)}" value="${esc(val)}" maxlength="255" required>
                      <p class="admin-help">${esc(tok.desc)}</p>
                    </div>
                  `;
                }).join('')}
              </div>

              <p id="des-msg" class="admin-message" aria-live="polite"></p>
              <div class="admin-btn-group">
                <button type="submit" class="admin-btn admin-btn--primary" id="des-save">Save Design Tokens</button>
                <button type="button" class="admin-btn admin-btn--secondary" id="des-reset-defaults">Load DGM Approved Defaults into Form</button>
              </div>
            </form>
          </section>

          <aside class="admin-panel">
            <div class="admin-panel__head">
              <h2>Live Token Preview</h2>
              <span class="admin-badge admin-badge--info">Updates before save</span>
            </div>
            <div id="des-preview-box" class="admin-design-preview">
              <div class="admin-design-preview__banner">
                <strong>DGM Facility Services</strong>
                <div>Property Maintenance Across Residential & Commercial Spaces</div>
              </div>
              <h3 class="admin-design-preview__heading">Reliable Technical Maintenance</h3>
              <p>Inspect typography, contrast, corner radius, and call-to-action colors against your selected background surface before committing to MySQL.</p>
              <div>
                <span class="admin-design-preview__btn">Request Service</span>
                <span class="admin-design-preview__accent">24/7 Contracts</span>
              </div>
            </div>

            <div class="admin-item-card">
              <h3>Schema Scope Disclosure</h3>
              <ul class="admin-muted">
                <li><strong>Persisted in MySQL:</strong> Colors (primary, secondary, accent, light bg, body text, heading text), base font family stack, and base border radius.</li>
                <li><strong>Managed in CSS Architecture:</strong> Button padding ratios, card shadows, grid spacing rhythm, border widths, and container widths live in <code>assets/css/root.css</code> and <code>components.css</code>.</li>
              </ul>
            </div>
          </aside>
        </div>
      `;

      const form = body.querySelector('#des-form');
      const previewBox = body.querySelector('#des-preview-box');
      const msgEl = body.querySelector('#des-msg');

      const syncPreview = () => {
        const vals = Object.fromEntries(new FormData(form).entries());
        if (HEX_RE.test(String(vals.primary_color || ''))) {
          previewBox.style.setProperty('--preview-primary', vals.primary_color);
        }
        if (HEX_RE.test(String(vals.secondary_color || ''))) {
          previewBox.style.setProperty('--preview-secondary', vals.secondary_color);
        }
        if (HEX_RE.test(String(vals.accent_color || ''))) {
          previewBox.style.setProperty('--preview-accent', vals.accent_color);
        }
        if (HEX_RE.test(String(vals.bg_light || ''))) {
          previewBox.style.setProperty('--preview-bg-light', vals.bg_light);
        }
        if (HEX_RE.test(String(vals.text_color || ''))) {
          previewBox.style.setProperty('--preview-text', vals.text_color);
        }
        if (HEX_RE.test(String(vals.heading_color || ''))) {
          previewBox.style.setProperty('--preview-heading', vals.heading_color);
        }
        if (LENGTH_RE.test(String(vals.border_radius_base || '').trim())) {
          previewBox.style.setProperty('--preview-radius', String(vals.border_radius_base).trim());
        }
      };

      for (const tok of TOKEN_META) {
        if (tok.type !== 'color') continue;
        const pick = form.querySelector(`#pick-${tok.key}`);
        const text = form.querySelector(`#tok-${tok.key}`);
        pick.addEventListener('input', () => {
          text.value = pick.value;
          syncPreview();
        });
        text.addEventListener('input', () => {
          if (HEX_RE.test(text.value.trim())) {
            pick.value = expandHex(text.value.trim());
          }
          syncPreview();
        });
      }

      form.addEventListener('input', syncPreview);
      syncPreview();

      body.querySelector('#des-reset-defaults').addEventListener('click', () => {
        for (const tok of TOKEN_META) {
          const text = form.querySelector(`#tok-${tok.key}`);
          if (text) text.value = tok.fallback;
          if (tok.type === 'color') {
            const pick = form.querySelector(`#pick-${tok.key}`);
            if (pick) pick.value = tok.fallback;
          }
        }
        syncPreview();
        showToast('DGM defaults populated in form. Click Save Design Tokens to persist.', 'info');
      });

      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        msgEl.textContent = '';

        const payloadTokens = {};
        for (const tok of TOKEN_META) {
          const val = String(form.querySelector(`#tok-${tok.key}`)?.value || '').trim();
          if (tok.type === 'color' && !HEX_RE.test(val)) {
            msgEl.textContent = `${tok.label} must be a 3-digit or 6-digit hex value (e.g. #102d55).`;
            return;
          }
          if (tok.type === 'length' && !LENGTH_RE.test(val)) {
            msgEl.textContent = `${tok.label} must use px, rem, em, or % (e.g. 8px).`;
            return;
          }
          if (val === '' || /[;{}<>]|expression\s*\(|url\s*\(|javascript:/i.test(val)) {
            msgEl.textContent = `${tok.label} contains disallowed characters.`;
            return;
          }
          payloadTokens[tok.key] = val;
        }

        const ok = await confirmDialog({
          title: 'Save Design Tokens',
          message: 'Apply these theme tokens to CMS previews and settings in MySQL?',
          confirmLabel: 'Save Tokens',
        });
        if (!ok) return;

        const saveBtn = body.querySelector('#des-save');
        saveBtn.disabled = true;
        try {
          await apiRequest('/admin/cms/design-tokens.php', {
            method: 'PATCH',
            body: { tokens: payloadTokens },
          });
          showToast('Design tokens validated and saved.', 'success');
          await loadTokens();
        } catch (error) {
          if (!requireAuthenticated(error)) {
            msgEl.textContent = error.message || 'Could not save design tokens.';
          }
          saveBtn.disabled = false;
        }
      });
    };

    await loadTokens();
  },
});
