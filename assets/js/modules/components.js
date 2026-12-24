const COMPONENTS_ROOT = new URL('../../../components/', import.meta.url);
const SITE_ROOT = new URL('../../../', import.meta.url);
let loadPromise;

async function fetchComponent(name) {
  const url = new URL(name, COMPONENTS_ROOT);
  const response = await fetch(url, {
    credentials: 'same-origin',
    headers: { Accept: 'text/html' },
  });
  if (!response.ok) {
    throw new Error(`Unable to load shared component "${name}" (${response.status}).`);
  }
  return response.text();
}

function parseComponent(markup, name) {
  const documentFragment = new DOMParser().parseFromString(markup, 'text/html');
  if (documentFragment.querySelector('parsererror')) {
    throw new Error(`Shared component "${name}" contains invalid HTML.`);
  }
  return documentFragment;
}

function resolveComponentLinks(root) {
  for (const element of root.querySelectorAll('[href], [src]')) {
    for (const attribute of ['href', 'src']) {
      const value = element.getAttribute(attribute);
      if (!value || /^(?:[a-z][a-z\d+.-]*:|\/\/|#)/i.test(value)) continue;
      element.setAttribute(attribute, new URL(value, SITE_ROOT).href);
    }
  }
}

function setCurrentNavigationItem(header) {
  const path = window.location.pathname;
  const page = path.endsWith('/') ? 'home' : path.split('/').pop().replace(/\.html?$/i, '').toLowerCase();
  const activePage = page === 'index' ? 'home' : page;

  for (const link of header.querySelectorAll('[data-nav]')) {
    link.removeAttribute('aria-current');
    if (link.dataset.nav === activePage) {
      link.setAttribute('aria-current', 'page');
    }
  }

  if ([
    'services',
    'electrical-services',
    'plumbing-services',
    'ac-services',
    'deep-cleaning',
    'pest-control-services',
    'painting-services',
    'carpentry-services',
    'structural-repairs',
    'waterproofing-services',
  ].includes(activePage)) {
    header.querySelector('[data-nav-group="services"]')?.classList.add('is-active');
  }
}

function requiredContainer(id, tagName) {
  const container = document.getElementById(id);
  if (!container || container.tagName.toLowerCase() !== tagName) {
    throw new Error(`Expected a <${tagName}> component container with id "${id}".`);
  }
  return container;
}

function mountHeader(markup) {
  const container = requiredContainer('navbar-container', 'header');
  if (container.dataset.componentLoaded === 'true') return;

  const fragment = parseComponent(markup, 'header.html');
  const skipLink = fragment.querySelector('.skip-link');
  const topbar = fragment.querySelector('.c-topbar');
  const componentHeader = fragment.querySelector('header.c-header');
  const backdrop = fragment.querySelector('[data-mobile-nav-backdrop]');
  const drawer = fragment.querySelector('[data-mobile-nav]');
  if (!skipLink || !topbar || !componentHeader || !backdrop || !drawer) {
    throw new Error('Shared header component is missing required navigation elements.');
  }

  resolveComponentLinks(fragment);
  container.classList.add('c-header');
  container.dataset.header = '';
  container.replaceChildren(...Array.from(componentHeader.childNodes, (node) => document.importNode(node, true)));
  container.dataset.componentLoaded = 'true';
  setCurrentNavigationItem(container);

  const parent = container.parentNode;
  if (!parent) throw new Error('Shared header container is not attached to the document.');
  parent.insertBefore(document.importNode(skipLink, true), container);
  parent.insertBefore(document.importNode(topbar, true), container);
  container.after(document.importNode(backdrop, true));
  container.nextElementSibling.after(document.importNode(drawer, true));
}

function mountFooter(markup) {
  const container = requiredContainer('footer-container', 'footer');
  if (container.dataset.componentLoaded === 'true') return;

  const fragment = parseComponent(markup, 'footer.html');
  const componentFooter = fragment.querySelector('footer.c-footer');
  if (!componentFooter) {
    throw new Error('Shared footer component is missing its footer element.');
  }
  const currentYear = componentFooter.querySelector('[data-current-year]');
  if (!currentYear) {
    throw new Error('Shared footer component is missing its current-year element.');
  }
  currentYear.textContent = String(new Date().getFullYear());

  resolveComponentLinks(fragment);
  container.classList.add('c-footer');
  container.setAttribute('data-surface', 'dark');
  container.replaceChildren(...Array.from(componentFooter.childNodes, (node) => document.importNode(node, true)));
  container.dataset.componentLoaded = 'true';
}

function stripUnsafeElements(root) {
  for (const disallowed of root.querySelectorAll('script, noscript, iframe, object, embed')) {
    disallowed.remove();
  }
  for (const element of root.querySelectorAll('*')) {
    for (const attribute of Array.from(element.attributes)) {
      if (attribute.name.toLowerCase().startsWith('on')) {
        element.removeAttribute(attribute.name);
      }
    }
  }
}

function mountFloatingActions(markup) {
  const container = requiredContainer('floating-actions-container', 'div');
  if (container.dataset.componentLoaded === 'true') return true;
  if (typeof markup !== 'string' || markup.trim() === '') return false;

  const fragment = parseComponent(markup, 'floating-actions.html');
  const component = fragment.querySelector('#floating-actions-container');
  if (!component) return false;

  stripUnsafeElements(component);
  const actionGroup = component.querySelector('.c-float-actions');
  if (!actionGroup || actionGroup.children.length === 0) return false;

  resolveComponentLinks(component);
  const nodes = Array.from(component.childNodes, (node) => document.importNode(node, true));
  if (nodes.length === 0) return false;

  container.replaceChildren(...nodes);
  container.dataset.componentLoaded = 'true';
  return true;
}

function mountGlobalCta(markup) {
  const container = document.getElementById('cta-container');
  if (!container) return true;
  if (container.dataset.componentLoaded === 'true') return true;
  if (typeof markup !== 'string' || markup.trim() === '') return false;

  const fragment = parseComponent(markup, 'global-cta.html');
  const section = fragment.querySelector('section.c-cta-band');
  if (!section) return false;

  stripUnsafeElements(section);
  resolveComponentLinks(section);
  container.replaceChildren(document.importNode(section, true));
  container.dataset.componentLoaded = 'true';
  return true;
}

async function loadComponent(name, mount) {
  try {
    return mount(await fetchComponent(name)) !== false;
  } catch (error) {
    console.error(`Shared component "${name}" failed to load or mount.`, error);
    return false;
  }
}

export function loadGlobalComponents() {
  if (!loadPromise) {
    const hasCtaContainer = document.getElementById('cta-container') !== null;
    loadPromise = Promise.all([
      loadComponent('header.html', mountHeader),
      loadComponent('footer.html', mountFooter),
      loadComponent('floating-actions.html', mountFloatingActions),
      hasCtaContainer ? loadComponent('global-cta.html', mountGlobalCta) : Promise.resolve(true),
    ]).then(([header, footer, floatingActions, cta]) => ({ header, footer, floatingActions, cta }));
  }

  return loadPromise;
}
