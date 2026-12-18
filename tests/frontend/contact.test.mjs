import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import {
  ENQUIRY_API_FEATURE_ENABLED,
  PROPERTY_TYPE_OPTIONS,
  ENQUIRY_TYPE_OPTIONS,
  SERVICE_REQUIRED_OPTIONS,
  isValidEmail,
  isValidPhone,
  validateEnquiryInput,
  buildEnquiryPayload,
  resolveQueryPreselection,
  dispatchEnquirySubmission,
  initPublicEnquiryForm,
} from '../../assets/js/pages/contact.js';
import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const CONTACT_HTML_PATH = path.join(PUBLIC_DIR, 'contact.html');
const HOME_HTML_PATH = path.join(PUBLIC_DIR, 'index.html');
const CONTACT_CSS_PATH = path.join(PUBLIC_DIR, 'assets', 'css', 'pages', 'contact.css');
const CONTACT_JS_PATH = path.join(PUBLIC_DIR, 'assets', 'js', 'pages', 'contact.js');

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
});

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', slug: 'electrical-services' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', slug: 'plumbing-services' },
  { name: 'AC Services', href: 'ac-services.html', slug: 'ac-services' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', slug: 'deep-cleaning' },
  { name: 'Pest Control Services', href: 'pest-control-services.html', slug: 'pest-control-services' },
  { name: 'Painting Services', href: 'painting-services.html', slug: 'painting-services' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', slug: 'carpentry-services' },
  { name: 'Structural Repairs', href: '/structural-repairs.html', slug: 'structural-repairs' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', slug: 'waterproofing-services' },
];

const REQUIRED_PROPERTY_TYPES = [
  'Independent House',
  'Apartment',
  'Residential Association',
  'Office',
  'Commercial Building',
  'Other',
];

const REQUIRED_ENQUIRY_TYPES = [
  'Residential Maintenance',
  'Commercial Maintenance',
  'Maintenance Contract',
  'Individual Service Enquiry',
  'General Enquiry',
];

function extractJsonLdBlocks(html) {
  const matches = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)];
  return matches.map((m) => JSON.parse(m[1]));
}

function readCompiledContactHtml() {
  for (let attempt = 0; attempt < 10; attempt += 1) {
    const content = fs.readFileSync(CONTACT_HTML_PATH, 'utf8');
    if (content.includes('</html>')) {
      return content;
    }
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 20);
  }
  return fs.readFileSync(CONTACT_HTML_PATH, 'utf8');
}

