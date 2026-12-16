import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const BACKEND_DIR = path.resolve(__dirname, '..');
const PROJECT_ROOT = path.resolve(BACKEND_DIR, '..');

function createServicesDomHarness(initialServices) {
  let servicesState = initialServices.map((s) => ({ ...s }));
  const apiCalls = [];
  const toasts = [];
  const storage = new Map([['dgm_admin_csrf', 'a'.repeat(64)]]);
  const listeners = new Map();

  class FakeButton {
    constructor(form) {
      this.form = form;
      this.disabled = false;
    }
  }

  class FakeForm {
    constructor(id, values) {
      this.id = id;
      this.values = { ...values };
      this.dataset = {};
      this.submitButton = new FakeButton(this);
    }
    getAttribute(attr) {
      return attr === 'data-service-form' ? String(this.id) : null;
    }
    closest(selector) {
      return selector === 'form[data-service-form]' || selector === '[data-service-form]' ? this : null;
    }
    querySelector(selector) {
      return selector === '[type="submit"]' ? this.submitButton : null;
    }
  }

  let bodyEl;
  const parseFormsFromHtml = (html) => {
    const forms = new Map();
    for (const svc of servicesState) {
      if (html.includes(`data-service-form="${svc.id}"`)) {
        forms.set(svc.id, new FakeForm(svc.id, {
          name: svc.name,
          display_order: svc.display_order,
          is_active: svc.is_active ? 'on' : '',
        }));
      }
    }
    bodyEl.forms = forms;
  };

  let htmlValue = '';
  bodyEl = {
    dataset: {},
    forms: new Map(),
    listeners,
    get innerHTML() {
      return htmlValue;
    },
    set innerHTML(nextHtml) {
      htmlValue = String(nextHtml);
      parseFormsFromHtml(htmlValue);
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    async dispatchSubmit(serviceId, overrideValues = {}) {
      const form = this.forms.get(serviceId);
      assert.ok(form, `Expected rendered form for service #${serviceId}`);
      Object.assign(form.values, overrideValues);
      let prevented = false;
      const event = {
        target: form,
        preventDefault() {
          prevented = true;
        },
      };
      for (const handler of listeners.get('submit') || []) {
        await handler(event);
      }
      assert.equal(prevented, true, 'Submit handler must call event.preventDefault()');
      return form;
    },
  };

  class FakeToastNode {
    constructor(tagName) {
      this.tagName = tagName;
      this.className = '';
      this.attributes = {};
      this.children = [];
      this.textContent = '';
    }
    setAttribute(k, v) {
      this.attributes[k] = v;
    }
    addEventListener() {}
    appendChild(node) {
      this.children.push(node);
      if (node.className?.includes('admin-toast')) {
        toasts.push({ className: node.className, text: node.children?.[0]?.textContent || node.textContent || '' });
      }
      return node;
    }
    append(...nodes) {
      for (const node of nodes) {
        this.appendChild(node);
      }
    }
    remove() {}
  }

  let toastHost = null;
  let patchShouldFail = false;

  globalThis.FormData = class {
    constructor(form) {
      this.values = form.values;
    }
    get(key) {
      return key in this.values ? this.values[key] : null;
    }
  };
  globalThis.sessionStorage = {
    getItem(k) { return storage.get(k) ?? null; },
    setItem(k, v) { storage.set(k, String(v)); },
    removeItem(k) { storage.delete(k); },
  };
  globalThis.window = {
    setTimeout: () => 0,
    location: { assign() {}, replace() {}, reload() { throw new Error('Should reload via catalogue API cleanly'); } },
  };
  globalThis.document = {
    body: {
      appendChild(node) {
        toastHost = node;
        return node;
      },
      append(node) {
        toastHost = node;
      },
    },
    querySelector(selector) {
      if (selector === '.admin-toast-host' || selector === '.admin-toast-stack') return toastHost;
      return null;
    },
    createElement(tag) {
      return new FakeToastNode(tag);
    },
  };
  globalThis.fetch = async (url, options = {}) => {
    const method = (options.method || 'GET').toUpperCase();
    apiCalls.push({ url: String(url), method, body: options.body ? JSON.parse(options.body) : null });

    if (String(url).includes('/admin/services.php') && method === 'GET') {
      return {
        ok: true,
        status: 200,
        async json() {
          return { success: true, data: { services: servicesState.map((s) => ({ ...s })) } };
        },
      };
    }
    if (String(url).includes('/admin/cms/pages.php') && method === 'GET') {
      return {
        ok: true,
        status: 200,
        async json() {
          return {
            success: true,
            data: {
              pages: [{ id: 10, slug: 'electrical-services', title: 'Electrical Services', status: 'published', template: 'service' }],
            },
          };
        },
      };
    }
    if (String(url).includes('/admin/services.php') && method === 'PATCH') {
      if (patchShouldFail) {
        return {
          ok: false,
          status: 422,
          async json() {
            return { success: false, error: { code: 'VALIDATION_ERROR', message: 'Invalid display order.' } };
          },
        };
      }
      const payload = JSON.parse(options.body);
      servicesState = servicesState.map((s) => (
        s.id === payload.id
          ? { ...s, display_order: payload.display_order, is_active: Boolean(payload.is_active) }
          : s
      ));
      return {
        ok: true,
        status: 200,
        async json() {
          return { success: true, data: { service: servicesState.find((s) => s.id === payload.id) } };
        },
      };
    }
    throw new Error(`Unexpected fetch URL: ${url}`);
  };

  return {
    bodyEl,
    apiCalls,
    toasts,
    listeners,
    setPatchFail(flag) {
      patchShouldFail = flag;
    },
    cleanup() {
      delete globalThis.document;
      delete globalThis.window;
      delete globalThis.fetch;
      delete globalThis.sessionStorage;
      delete globalThis.FormData;
    },
  };
}

test('Phase 6A isolated PHP & SQLite regression suite passes across assignment, notifications, stubs, media references, and locks', () => {
  const scriptPath = path.join(BACKEND_DIR, 'tests/phase6a-remediation-check.php');
  const output = execFileSync('php', [scriptPath], {
    cwd: PROJECT_ROOT,
    encoding: 'utf8',
    windowsHide: true,
  });
  assert.match(output, /\[DONE\] All \d+ isolated Phase 6A regression assertions passed\./);
});

test('Task 3: page-delete.php compatibility stub resolves to backend/public/api/index.php', () => {
  const stub = fs.readFileSync(path.join(BACKEND_DIR, 'public/api/v1/admin/cms/page-delete.php'), 'utf8');
  assert.match(stub, /dirname\(__DIR__, 3\)\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*'index\.php'/);
});

test('Task 6: SmtpMailerService & EnquirySubmissionService enforce lock acquisition before guarded actions and release only when acquired', () => {
  const mailer = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/SmtpMailerService.php'), 'utf8');
  const submit = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/EnquirySubmissionService.php'), 'utf8');

  const mailLockIdx = mailer.indexOf('$lockAcquired = $repository->acquireMailDeliveryLock($enquiry->id, 2);');
  const mailGuardIdx = mailer.indexOf('if (!$lockAcquired)');
  const mailSendIdx = mailer.indexOf('$this->sendEnquiryNotification($enquiry)');
  assert.ok(mailLockIdx !== -1 && mailGuardIdx > mailLockIdx && mailSendIdx > mailGuardIdx);
  assert.match(mailer, /if \(\$lockAcquired\)\s*\{\s*try\s*\{\s*\$repository->releaseMailDeliveryLock/s);

  const subLockIdx = submit.indexOf('$lockAcquired = $this->enquiryRepository->acquireFingerprintLock($fingerprint, 3);');
  const subGuardIdx = submit.indexOf('if (!$lockAcquired)');
  const subDupIdx = submit.indexOf('$this->deduplicationService->isRecentDuplicate($fingerprint)');
  assert.ok(subLockIdx !== -1 && subGuardIdx > subLockIdx && subDupIdx > subGuardIdx);
  assert.match(submit, /if \(!\$lockAcquired\)[\s\S]*?throw new RuntimeException/);
  assert.match(submit, /if \(\$lockAcquired\)\s*\{\s*try\s*\{\s*\$this->enquiryRepository->releaseFingerprintLock/s);
});

test('Task 5: services.js attaches submit listener cleanly, prevents duplicates, saves & reloads, and handles failures', async () => {
  const harness = createServicesDomHarness([
    { id: 1, slug: 'electrical-services', name: 'Electrical Services', display_order: 1, is_active: true },
    { id: 2, slug: 'plumbing-services', name: 'Plumbing Services', display_order: 2, is_active: true },
  ]);

  try {
    const servicesUrl = new URL('../../assets/js/admin/services.js', import.meta.url).href;
    const { mountServiceCatalogue } = await import(servicesUrl);

    await mountServiceCatalogue({ body: harness.bodyEl, hasCapability: () => true });
    await mountServiceCatalogue({ body: harness.bodyEl, hasCapability: () => true });

    assert.equal(harness.listeners.get('submit')?.length, 1, 'Submit handler must register strictly once across mounts');

    await harness.bodyEl.dispatchSubmit(1, { display_order: '4', is_active: '' });

    const patchCalls = harness.apiCalls.filter((c) => c.method === 'PATCH' && c.url.includes('/admin/services.php'));
    assert.equal(patchCalls.length, 1, 'Submitting form executes exactly one PATCH request');
    assert.deepEqual(patchCalls[0].body, {
      id: 1,
      name: 'Electrical Services',
      display_order: 4,
      is_active: 0,
    });
    assert.match(harness.bodyEl.innerHTML, /Display order: 4/);
    assert.ok(harness.toasts.some((t) => t.className.includes('admin-toast--success')));

    harness.setPatchFail(true);
    const failedForm = await harness.bodyEl.dispatchSubmit(2, { display_order: '99' });
    assert.equal(failedForm.submitButton.disabled, false, 'Submit button must re-enable after API failure');
    assert.ok(harness.toasts.some((t) => t.text.includes('Invalid display order.')));
  } finally {
    harness.cleanup();
  }
});
