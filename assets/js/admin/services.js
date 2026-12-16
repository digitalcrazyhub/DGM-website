import { apiRequest, requireAuthenticated, siteUrl } from './api.js';
import {
  esc,
  initAdminShell,
  renderError,
  renderLoading,
  showToast,
  statusBadgeHtml,
} from './shell.js';

const APPROVED_SERVICES = [
  {
    slug: 'electrical-services',
    name: 'Electrical Services',
    image: '/assets/images/services/dgm-electrical-service.png',
    url: '/electrical-services.html',
  },
  {
    slug: 'plumbing-services',
    name: 'Plumbing Services',
    image: '/assets/images/services/dgm-plumbing-service.png',
    url: '/plumbing-services.html',
  },
  {
    slug: 'ac-services',
    name: 'AC Services',
    image: '/assets/images/services/dgm-ac-service.png',
    url: '/ac-services.html',
  },
  {
    slug: 'deep-cleaning',
    name: 'Deep Cleaning',
    image: '/assets/images/services/dgm-deep-cleaning-service.png',
    url: '/deep-cleaning.html',
  },
  {
    slug: 'pest-control-services',
    name: 'Pest Control Services',
    image: '/assets/images/services/dgm-pest-control-service.png',
    url: '/pest-control-services.html',
  },
  {
    slug: 'painting-services',
    name: 'Painting Services',
    image: '/assets/images/services/dgm-painting-service.png',
    url: '/painting-services.html',
  },
  {
    slug: 'carpentry-services',
    name: 'Carpentry Services',
    image: '/assets/images/services/dgm-carpentry-service.png',
    url: '/carpentry-services.html',
  },
  {
    slug: 'structural-repairs',
    name: 'Structural Repairs',
    image: '/assets/images/services/dgm-structural-repair-service.png',
    url: '/structural-repairs.html',
  },
  {
    slug: 'waterproofing-services',
    name: 'Waterproofing Services',
    image: '/assets/images/services/dgm-water-proofing-service.png',
    url: '/waterproofing-services.html',
  },
];