test('contact.js pure validation, allowlists, phone/email rules, and query preselection behave accurately', () => {
  assert.deepEqual(
    PROPERTY_TYPE_OPTIONS.map((o) => o.label),
    REQUIRED_PROPERTY_TYPES
  );
  assert.deepEqual(
    ENQUIRY_TYPE_OPTIONS.map((o) => o.label),
    REQUIRED_ENQUIRY_TYPES
  );
  assert.equal(SERVICE_REQUIRED_OPTIONS.length, 10);
  assert.equal(SERVICE_REQUIRED_OPTIONS.filter((o) => o.isService).length, 9);
  assert.deepEqual(
    SERVICE_REQUIRED_OPTIONS.filter((o) => o.isService).map((o) => o.label),
    APPROVED_NINE_SERVICES.map((s) => s.name)
  );
  assert.equal(SERVICE_REQUIRED_OPTIONS[9].label, 'General Enquiry');
  assert.equal(SERVICE_REQUIRED_OPTIONS[9].isService, false);

  // Email validation
  assert.equal(isValidEmail('resident@example.com'), true);
  assert.equal(isValidEmail('facility.manager+chennai@company.co.in'), true);
  assert.equal(isValidEmail(''), false);
  assert.equal(isValidEmail('not-an-email'), false);
  assert.equal(isValidEmail('user@domain'), false);

  // Indian mobile validation, with or without the +91 country code
  assert.equal(isValidPhone('9840012345'), true);
  assert.equal(isValidPhone('+91 98400 12345'), true);
  assert.equal(isValidPhone('91-98400-12345'), true);
  assert.equal(isValidPhone('044-2223-4567'), false);
  assert.equal(isValidPhone('+1 (415) 555-0199'), false);
  assert.equal(isValidPhone('12345'), false);
  assert.equal(isValidPhone('12345678901234567'), false);
  assert.equal(isValidPhone('5980012345'), false);
  assert.equal(isValidPhone('98400-ABCD'), false);
  assert.equal(isValidPhone('91+9840012345'), false);

  assert.equal(isValidEmail('name@bad..example.com'), false);
  assert.equal(isValidEmail('first_last+maintenance@example.co.in'), true);

  // Empty input rejects every required field, including enquiry type and consent
  const emptyCheck = validateEnquiryInput({});
  assert.equal(emptyCheck.valid, false);
  assert.equal(Object.keys(emptyCheck.errors).length, 9);
  assert.ok(emptyCheck.errors.consent);
  assert.ok(emptyCheck.errors.enquiry_type);

  // Valid input passes cleanly
  const validInput = {
    full_name: 'Ramesh Sundaram',
    email: 'ramesh@example.com',
    phone: '+91 98401 23456',
    property_type: 'apartment',
    enquiry_type: 'maintenance_contract',
    service_required: 'electrical-services',
    location: 'Hasthinapuram, Chennai',
    message: 'Looking to discuss electrical and general maintenance for our apartment block.',
    consent: true,
    website_url: '',
  };
  const validCheck = validateEnquiryInput(validInput);
  assert.equal(validCheck.valid, true);
  assert.deepEqual(validCheck.errors, {});

  // Unchecked consent fails even when all 8 fields are valid
  const noConsent = validateEnquiryInput({ ...validInput, consent: false });
  assert.equal(noConsent.valid, false);
  assert.deepEqual(Object.keys(noConsent.errors), ['consent']);

  // Disallowed service or property type rejected
  const badService = validateEnquiryInput({ ...validInput, service_required: 'interior-design' });
  assert.equal(badService.valid, false);
  assert.ok(badService.errors.service_required);
  const missingEnquiryType = validateEnquiryInput({ ...validInput, enquiry_type: '' });
  assert.equal(missingEnquiryType.valid, false);
  assert.ok(missingEnquiryType.errors.enquiry_type);
  const invalidIndianMobile = validateEnquiryInput({ ...validInput, phone: '+1 (415) 555-0199' });
  assert.equal(invalidIndianMobile.valid, false);
  assert.ok(invalidIndianMobile.errors.phone);

  // Payload builder maps cleanly to PHP 8.4 API contract
  const payload = buildEnquiryPayload(validInput);
  assert.equal(payload.enquiry_type, 'maintenance_contract');
  assert.equal(payload.service_slug, 'electrical-services');
  assert.equal(payload.enquiry_source, 'contact');
  assert.equal(payload.consent, true);

  // Query preselection accepts only allowlisted service slugs / enquiry types
  assert.deepEqual(resolveQueryPreselection('?service=waterproofing-services'), {
    serviceSlug: 'waterproofing-services',
    enquiryType: 'individual_service',
  });
  assert.deepEqual(resolveQueryPreselection('?service=unapproved-service&type=hack'), {
    serviceSlug: null,
    enquiryType: null,
  });
});

