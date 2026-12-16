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
} from '../../assets/js/pages/contact.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const CONTACT_HTML_PATH = path.join(PUBLIC_DIR, 'contact.html');
const CONTACT_CSS_PATH = path.join(PUBLIC_DIR, 'assets', 'css', 'pages', 'contact.css');
const CONTACT_JS_PATH = path.join(PUBLIC_DIR, 'assets', 'js', 'pages', 'contact.js');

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

  // Flexible phone validation (no single country format assumed)
  assert.equal(isValidPhone('9840012345'), true);
  assert.equal(isValidPhone('+91 98400 12345'), true);
  assert.equal(isValidPhone('044-2223-4567'), true);
  assert.equal(isValidPhone('+1 (415) 555-0199'), true);
  assert.equal(isValidPhone('12345'), false);
  assert.equal(isValidPhone('12345678901234567'), false);
  assert.equal(isValidPhone('98400-ABCD'), false);
  assert.equal(isValidPhone('91+9840012345'), false);

  // Empty input rejects all 8 required fields + consent
  const emptyCheck = validateEnquiryInput({});
  assert.equal(emptyCheck.valid, false);
  assert.equal(Object.keys(emptyCheck.errors).length, 9);
  assert.ok(emptyCheck.errors.consent);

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

  // Payload builder maps cleanly to PHP 8.4 API contract
  const payload = buildEnquiryPayload(validInput);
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
  assert.match(disconnected.message, /not yet connected/i);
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
  assert.match(disabledRes.message, /not yet connected/i);
  assert.doesNotMatch(disabledRes.message, /ENQUIRY_SUBMISSIONS_ENABLED/);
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
  assert.match(html, /data-nav="contact" aria-current="page"/);
  assert.doesNotMatch(html, /c-nav-desktop__trigger is-active/);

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
    'enquiry-preparation',
    'contact-details',
    'enquiry-options',
    'residential-enquiries',
    'commercial-enquiries',
    'contract-enquiries',
    'enquiry-form',
    'location-map',
    'approved-services',
    'contact-faq',
  ];
  for (const id of requiredSectionIds) {
    assert.match(html, new RegExp(`id="${id}"`), `Missing section #${id}`);
  }
  assert.match(html, /class="c-cta-band"/, 'Missing Section 11 Final CTA band');
  assert.match(html, /class="c-footer"/, 'Missing Section 12 Global Footer');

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

  // Links to Residential, Commercial, Maintenance Contracts, Services, Privacy Policy
  assert.match(html, /href="residential\.html"/);
  assert.match(html, /href="commercial\.html"/);
  assert.match(html, /href="maintenance-contracts\.html"/);
  assert.match(html, /href="services\.html"/);
  assert.match(html, /href="privacy-policy\.html"/);

  // Main form configuration: POST method, configurable API endpoint, disconnected in frontend phase
  assert.match(html, /id="dgm-enquiry-form"/);
  assert.match(html, /method="post"/i);
  assert.match(html, /data-api-endpoint="\/api\/v1\/enquiries\/create\.php"/);
  assert.match(html, /data-api-connected="false"/);

  // Exact 8 required fields + unchecked consent checkbox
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

  // Section 9 displays exactly 9 approved service cards
  const servicesSectionMatch = html.match(/<section id="approved-services"[\s\S]*?<\/section>/);
  assert.ok(servicesSectionMatch, 'Missing #approved-services section');
  const serviceCards = servicesSectionMatch[0].match(/class="c-service-link-card"/g) || [];
  assert.equal(serviceCards.length, 9, `Expected exactly 9 service cards in Section 9, found ${serviceCards.length}`);
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(
      servicesSectionMatch[0].includes(`href="${svc.href}"`),
      `Missing service link ${svc.href} in Section 9`
    );
    assert.ok(
      servicesSectionMatch[0].includes(svc.name),
      `Missing service title ${svc.name} in Section 9`
    );
  }

  // Section 8 map placeholder (no unverified Google Maps iframe or URL)
  assert.match(html, /data-map-slot="pending-pin-verification"/);
  assert.doesNotMatch(html, /<iframe/i, 'Must not embed unverified map iframe');
  assert.doesNotMatch(html, /google\.com\/maps|goo\.gl\/maps|maps\.app\.goo\.gl/i, 'Must not invent Google Maps URL');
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
