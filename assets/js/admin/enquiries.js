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
  statusBadgeHtml,
} from './shell.js';

const STATUSES = ['new', 'contacted', 'follow_up', 'quoted', 'converted', 'closed'];
const ENQUIRY_TYPES = [
  ['residential_maintenance', 'Residential Maintenance'],
  ['commercial_maintenance', 'Commercial Maintenance'],
  ['maintenance_contract', 'Maintenance Contract'],
  ['individual_service', 'Individual Service Enquiry'],
  ['general_enquiry', 'General Enquiry'],
];
const PROPERTY_TYPES = [
  ['independent_house', 'Independent House'],
  ['apartment', 'Apartment'],
  ['residential_association', 'Residential Association'],
  ['office', 'Office'],
  ['commercial_building', 'Commercial Building'],
  ['other', 'Other'],
];
const SERVICES = [
  ['electrical-services', 'Electrical Services'],
  ['plumbing-services', 'Plumbing Services'],
  ['ac-services', 'AC Services'],
  ['deep-cleaning', 'Deep Cleaning'],
  ['pest-control-services', 'Pest Control Services'],
  ['painting-services', 'Painting Services'],
  ['carpentry-services', 'Carpentry Services'],
  ['structural-repairs', 'Structural Repairs'],
  ['waterproofing-services', 'Waterproofing Services'],
  ['general-enquiry', 'General Enquiry'],
];