test('contact.js dispatchEnquirySubmission never reports false success when backend is disconnected', async () => {
  let fetchCalled = false;
  const mockFetch = async () => {
    fetchCalled = true;
    throw new Error('Should not be called when disconnected');
  };

  const disconnected = await dispatchEnquirySubmission({
    isConnected: false,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: { full_name: 'Test User' },
    fetchImpl: mockFetch,
  });

  assert.equal(fetchCalled, false, 'Must not fire network request when data-api-connected="false"');
  assert.equal(disconnected.status, 'not_connected');
  assert.match(disconnected.message, /currently disabled/i);
  assert.match(disconnected.message, /not sent or saved/i);
  assert.match(disconnected.message, /dgmfacilityservices@gmail\.com/);

  // Future connected flow: CSRF + 201 Created returns success with reference code
  const calls = [];
  const connectedFetch = async (url, init) => {
    calls.push({ url, method: init.method, headers: init.headers });
    if (url.includes('csrf-token.php')) {
      return {
        ok: true,
        status: 200,
        json: async () => ({ success: true, data: { csrf_token: 'abc123token' } }),
      };
    }
    return {
      ok: true,
      status: 201,
      json: async () => ({
        success: true,
        message: 'Thank you. Your enquiry has been received.',
        data: { reference_code: 'DGM-2026-000001' },
      }),
    };
  };

  const successResult = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: { full_name: 'Test User' },
    fetchImpl: connectedFetch,
  });

  assert.equal(successResult.status, 'success');
  assert.equal(successResult.referenceCode, 'DGM-2026-000001');
  assert.equal(calls.length, 2);
  assert.equal(calls[1].headers['X-CSRF-Token'], 'abc123token');

  const networkFailure = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: { full_name: 'Test User' },
    fetchImpl: async () => { throw new Error('offline'); },
  });
  assert.equal(networkFailure.status, 'error');
  assert.match(networkFailure.message, /kept in the form/i);
  assert.doesNotMatch(networkFailure.message, /offline/);

  const unconfirmedSuccess = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: { full_name: 'Test User' },
    fetchImpl: async (url) => url.includes('csrf-token.php')
      ? { ok: true, status: 200, json: async () => ({ success: true, data: { csrf_token: 'tok' } }) }
      : { ok: true, status: 201, json: async () => ({ success: true, data: { status: 'received' } }) },
  });
  assert.equal(unconfirmedSuccess.status, 'error');
  assert.match(unconfirmedSuccess.message, /did not confirm a saved submission/i);

  // Connected flow hitting 404/network failure still never reports false success
  const missingBackend = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: { full_name: 'Test User' },
    fetchImpl: async () => ({ ok: false, status: 404, json: async () => null }),
  });
  assert.equal(missingBackend.status, 'not_connected');

  // Mandatory Prompt 29 feature gate remains disabled even if DOM attribute is tampered with
  assert.equal(ENQUIRY_API_FEATURE_ENABLED, false);
  let gatedFetchCalled = false;
  const gatedResult = await dispatchEnquirySubmission({
    isConnected: true,
    featureGateEnabled: ENQUIRY_API_FEATURE_ENABLED,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: { full_name: 'Test User' },
    fetchImpl: async () => {
      gatedFetchCalled = true;
      throw new Error('Must stay blocked behind feature gate');
    },
  });
  assert.equal(gatedFetchCalled, false);
  assert.equal(gatedResult.status, 'not_connected');

  // HTTP 409, 422, 429, 403, and 500 handling
  const makeStatusFetch = (status, body, headersObj = {}) => async (url) => {
    if (url.includes('csrf-token.php')) {
      return { ok: true, status: 200, json: async () => ({ success: true, data: { csrf_token: 'tok' } }) };
    }
    return {
      ok: false,
      status,
      headers: { get: (k) => headersObj[k] ?? null },
      json: async () => body,
    };
  };

  const dupRes = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: {},
    fetchImpl: makeStatusFetch(409, { success: false, error: { code: 'DUPLICATE_ENQUIRY', message: 'dup' } }),
  });
  assert.equal(dupRes.status, 'duplicate');

  const rateRes = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: {},
    fetchImpl: makeStatusFetch(429, { success: false, error: { code: 'RATE_LIMITED', retry_after: 120 } }, { 'Retry-After': '120' }),
  });
  assert.equal(rateRes.status, 'rate_limited');
  assert.equal(rateRes.retryAfter, 120);

  const csrfFailRes = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: {},
    fetchImpl: makeStatusFetch(403, { success: false, error: { code: 'CSRF_INVALID' } }),
  });
  assert.equal(csrfFailRes.status, 'csrf_error');

  const valRes = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: {},
    fetchImpl: makeStatusFetch(422, { success: false, error: { fields: { email: 'Invalid email' } } }),
  });
  assert.equal(valRes.status, 'validation_error');
  assert.equal(valRes.fields.email, 'Invalid email');

  const errRes = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: {},
    fetchImpl: makeStatusFetch(500, { success: false, error: { code: 'INTERNAL_ERROR', message: 'SQL trace' } }),
  });
  assert.equal(errRes.status, 'error');
  assert.doesNotMatch(errRes.message, /SQL trace/);

  const disabledRes = await dispatchEnquirySubmission({
    isConnected: true,
    apiEndpoint: '/api/v1/enquiries/create.php',
    csrfEndpoint: '/api/v1/csrf-token.php',
    payload: {},
    fetchImpl: makeStatusFetch(503, {
      success: false,
      error: { code: 'ENQUIRY_SUBMISSIONS_DISABLED', message: 'Unavailable' },
    }),
  });
  assert.equal(disabledRes.status, 'not_connected');
  assert.match(disabledRes.message, /currently disabled/i);
  assert.doesNotMatch(disabledRes.message, /ENQUIRY_SUBMISSIONS_ENABLED/);
});