export async function mountServiceCatalogue({ body, hasCapability }) {
  const canSections = hasCapability('cms.content.manage');
  const canSeo = hasCapability('cms.seo.view');

  const loadCatalogue = async () => {
    renderLoading(body, 'Loading CMS service pages from database...');
    try {
      const [serviceData, pageData] = await Promise.all([
        apiRequest('/admin/services.php'),
        apiRequest('/admin/cms/pages.php'),
      ]);
      const catalogue = Array.isArray(serviceData.services) ? serviceData.services : [];
      const allPages = Array.isArray(pageData.pages) ? pageData.pages : [];
      const bySlug = new Map(allPages.map((page) => [page.slug, page]));

      const extraServicePages = allPages.filter(
        (page) => page.template === 'service' && !APPROVED_SERVICES.some((svc) => svc.slug === page.slug),
      );

      body.innerHTML = `
        <div class="admin-alert">
          The 9 DGM service categories and public URL slugs match <code>DomainCatalog::APPROVED_SERVICES</code>. Catalogue changes support approved name, display order, and enabled state only. Slugs and public URLs remain locked.
        </div>

        <section class="admin-panel">
          <div class="admin-panel__head">
            <h2>Core Service Pages (${APPROVED_SERVICES.length})</h2>
            <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl('/admin/pages/index.html'))}">All CMS Pages</a>
          </div>
          <div class="admin-media-grid">
            ${catalogue.map((catalogueService) => {
              const svc = APPROVED_SERVICES.find((item) => item.slug === catalogueService.slug);
              if (!svc) return '';
              const page = bySlug.get(svc.slug);
              return `
                <article class="admin-media-card">
                  <div class="admin-media-card__thumb">
                    <img src="${esc(siteUrl(svc.image))}" alt="${esc(svc.name)}" loading="lazy">
                  </div>
                  <div class="admin-media-card__body">
                    <div class="admin-item-card__head">
                      <strong>${esc(catalogueService.name)}</strong>
                      ${statusBadgeHtml(catalogueService.is_active ? 'published' : 'archived')}
                    </div>
                    <div class="admin-muted"><code>${esc(svc.url)}</code></div>
                    <div class="admin-muted">Display order: ${esc(catalogueService.display_order)} • Database ID: ${esc(catalogueService.id)}</div>
                    <form class="admin-form" data-service-form="${esc(catalogueService.id)}">
                      <div class="admin-form-grid">
                        <div class="admin-field">
                          <label>Approved Service Name</label>
                          <input type="text" name="name" value="${esc(catalogueService.name)}" readonly maxlength="100">
                        </div>
                        <div class="admin-field">
                          <label>Display Order (1–9)</label>
                          <input type="number" name="display_order" min="1" max="9" value="${esc(catalogueService.display_order)}">
                        </div>
                        <div class="admin-field">
                          <label class="admin-check-row">
                            <input type="checkbox" name="is_active" ${catalogueService.is_active ? 'checked' : ''}>
                            <span>Enabled in catalogue</span>
                          </label>
                        </div>
                      </div>
                      <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Save Catalogue Entry</button>
                    </form>
                    <div class="admin-btn-group">
                      ${page ? `<a class="admin-btn admin-btn--primary admin-btn--sm" href="${esc(siteUrl(`/admin/pages/edit.html?id=${page.id}`))}">Edit Page</a>` : ''}
                      ${page && canSections ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/sections/index.html?page_id=${page.id}`))}">Sections</a>` : ''}
                      ${page && canSeo ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/seo/index.html?page_id=${page.id}`))}">SEO</a>` : ''}
                      <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(svc.url))}" target="_blank" rel="noopener">Live URL</a>
                    </div>
                  </div>
                </article>
              `;
            }).join('')}
          </div>
        </section>

        ${extraServicePages.length > 0 ? `
          <section class="admin-panel">
            <h2>Additional Custom Service-Template Pages (${esc(extraServicePages.length)})</h2>
            <div class="admin-list-stack">
              ${extraServicePages.map((p) => `
                <div class="admin-item-card">
                  <div class="admin-item-card__head">
                    <div>
                      <strong>${esc(p.title)}</strong>
                      <span class="admin-muted"> /${esc(p.slug)}</span>
                    </div>
                    <div class="admin-btn-group">
                      ${statusBadgeHtml(p.status)}
                      <a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/pages/edit.html?id=${p.id}`))}">Edit</a>
                      ${canSections ? `<a class="admin-btn admin-btn--secondary admin-btn--sm" href="${esc(siteUrl(`/admin/sections/index.html?page_id=${p.id}`))}">Sections</a>` : ''}
                    </div>
                  </div>
                </div>
              `).join('')}
            </div>
          </section>
        ` : ''}
      `;
    } catch (error) {
      if (requireAuthenticated(error)) return;
      renderError(body, error.message || 'Could not load services catalog.');
    }
  };

  if (body.dataset.serviceFormBound !== 'true') {
    body.dataset.serviceFormBound = 'true';
    body.addEventListener('submit', async (event) => {
      const target = event.target;
      const form = target && typeof target.closest === 'function'
        ? target.closest('form[data-service-form]')
        : null;
      if (!form) return;

      event.preventDefault();
      if (form.dataset.submitting === 'true') return;

      const id = Number(form.getAttribute('data-service-form'));
      const fd = new FormData(form);
      const button = form.querySelector('[type="submit"]');
      form.dataset.submitting = 'true';
      if (button) button.disabled = true;

      try {
        await apiRequest('/admin/services.php', {
          method: 'PATCH',
          body: {
            id,
            name: String(fd.get('name') || '').trim(),
            display_order: Number(fd.get('display_order') || 0),
            is_active: fd.get('is_active') ? 1 : 0,
          },
        });
        showToast('Service catalogue entry updated.', 'success');
        await loadCatalogue();
      } catch (error) {
        if (!requireAuthenticated(error)) {
          showToast(error.message || 'Could not update service catalogue entry.', 'error');
        }
        if (button) button.disabled = false;
      } finally {
        delete form.dataset.submitting;
      }
    });
  }

  await loadCatalogue();
}

if (typeof document !== 'undefined' && document.querySelector('[data-admin-app]')) {
  initAdminShell({
    activeNav: 'services',
    title: 'Approved Services Catalog',
    eyebrow: '9 Core DGM Service Lines',
    breadcrumbs: [{ label: 'Services' }],
    requiredCapabilities: ['cms.pages.manage'],
    onReady: mountServiceCatalogue,
  });
}