initAdminShell({
  activeNav: 'enquiries',
  title: 'Enquiry Management',
  eyebrow: 'Customer Intake & Follow-up',
  breadcrumbs: [{ label: 'Enquiries' }],
  requiredCapabilities: ['enquiries.view'],
  onReady: async ({ body, hasCapability }) => {
    const urlParams = new URLSearchParams(window.location.search);
    const state = {
      page: 1,
      per_page: 15,
      q: '',
      status: '',
      enquiry_type: '',
      service_slug: '',
      property_type: '',
      date_from: '',
      date_to: '',
      sort: 'created_at',
      order: 'DESC',
      selectedId: Number(urlParams.get('id') || 0) || null,
      assignees: [],
    };

    body.innerHTML = `
      <div class="admin-alert admin-alert--warning">
        Public enquiry submission stays intentionally disabled (<code>ENQUIRY_SUBMISSIONS_ENABLED=false</code> / SMTP disabled). Existing stored records can be filtered, reviewed, annotated, updated, and assigned below.
      </div>
      <section class="admin-panel">
        <form id="enq-filters" class="admin-toolbar">
          <div class="admin-field">
            <label for="f-q">Search ref / name / email / phone</label>
            <input id="f-q" class="admin-input" type="search" placeholder="DGM-2026... or customer">
          </div>
          <div class="admin-field">
            <label for="f-status">Status</label>
            <select id="f-status" class="admin-select">
              <option value="">All Statuses</option>
              ${STATUSES.map((s) => `<option value="${s}">${esc(s.replaceAll('_', ' '))}</option>`).join('')}
            </select>
          </div>
          <div class="admin-field">
            <label for="f-type">Enquiry Type</label>
            <select id="f-type" class="admin-select">
              <option value="">All Types</option>
              ${ENQUIRY_TYPES.map(([val, lbl]) => `<option value="${val}">${esc(lbl)}</option>`).join('')}
            </select>
          </div>
          <div class="admin-field">
            <label for="f-service">Service</label>
            <select id="f-service" class="admin-select">
              <option value="">All Services</option>
              ${SERVICES.map(([val, lbl]) => `<option value="${val}">${esc(lbl)}</option>`).join('')}
            </select>
          </div>
          <div class="admin-field">
            <label for="f-from">From Date</label>
            <input id="f-from" class="admin-input" type="date">
          </div>
          <div class="admin-field">
            <label for="f-to">To Date</label>
            <input id="f-to" class="admin-input" type="date">
          </div>
          <div class="admin-btn-group">
            <button type="submit" class="admin-btn admin-btn--primary">Apply</button>
            <button type="button" id="f-reset" class="admin-btn admin-btn--secondary">Reset</button>
          </div>
        </form>
        <div class="admin-split">
          <div>
            <div id="enq-list"></div>
            <div id="enq-pagination" class="admin-pagination"></div>
          </div>
          <aside class="admin-panel" id="enq-detail" aria-live="polite">
            <div class="admin-state">Select an enquiry row to view details, internal notes, assignment, and status history.</div>
          </aside>
        </div>
      </section>
    `;

    const listEl = body.querySelector('#enq-list');
    const paginationEl = body.querySelector('#enq-pagination');
    const detailEl = body.querySelector('#enq-detail');
    const filterForm = body.querySelector('#enq-filters');

    if (hasCapability('enquiries.assign')) {
      try {
        const res = await apiRequest('/admin/assignees.php');
        state.assignees = Array.isArray(res.assignees) ? res.assignees : [];
      } catch {
        state.assignees = [];
      }
    }

    const loadEnquiries = async () => {
      renderLoading(listEl, 'Loading enquiries...');
      try {
        const data = await apiRequest(`/admin/enquiries.php${buildQuery({
          page: state.page,
          per_page: state.per_page,
          q: state.q,
          status: state.status,
          enquiry_type: state.enquiry_type,
          service_slug: state.service_slug,
          property_type: state.property_type,
          date_from: state.date_from,
          date_to: state.date_to,
          sort: state.sort,
          order: state.order,
        })}`);

        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
          renderEmpty(listEl, 'No enquiries found matching the selected criteria.');
          renderPagination(paginationEl, null, () => {});
          return;
        }

        listEl.innerHTML = `
          <div class="admin-table-wrap">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Customer</th>
                  <th>Service</th>
                  <th>Status</th>
                  <th>Assignee</th>
                  <th>Created</th>
                  <th>Open</th>
                </tr>
              </thead>
              <tbody>
                ${items.map((item) => `
                  <tr>
                    <td><strong>${esc(item.reference_code)}</strong></td>
                    <td>${esc(item.full_name)}<br><span class="admin-muted">${esc(item.email)}</span></td>
                    <td>${esc(item.service_name || 'General Enquiry')}<br><span class="admin-muted">${esc(item.location)}</span></td>
                    <td>${statusBadgeHtml(item.status)}</td>
                    <td>${esc(item.assigned_admin_name || 'Unassigned')}</td>
                    <td>${esc(formatDate(item.created_at))}</td>
                    <td><button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-open-enquiry="${esc(item.id)}">Manage</button></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        `;

        for (const btn of listEl.querySelectorAll('[data-open-enquiry]')) {
          btn.addEventListener('click', () => {
            const id = Number(btn.getAttribute('data-open-enquiry'));
            loadDetail(id);
          });
        }

        renderPagination(paginationEl, data.pagination, (nextPage) => {
          state.page = nextPage;
          loadEnquiries();
        });
      } catch (error) {
        renderError(listEl, error.message || 'Unable to load enquiries.');
      }
    };

    const loadDetail = async (id) => {
      if (!id) return;
      state.selectedId = id;
      window.history.replaceState({}, '', siteUrl(`/admin/enquiries/index.html${buildQuery({ id })}`));
      renderLoading(detailEl, `Loading enquiry #${id}...`);
      try {
        const data = await apiRequest(`/admin/enquiry.php${buildQuery({ id })}`);
        const enq = data.enquiry;
        const history = Array.isArray(data.history) ? data.history : [];
        const propLabel = PROPERTY_TYPES.find(([k]) => k === enq.property_type)?.[1] || enq.property_type;

        detailEl.innerHTML = `
          <div class="admin-panel__head">
            <div>
              <p class="admin-eyebrow">${esc(enq.reference_code)}</p>
              <h3>${esc(enq.full_name)}</h3>
            </div>
            ${statusBadgeHtml(enq.status)}
          </div>
          <dl class="admin-profile">
            <dt>Email</dt><dd>${esc(enq.email)}</dd>
            <dt>Phone</dt><dd>${esc(enq.phone)}</dd>
            <dt>Property Type</dt><dd>${esc(propLabel)}</dd>
            <dt>Enquiry Type</dt><dd>${esc(String(enq.enquiry_type).replaceAll('_', ' '))}</dd>
            <dt>Service</dt><dd>${esc(enq.service_name)}</dd>
            <dt>Location</dt><dd>${esc(enq.location)}</dd>
            <dt>Submitted At</dt><dd>${esc(formatDate(enq.created_at))}</dd>
            <dt>Email Notify</dt><dd>${enq.email_notified ? '<span class="admin-badge admin-badge--published">Sent</span>' : '<span class="admin-badge">Not sent / Disabled</span>'}</dd>
            <dt>Privacy Consent</dt><dd>${enq.consent_accepted ? `Accepted (${esc(enq.privacy_policy_version || 'policy recorded')}) at ${esc(formatDate(enq.consent_accepted_at))}` : 'Not recorded'}</dd>
            <dt>Assigned Admin</dt><dd>${esc(enq.assigned_admin_name || 'Unassigned')}</dd>
          </dl>
          ${hasCapability('enquiries.retry_mail') && !enq.email_notified ? `
            <div class="admin-btn-group">
              <button type="button" class="admin-btn admin-btn--secondary admin-btn--sm" data-enq-mail-retry="${esc(enq.id)}">Retry Email Notification</button>
            </div>
          ` : ''}
          <div class="admin-item-card">
            <strong>Customer Message</strong>
            <p>${esc(enq.message)}</p>
          </div>

          ${hasCapability('enquiries.update_status') ? `
            <form id="form-enq-status" class="admin-form">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="enq-status-select">Update Status</label>
                  <select id="enq-status-select" name="status" class="admin-select">
                    ${STATUSES.map((s) => `<option value="${s}" ${s === enq.status ? 'selected' : ''}>${esc(s.replaceAll('_', ' '))}</option>`).join('')}
                  </select>
                </div>
                <div class="admin-field">
                  <label for="enq-status-remark">Status Remark (optional)</label>
                  <input id="enq-status-remark" name="remark" class="admin-input" maxlength="500" placeholder="Reason for transition">
                </div>
              </div>
              <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Save Status</button>
            </form>
          ` : ''}

          ${hasCapability('enquiries.assign') ? `
            <form id="form-enq-assign" class="admin-form">
              <div class="admin-form-grid">
                <div class="admin-field">
                  <label for="enq-assign-select">Assign To Administrator</label>
                  <select id="enq-assign-select" name="assigned_admin_id" class="admin-select">
                    <option value="">Unassigned</option>
                    ${state.assignees.map((a) => `<option value="${esc(a.id)}" ${Number(enq.assigned_admin_id) === Number(a.id) ? 'selected' : ''}>${esc(a.full_name)} (${esc(a.role)})</option>`).join('')}
                  </select>
                </div>
              </div>
              <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm">Update Assignment</button>
            </form>
          ` : ''}

          ${hasCapability('enquiries.add_note') ? `
            <form id="form-enq-note" class="admin-form">
              <div class="admin-field">
                <label for="enq-note-text">Add Internal Note</label>
                <textarea id="enq-note-text" name="note" class="admin-textarea" maxlength="1000" required placeholder="Internal inspection / follow-up details..."></textarea>
              </div>
              <div class="admin-field">
                <label for="enq-note-followup">Follow-up Date / Time (optional)</label>
                <input id="enq-note-followup" name="follow_up_at" class="admin-input" type="datetime-local">
              </div>
              <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Add Internal Note</button>
            </form>
          ` : ''}

          <div>
            <h3>Timeline History (${esc(history.length)})</h3>
            ${history.length === 0 ? '<p class="admin-muted">No status updates or internal notes yet.</p>' : `
              <div class="admin-list-stack">
                ${history.map((h) => `
                  <article class="admin-item-card">
                    <div class="admin-item-card__head">
                      <strong>${h.entry_type === 'note' ? 'Internal Note' : `Status: ${esc(h.old_status || '—')} -> ${esc(h.new_status)}`}</strong>
                      <span class="admin-muted">${esc(formatDate(h.created_at))}</span>
                    </div>
                    <p>${esc(h.remark || '—')}</p>
                    <span class="admin-muted">By: ${esc(h.admin_name || 'System')}${h.follow_up_at ? ` • Follow-up: ${esc(formatDate(h.follow_up_at))}` : ''}</span>
                  </article>
                `).join('')}
              </div>
            `}
          </div>
        `;

        detailEl.querySelector('[data-enq-mail-retry]')?.addEventListener('click', async (event) => {
          const button = event.currentTarget;
          button.disabled = true;
          try {
            await apiRequest('/admin/enquiry-mail-retry.php', {
              method: 'POST',
              body: { id: enq.id },
            });
            showToast('Email retry completed.', 'success');
            await Promise.all([loadEnquiries(), loadDetail(enq.id)]);
          } catch (error) {
            showToast(error.message || 'Email retry failed.', 'error');
            button.disabled = false;
          }
        });

        detailEl.querySelector('#form-enq-status')?.addEventListener('submit', async (event) => {
          event.preventDefault();
          const f = new FormData(event.currentTarget);
          const submit = event.currentTarget.querySelector('[type="submit"]');
          submit.disabled = true;
          try {
            await apiRequest('/admin/enquiry-status.php', {
              method: 'PATCH',
              body: { id: enq.id, status: f.get('status'), remark: f.get('remark') },
            });
            showToast('Enquiry status updated.', 'success');
            await Promise.all([loadEnquiries(), loadDetail(enq.id)]);
          } catch (error) {
            showToast(error.message || 'Status update failed.', 'error');
            submit.disabled = false;
          }
        });

        detailEl.querySelector('#form-enq-assign')?.addEventListener('submit', async (event) => {
          event.preventDefault();
          const f = new FormData(event.currentTarget);
          const rawAssignee = String(f.get('assigned_admin_id') || '').trim();
          const submit = event.currentTarget.querySelector('[type="submit"]');
          submit.disabled = true;
          try {
            await apiRequest('/admin/enquiry-assignment.php', {
              method: 'PATCH',
              body: { id: enq.id, assigned_admin_id: rawAssignee === '' ? null : Number(rawAssignee) },
            });
            showToast('Enquiry assignment saved.', 'success');
            await Promise.all([loadEnquiries(), loadDetail(enq.id)]);
          } catch (error) {
            showToast(error.message || 'Assignment update failed.', 'error');
            submit.disabled = false;
          }
        });

        detailEl.querySelector('#form-enq-note')?.addEventListener('submit', async (event) => {
          event.preventDefault();
          const f = new FormData(event.currentTarget);
          const followRaw = String(f.get('follow_up_at') || '').trim();
          const submit = event.currentTarget.querySelector('[type="submit"]');
          submit.disabled = true;
          try {
            await apiRequest('/admin/enquiry-note.php', {
              method: 'POST',
              body: {
                id: enq.id,
                note: f.get('note'),
                follow_up_at: followRaw ? followRaw.replace('T', ' ') + ':00' : null,
              },
            });
            showToast('Internal note recorded.', 'success');
            await loadDetail(enq.id);
          } catch (error) {
            showToast(error.message || 'Could not add internal note.', 'error');
            submit.disabled = false;
          }
        });
      } catch (error) {
        renderError(detailEl, error.message || 'Could not load enquiry details.');
      }
    };

    filterForm.addEventListener('submit', (event) => {
      event.preventDefault();
      state.page = 1;
      state.q = body.querySelector('#f-q').value;
      state.status = body.querySelector('#f-status').value;
      state.enquiry_type = body.querySelector('#f-type').value;
      state.service_slug = body.querySelector('#f-service').value;
      state.date_from = body.querySelector('#f-from').value;
      state.date_to = body.querySelector('#f-to').value;
      loadEnquiries();
    });

    body.querySelector('#f-reset').addEventListener('click', () => {
      filterForm.reset();
      state.page = 1;
      state.q = '';
      state.status = '';
      state.enquiry_type = '';
      state.service_slug = '';
      state.date_from = '';
      state.date_to = '';
      loadEnquiries();
    });

    await loadEnquiries();
    if (state.selectedId) {
      await loadDetail(state.selectedId);
    }
  },
});