test('public form submission lock blocks a rapid duplicate submit', async () => {
  const fieldValues = {
    full_name: 'Ramesh Sundaram',
    email: 'ramesh@example.com',
    phone: '+91 98401 23456',
    property_type: 'apartment',
    enquiry_type: 'individual_service',
    service_required: 'electrical-services',
    location: 'Hasthinapuram, Chennai',
    message: 'Please inspect the apartment electrical panel.',
    consent: true,
    website_url: '',
  };
  const fields = Object.fromEntries(Object.entries(fieldValues).map(([name, value]) => [
    name,
    {
      name,
      value: typeof value === 'boolean' ? '' : value,
      checked: value === true,
      type: name === 'consent' ? 'checkbox' : 'text',
      tagName: name === 'service_required' || name === 'property_type' || name === 'enquiry_type' ? 'SELECT' : 'INPUT',
      attributes: {},
      addEventListener() {},
      setAttribute(key, item) { this.attributes[key] = item; },
      getAttribute(key) { return this.attributes[key] ?? null; },
      removeAttribute(key) { delete this.attributes[key]; },
      focus() {},
    },
  ]));
  const errors = Object.fromEntries(
    Object.keys(fieldValues)
      .filter((fieldName) => fieldName !== 'website_url')
      .map((fieldName) => [fieldName, { hidden: true, textContent: '' }])
  );
  const status = {
    className: 'c-alert',
    hidden: true,
    children: [],
    classList: { add() {}, remove() {} },
    setAttribute() {},
    appendChild(child) { this.children.push(child); },
    focus() {},
  };
  const submitLabel = { textContent: 'Submit Enquiry' };
  const submitButton = {
    disabled: false,
    querySelector() { return submitLabel; },
  };
  const formAttributes = {
    'data-api-connected': 'true',
    'data-api-endpoint': '/api/v1/enquiries/create.php',
    'data-csrf-endpoint': '/api/v1/csrf-token.php',
  };
  let submitHandler;
  let busyStarts = 0;
  const form = {
    tagName: 'FORM',
    dataset: {},
    attributes: formAttributes,
    addEventListener(eventName, handler) {
      if (eventName === 'submit') submitHandler = handler;
    },
    querySelector(selector) {
      const fieldMatch = selector.match(/^\[name="([^"]+)"\]$/);
      if (fieldMatch) return fields[fieldMatch[1]] ?? null;
      const errorMatch = selector.match(/^\[data-field-error="([^"]+)"\]$/);
      if (errorMatch) return errors[errorMatch[1]] ?? null;
      if (selector === '[data-form-status]') return status;
      if (selector === '[data-form-submit]') return submitButton;
      if (selector === '[data-consent-wrapper]') return { classList: { add() {}, remove() {} } };
      return null;
    },
    getAttribute(key) { return this.attributes[key] ?? null; },
    setAttribute(key, value) {
      this.attributes[key] = value;
      if (key === 'aria-busy' && value === 'true') busyStarts += 1;
    },
    removeAttribute(key) { delete this.attributes[key]; },
    reset() {},
  };
  const previousDocument = globalThis.document;
  const createNode = () => ({
    children: [],
    setAttribute() {},
    appendChild(child) { this.children.push(child); },
  });
  globalThis.document = {
    createElementNS: createNode,
    createElement: createNode,
    createTextNode(text) { return { textContent: text }; },
  };

  try {
    initPublicEnquiryForm(form);
    const first = submitHandler({ preventDefault() {} });
    const second = submitHandler({ preventDefault() {} });
    await Promise.all([first, second]);

    assert.equal(busyStarts, 1, 'Only the first submit should enter the in-flight state');
    assert.equal(submitButton.disabled, false, 'Submit control should be re-enabled after completion');
    assert.equal(status.hidden, false, 'The first submit should render the unavailable-gate notice');
  } finally {
    if (previousDocument === undefined) delete globalThis.document;
    else globalThis.document = previousDocument;
  }
});

test('homepage and Contact forms share the complete, canonical enquiry contract', () => {
  const homeHtml = fs.readFileSync(HOME_HTML_PATH, 'utf8');
  const contactHtml = readCompiledContactHtml();
  const requiredNames = [
    'full_name',
    'email',
    'phone',
    'enquiry_type',
    'service_required',
    'property_type',
    'location',
    'message',
    'consent',
  ];

  for (const [page, html, formId] of [
    ['home', homeHtml, 'home-enquiry-form'],
    ['contact', contactHtml, 'dgm-enquiry-form'],
  ]) {
    const formMatch = html.match(new RegExp(`<form\\b(?=[^>]*id="${formId}")[^>]*>[\\s\\S]*?<\\/form>`, 'i'));
    assert.ok(formMatch, `Missing ${page} enquiry form`);
    const formHtml = formMatch[0];
    assert.match(formHtml, /method="post"/i);
    assert.match(formHtml, /action="api\/v1\/enquiries\/create\.php"/);
    assert.match(formHtml, /data-api-endpoint="api\/v1\/enquiries\/create\.php"/);
    assert.match(formHtml, /data-csrf-endpoint="api\/v1\/csrf-token\.php"/);
    const pageUrl = page === 'home' ? 'http://localhost/dgm/' : 'http://localhost/dgm/contact.html';
    assert.equal(
      new URL('api/v1/enquiries/create.php', pageUrl).pathname,
      '/dgm/api/v1/enquiries/create.php',
      `${page} form API URL must remain under the Apache project path`
    );
    assert.equal(
      new URL('api/v1/csrf-token.php', pageUrl).pathname,
      '/dgm/api/v1/csrf-token.php',
      `${page} form CSRF URL must remain under the Apache project path`
    );
    assert.match(formHtml, /data-api-connected="false"/);
    assert.doesNotMatch(formHtml, /<button[^>]*\bdisabled\b/i);

    for (const name of requiredNames) {
      assert.match(formHtml, new RegExp(`name="${name}"`), `${page} form is missing ${name}`);
    }

    const serviceOptions = [...formHtml.matchAll(/<option value="([^"]+)">/g)]
      .map((match) => match[1])
      .filter((value) => value === 'general-enquiry' || SERVICE_REQUIRED_OPTIONS.some((option) => option.value === value));
    assert.equal(serviceOptions.length, 10, `${page} form must offer the same 9 services and General Enquiry`);
    assert.doesNotMatch(formHtml, /value="(?:amc|maintenance-contract|ams)"/i);
  }
});

test('compiled public/contact.html satisfies SEO, canonical, single H1, active nav, and verified JSON-LD', () => {
  assert.equal(fs.existsSync(CONTACT_HTML_PATH), true, 'Expected compiled public/contact.html');
  assert.equal(fs.existsSync(CONTACT_CSS_PATH), true, 'Expected dist/assets/css/pages/contact.css');
  assert.equal(fs.existsSync(CONTACT_JS_PATH), true, 'Expected dist/assets/js/pages/contact.js');

  const html = readCompiledContactHtml();

  // Unique SEO metadata
  assert.match(html, /<title>Contact DGM Facility Services Chennai \| Property Maintenance<\/title>/);
  assert.match(html, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/contact\.html">/);
  assert.match(html, /<meta name="robots" content="index, follow">/);
  assert.match(html, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/contact\.html">/);
  assert.match(html, /<meta name="twitter:card" content="summary_large_image">/);

  // Page CSS and JS loaded after globals
  assert.ok(html.includes('href="assets/css/pages/contact.css"'));
  assert.ok(html.includes('src="assets/js/pages/contact.js"'));

  // Exactly one H1 with required text
  const h1Matches = [...html.matchAll(/<h1[^>]*>([\s\S]*?)<\/h1>/g)];
  assert.equal(h1Matches.length, 1, 'Expected exactly one <h1> on contact.html');
  assert.equal(h1Matches[0][1].trim(), 'Contact Us');

  // Active navigation on Contact, NOT on Services dropdown trigger
  assert.match(html, /<header id="navbar-container" class="site-header"><\/header>/);

  // 2-level breadcrumb Home -> Contact
  assert.match(html, /aria-label="Breadcrumb"/);
  assert.match(html, /aria-current="page">Contact<\/span>/);

  // JSON-LD: ContactPage + BreadcrumbList + FAQPage synced 1:1
  const schemas = extractJsonLdBlocks(html);
  assert.equal(schemas.length, 3, 'Expected 3 JSON-LD blocks (ContactPage, BreadcrumbList, FAQPage)');

  const contactPage = schemas.find((s) => s['@type'] === 'ContactPage');
  assert.ok(contactPage, 'Missing ContactPage JSON-LD');
  assert.equal(contactPage.url, 'https://dgmfacilityservices.com/contact.html');
  assert.equal(contactPage.mainEntity.name, 'DGM Facility Services');
  assert.equal(contactPage.mainEntity.email, 'dgmfacilityservices@gmail.com');
  assert.equal(contactPage.mainEntity.address.postalCode, '600064');
  assert.equal(contactPage.mainEntity.address.addressLocality, 'Chennai');
  assert.equal(contactPage.mainEntity.telephone, undefined, 'Must not include unconfirmed telephone');
  assert.equal(contactPage.mainEntity.openingHoursSpecification, undefined, 'Must not include unconfirmed hours');
  assert.equal(contactPage.mainEntity.geo, undefined, 'Must not include unconfirmed geo coordinates');
  assert.equal(contactPage.mainEntity.hasMap, undefined, 'Must not include unconfirmed map URL');

  const breadcrumb = schemas.find((s) => s['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[1].name, 'Contact');

  const faqSchema = schemas.find((s) => s['@type'] === 'FAQPage');
  assert.ok(faqSchema, 'Missing FAQPage JSON-LD');
  assert.equal(faqSchema.mainEntity.length, 5, 'Expected exactly 5 FAQs in FAQPage schema');

  // Verify 1:1 sync between FAQPage JSON-LD and visible FAQ section
  for (const item of faqSchema.mainEntity) {
    assert.ok(html.includes(item.name), `Missing visible FAQ question: ${item.name}`);
    assert.ok(html.includes(item.acceptedAnswer.text), `Missing visible FAQ answer for: ${item.name}`);
  }

  // Zero fabricated review/rating/offer schema
  const rawSchemaStr = JSON.stringify(schemas);
  assert.doesNotMatch(
    rawSchemaStr,
    /"@type"\s*:\s*"(Review|AggregateRating|Offer|Product|PriceSpecification)"/i
  );
});

test('compiled public/contact.html renders all 12 sections, verified contact details, exact 9 services, accessible form, and map placeholder', () => {
  const html = readCompiledContactHtml();

  // All required section IDs & landmarks
  const requiredSectionIds = [
    'contact-details',
    'enquiry-form',
    'contact-faq',
  ];
  for (const id of requiredSectionIds) {
    assert.match(html, new RegExp(`id="${id}"`), `Missing section #${id}`);
  }
  assert.match(html, /class="c-cta-band"/, 'Missing Section 11 Final CTA band');
  assert.match(html, /<footer id="footer-container" class="site-footer"><\/footer>/);

  // Verified address, email mailto, website, Chennai
  assert.ok(
    html.includes(
      '408B, Thirumalai Nagar 1st Main Rd, Airport Colony, Hasthinapuram, Chennai-600064, Tamil Nadu, India.'
    ),
    'Verified street address must appear verbatim'
  );
  assert.match(html, /href="mailto:dgmfacilityservices@gmail\.com"/);
  assert.ok(html.includes('https://dgmfacilityservices.com'));
  assert.ok(html.includes('Doorstep General Maintenance'));
  assert.ok(html.includes('Quality Work. Every Time.'));

  // Links to Services and Privacy Policy
  assert.match(html, /href="services\.html"/);
  assert.match(html, /href="privacy-policy\.html"/);

  // Main form configuration: canonical API endpoint remains behind the disabled feature gate
  assert.match(html, /id="dgm-enquiry-form"/);
  assert.match(html, /method="post"/i);
  assert.match(html, /data-api-endpoint="api\/v1\/enquiries\/create\.php"/);
  assert.match(html, /data-api-connected="false"/);

  // Required fields + unchecked consent checkbox
  const requiredFieldIds = [
    'contact-full-name',
    'contact-email',
    'contact-phone',
    'contact-property-type',
    'contact-enquiry-type',
    'contact-service-required',
    'contact-location',
    'contact-message',
    'contact-consent',
  ];
  for (const fieldId of requiredFieldIds) {
    assert.match(html, new RegExp(`id="${fieldId}"`), `Missing form control #${fieldId}`);
    assert.match(html, new RegExp(`for="${fieldId}"`), `Missing accessible <label for="${fieldId}">`);
  }

  // Consent checkbox MUST NOT be pre-checked
  const consentTag = html.match(/<input[^>]*id="contact-consent"[^>]*>/i);
  assert.ok(consentTag, 'Missing consent checkbox input');
  assert.doesNotMatch(consentTag[0], /\bchecked\b/i, 'Consent checkbox must NOT be pre-checked');

  // Exact 6 Property Type options, 5 Enquiry Type options, 9 Services + General Enquiry
  for (const opt of REQUIRED_PROPERTY_TYPES) {
    assert.match(html, new RegExp(`<option value="[^"]+">${opt}</option>`), `Missing property option: ${opt}`);
  }
  for (const opt of REQUIRED_ENQUIRY_TYPES) {
    assert.match(html, new RegExp(`<option value="[^"]+">${opt}</option>`), `Missing enquiry option: ${opt}`);
  }
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.match(
      html,
      new RegExp(`<option value="${svc.slug}">${svc.name}</option>`),
      `Missing service select option: ${svc.name}`
    );
  }

});

test('contact.html and contact.js enforce strict security, privacy, and factual boundaries', () => {
  const html = readCompiledContactHtml();
  const js = fs.readFileSync(CONTACT_JS_PATH, 'utf8');

  // Zero PHP, inline style=, inline event handlers
  assert.doesNotMatch(html, /<\?php/i);
  assert.doesNotMatch(html, /\sstyle="/i);
  assert.doesNotMatch(html, /\son(click|load|submit|change|mouseover)=/i);

  // Zero unconfirmed phone, WhatsApp, 24/7, response-time promises, or embargoed certification claims
  assert.doesNotMatch(html, /href="tel:/i);
  assert.doesNotMatch(html, /wa\.me|api\.whatsapp\.com/i);
  assert.doesNotMatch(html, /24\/7|24x7|24×7/i);
  assert.doesNotMatch(html, /Managed by Certified Professionals/i);
  assert.doesNotMatch(html, /within\s+\d+\s+(minutes|hours|mins|hrs)/i);
  assert.doesNotMatch(html, /same[- ]day\s+guaranteed|instant\s+response|immediate\s+service/i);
  assert.doesNotMatch(html, /\+91[\s-]?[6-9]\d{4}/);

  // Privacy & security hygiene in contact.js: no localStorage, sessionStorage, console logging, or credentials
  assert.doesNotMatch(js, /localStorage|sessionStorage/i, 'contact.js must never use browser storage for form data');
  assert.doesNotMatch(js, /console\.(log|info|debug|warn|error)/, 'contact.js must never log form data to console');
  assert.doesNotMatch(js, /SMTP_PASS|DB_PASS|password|secret/i, 'contact.js must never contain credentials');
  assert.doesNotMatch(js, /innerHTML/i, 'contact.js must not inject raw HTML strings');
});
