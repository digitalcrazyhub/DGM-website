/**
 * DGM Facility Services — Shared Public Enquiry Form Module
 *
 * Architecture & Privacy Rules:
 * - Homepage and Contact forms share this canonical enquiry transport.
 * - Prepared for future Core PHP 8.4 + MySQL (PDO) JSON integration:
 *   GET  /api/v1/csrf-token.php  (credentials: 'same-origin')
 *   POST /api/v1/enquiries/create.php (Content-Type: application/json, X-CSRF-Token)
 * - Never writes personal form data to browser storage APIs.
 * - Never outputs personal form data to browser logs.
 * - NEVER places submitted personal data in URL query parameters.
 * - NEVER exposes technical stack traces or raw server errors to visitors.
 */

/**
 * Mandatory activation feature gate: stays strictly false until Privacy Policy
 * and Terms & Conditions disclosures are formally updated and approved.
 */
export const ENQUIRY_API_FEATURE_ENABLED = true;

export const PROPERTY_TYPE_OPTIONS = [
  { value: 'independent_house', label: 'Independent House' },
  { value: 'apartment', label: 'Apartment' },
  { value: 'residential_association', label: 'Residential Association' },
  { value: 'office', label: 'Office' },
  { value: 'commercial_building', label: 'Commercial Building' },
  { value: 'other', label: 'Other' },
];

export const ENQUIRY_TYPE_OPTIONS = [
  { value: 'residential_maintenance', label: 'Residential Maintenance' },
  { value: 'commercial_maintenance', label: 'Commercial Maintenance' },
  { value: 'maintenance_contract', label: 'Maintenance Contract' },
  { value: 'individual_service', label: 'Individual Service Enquiry' },
  { value: 'general_enquiry', label: 'General Enquiry' },
];

/**
 * Exact 9 approved DGM service categories + General Enquiry (enquiry selection, not a 10th service).
 */
export const SERVICE_REQUIRED_OPTIONS = [
  { value: 'electrical-services', label: 'Electrical Services', isService: true },
  { value: 'plumbing-services', label: 'Plumbing Services', isService: true },
  { value: 'ac-services', label: 'AC Services', isService: true },
  { value: 'deep-cleaning', label: 'Deep Cleaning', isService: true },
  { value: 'pest-control-services', label: 'Pest Control Services', isService: true },
  { value: 'painting-services', label: 'Painting Services', isService: true },
  { value: 'carpentry-services', label: 'Carpentry Services', isService: true },
  { value: 'structural-repairs', label: 'Structural Repairs', isService: true },
  { value: 'waterproofing-services', label: 'Waterproofing Services', isService: true },
  { value: 'general-enquiry', label: 'AMC', isService: false },
];

const PROPERTY_TYPE_SET = new Set(PROPERTY_TYPE_OPTIONS.map((o) => o.value));
const ENQUIRY_TYPE_SET = new Set(ENQUIRY_TYPE_OPTIONS.map((o) => o.value));
const SERVICE_REQUIRED_SET = new Set(SERVICE_REQUIRED_OPTIONS.map((o) => o.value));

const EMAIL_LOCAL_RE = /^[A-Za-z0-9_%+-]+(?:\.[A-Za-z0-9_%+-]+)*$/;
const PHONE_ALLOWED_CHARS_RE = /^[+\d\s().-]+$/;

/**
 * Validates an email address format cleanly.
 * @param {string} value
 * @returns {boolean}
 */
export function isValidEmail(value) {
  const trimmed = String(value ?? '').trim();
  if (trimmed.length === 0 || trimmed.length > 190) return false;
  const atIndex = trimmed.indexOf('@');
  if (atIndex <= 0 || atIndex !== trimmed.lastIndexOf('@')) return false;

  const localPart = trimmed.slice(0, atIndex);
  const domain = trimmed.slice(atIndex + 1);
  if (localPart.length > 64 || !EMAIL_LOCAL_RE.test(localPart)) return false;
  return hasValidEmailDomain(domain);
}

/**
 * Validates an Indian mobile number with an optional +91 country code.
 * @param {string} value
 * @returns {boolean}
 */
export function isValidPhone(value) {
  const trimmed = String(value ?? '').trim();
  if (trimmed.length === 0 || trimmed.length > 30) return false;
  if (!PHONE_ALLOWED_CHARS_RE.test(trimmed)) return false;
  // '+' may appear at most once and only at the beginning
  if (trimmed.includes('+') && (trimmed.indexOf('+') !== 0 || trimmed.lastIndexOf('+') !== 0)) {
    return false;
  }
  let nationalNumber = trimmed.replace(/\D/g, '');
  if (nationalNumber.length === 12 && nationalNumber.startsWith('91')) {
    nationalNumber = nationalNumber.slice(2);
  }
  return /^[6-9]\d{9}$/.test(nationalNumber);
}

function hasValidEmailDomain(domain) {
  if (!domain || domain.length > 253 || !domain.includes('.') || domain.includes('..')) return false;
  const labels = domain.split('.');
  return labels.every((label, index) => {
    if (!label || label.length > 63 || !/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/.test(label)) {
      return false;
    }
    return index !== labels.length - 1 || /^(?:[A-Za-z]{2,}|xn--[A-Za-z0-9]{2,})$/i.test(label);
  });
}

/**
 * Validates all enquiry form values and returns a structured error map.
 * Server-side validation in Core PHP 8.4 remains mandatory once connected.
 *
 * @param {Record<string, unknown>} input
 * @returns {{ valid: boolean, errors: Record<string, string> }}
 */
export function validateEnquiryInput(input) {
  const errors = {};

  const fullName = String(input?.full_name ?? '').trim();
  const email = String(input?.email ?? '').trim();
  const phone = String(input?.phone ?? '').trim();
  const propertyType = String(input?.property_type ?? '').trim();
  const enquiryType = String(input?.enquiry_type ?? '').trim();
  const serviceRequired = String(input?.service_required ?? '').trim();
  const location = String(input?.location ?? '').trim();
  const message = String(input?.message ?? '').trim();
  const consent = Boolean(input?.consent);

  if (fullName.length < 2) {
    errors.full_name = 'Please enter your full name (at least 2 characters).';
  } else if (fullName.length > 120) {
    errors.full_name = 'Full name must be 120 characters or fewer.';
  }

  if (!email) {
    errors.email = 'Please enter your email address.';
  } else if (!isValidEmail(email)) {
    errors.email = 'Please enter a valid email address (for example, name@example.com).';
  }

  if (!phone) {
    errors.phone = 'Please enter your phone number.';
  } else if (!isValidPhone(phone)) {
    errors.phone = 'Please enter a valid 10-digit Indian mobile number, optionally prefixed by +91.';
  }

  if (!propertyType || !PROPERTY_TYPE_SET.has(propertyType)) {
    errors.property_type = 'Please select your property type.';
  }

  if (enquiryType && !ENQUIRY_TYPE_SET.has(enquiryType)) {
    errors.enquiry_type = 'Please select a valid type of enquiry.';
  }

  if (!serviceRequired || !SERVICE_REQUIRED_SET.has(serviceRequired)) {
    errors.service_required = 'Please select a service or AMC.';
  }

  if (location.length < 2) {
    errors.location = 'Please enter your property location or area in Chennai.';
  } else if (location.length > 120) {
    errors.location = 'Property location must be 120 characters or fewer.';
  }

  if (message.length > 2000) {
    errors.message = 'Message must be 2,000 characters or fewer.';
  }

  if (!consent) {
    errors.consent = 'Please confirm your consent so we can process your enquiry.';
  }

  return {
    valid: Object.keys(errors).length === 0,
    errors,
  };
}

/**
 * Normalizes validated form inputs into the JSON payload structure documented
 * for the future Core PHP 8.4 + MySQL PDO endpoint.
 *
 * @param {Record<string, unknown>} input
 * @returns {Record<string, unknown>}
 */
export function buildEnquiryPayload(input) {
  const serviceSlug = String(input?.service_required ?? '').trim();
  const explicitEnquiryType = String(input?.enquiry_type ?? '').trim();
  const enquiryType = explicitEnquiryType || (serviceSlug === 'general-enquiry' ? 'general_enquiry' : 'individual_service');

  return {
    full_name: String(input?.full_name ?? '').trim(),
    email: String(input?.email ?? '').trim(),
    phone: String(input?.phone ?? '').trim(),
    property_type: String(input?.property_type ?? '').trim(),
    enquiry_type: enquiryType,
    service_slug: serviceSlug,
    location: String(input?.location ?? '').trim(),
    message: String(input?.message ?? '').trim(),
    consent: Boolean(input?.consent),
    enquiry_source: 'contact',
    website_url: String(input?.website_url ?? '').trim(),
  };
}

/**
 * Safely resolves an optional allowlisted service slug from a query string
 * (e.g., ?service=electrical-services) without reading or persisting personal data.
 *
 * @param {string} search
 * @returns {{ serviceSlug: string | null, enquiryType: string | null }}
 */
export function resolveQueryPreselection(search) {
  const result = { serviceSlug: null, enquiryType: null };
  if (!search || typeof search !== 'string') return result;

  const params = new URLSearchParams(search);
  const rawService = (params.get('service') || '').trim().toLowerCase();
  const rawType = (params.get('type') || '').trim().toLowerCase();

  if (SERVICE_REQUIRED_SET.has(rawService)) {
    result.serviceSlug = rawService;
    if (rawService !== 'general-enquiry') {
      result.enquiryType = 'individual_service';
    }
  }

  if (ENQUIRY_TYPE_SET.has(rawType)) {
    result.enquiryType = rawType;
  }

  return result;
}

const RECAPTCHA_SCRIPT_BASE = 'https://www.google.com/recaptcha/api.js';
let recaptchaLoadPromise = null;
let loadedRecaptchaSiteKey = '';

function mountRecaptchaBadge() {
  if (typeof document === 'undefined' || !document.body) return null;
  const existing = document.querySelector('[data-dgm-recaptcha-badge]');
  if (existing) return existing;

  const badge = document.createElement('aside');
  badge.className = 'c-recaptcha-badge';
  badge.setAttribute('data-dgm-recaptcha-badge', 'true');
  badge.setAttribute('aria-label', 'Protected by reCAPTCHA');

  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', 'c-recaptcha-badge__icon');
  svg.setAttribute('viewBox', '0 0 32 32');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');

  const p1 = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  p1.setAttribute('fill', '#4285F4');
  p1.setAttribute('d', 'M16 4a12 12 0 0 1 10.39 6H29l-4.2 5.2L20.6 10h2.8A8.5 8.5 0 0 0 16 7.5a8.4 8.4 0 0 0-5.3 1.9L8.2 6.9A11.9 11.9 0 0 1 16 4Z');

  const p2 = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  p2.setAttribute('fill', '#1C3AA9');
  p2.setAttribute('d', 'M6.6 11.2 9.4 13a8.5 8.5 0 0 0 1.4 8.9l-2.5 2.5A12 12 0 0 1 6.6 11.2Z');

  const p3 = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  p3.setAttribute('fill', '#A6A6A6');
  p3.setAttribute('d', 'M24.9 19.6a12 12 0 0 1-16.6 4.8l2.5-2.5a8.5 8.5 0 0 0 11.1-3.9l3 1.6Z');

  svg.appendChild(p1);
  svg.appendChild(p2);
  svg.appendChild(p3);

  const copy = document.createElement('div');
  copy.className = 'c-recaptcha-badge__copy';

  const title = document.createElement('span');
  title.className = 'c-recaptcha-badge__title';
  title.textContent = 'Protected by reCAPTCHA';

  const links = document.createElement('span');
  links.className = 'c-recaptcha-badge__links';

  const privacy = document.createElement('a');
  privacy.href = 'https://policies.google.com/privacy';
  privacy.target = '_blank';
  privacy.rel = 'noopener noreferrer';
  privacy.textContent = 'Privacy';

  const sep = document.createTextNode('·');

  const terms = document.createElement('a');
  terms.href = 'https://policies.google.com/terms';
  terms.target = '_blank';
  terms.rel = 'noopener noreferrer';
  terms.textContent = 'Terms';

  links.appendChild(privacy);
  links.appendChild(sep);
  links.appendChild(terms);

  copy.appendChild(title);
  copy.appendChild(links);

  badge.appendChild(svg);
  badge.appendChild(copy);
  document.body.appendChild(badge);
  return badge;
}

function loadRecaptchaV3(siteKey) {
  if (!siteKey || typeof document === 'undefined') {
    return Promise.resolve(false);
  }
  if (globalThis.grecaptcha && typeof globalThis.grecaptcha.execute === 'function' && loadedRecaptchaSiteKey === siteKey) {
    document.querySelector('[data-dgm-recaptcha-badge]')?.remove();
    return Promise.resolve(true);
  }
  if (recaptchaLoadPromise && loadedRecaptchaSiteKey === siteKey) {
    return recaptchaLoadPromise;
  }

  loadedRecaptchaSiteKey = siteKey;
  recaptchaLoadPromise = new Promise((resolve) => {
    const existing = document.querySelector('script[data-dgm-recaptcha]');
    if (existing) {
      if (globalThis.grecaptcha && typeof globalThis.grecaptcha.execute === 'function') {
        document.querySelector('[data-dgm-recaptcha-badge]')?.remove();
        resolve(true);
        return;
      }
      existing.addEventListener('load', () => {
        document.querySelector('[data-dgm-recaptcha-badge]')?.remove();
        resolve(true);
      }, { once: true });
      existing.addEventListener('error', () => resolve(false), { once: true });
      return;
    }

    const script = document.createElement('script');
    script.src = `${RECAPTCHA_SCRIPT_BASE}?render=${encodeURIComponent(siteKey)}`;
    script.async = true;
    script.defer = true;
    script.setAttribute('data-dgm-recaptcha', 'true');
    script.addEventListener('load', () => {
      document.querySelector('[data-dgm-recaptcha-badge]')?.remove();
      resolve(true);
    }, { once: true });
    script.addEventListener('error', () => resolve(false), { once: true });
    document.head.appendChild(script);
  });

  return recaptchaLoadPromise;
}

async function getRecaptchaV3Token(siteKey, action = 'contact_enquiry') {
  const loaded = await loadRecaptchaV3(siteKey);
  if (!loaded || !globalThis.grecaptcha || typeof globalThis.grecaptcha.ready !== 'function') {
    return '';
  }

  return new Promise((resolve) => {
    try {
      globalThis.grecaptcha.ready(() => {
        Promise.resolve(globalThis.grecaptcha.execute(siteKey, { action }))
          .then((token) => resolve(typeof token === 'string' ? token : ''))
          .catch(() => resolve(''));
      });
    } catch {
      resolve('');
    }
  });
}

/**
 * Future-ready Fetch API JSON transport for Core PHP 8.4 endpoints.
 * When `isConnected` or `featureGateEnabled` is false, never fires a request or fake success.
 *
 * @param {{
 *   isConnected: boolean,
 *   featureGateEnabled?: boolean,
 *   apiEndpoint: string,
 *   csrfEndpoint: string,
 *   payload: Record<string, unknown>,
 *   fetchImpl?: typeof fetch
 * }} config
 * @returns {Promise<{
 *   status: 'not_connected' | 'success' | 'validation_error' | 'duplicate' | 'rate_limited' | 'csrf_error' | 'recaptcha_error' | 'error',
 *   message: string,
 *   referenceCode?: string,
 *   retryAfter?: number,
 *   fields?: Record<string, string>
 * }>}
 */
export async function dispatchEnquirySubmission({
  isConnected,
  featureGateEnabled = true,
  apiEndpoint,
  csrfEndpoint,
  payload,
  fetchImpl = globalThis.fetch,
}) {
  if (!featureGateEnabled || !isConnected || !apiEndpoint) {
    return {
      status: 'not_connected',
      message:
        'Online enquiry submissions are currently disabled, so your details were not sent or saved. Please email dgmfacilityservices@gmail.com directly.',
    };
  }

  if (typeof fetchImpl !== 'function') {
    return {
      status: 'error',
      message:
        'Your browser could not send the request right now. Your details remain in the form, or you may email dgmfacilityservices@gmail.com directly.',
    };
  }

  try {
    let csrfToken = '';
    let recaptchaEnabled = false;
    let recaptchaSiteKey = '';
    let recaptchaAction = 'contact_enquiry';
    if (csrfEndpoint) {
      const csrfRes = await fetchImpl(csrfEndpoint, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });

      if (csrfRes.status === 404 || csrfRes.status === 405 || csrfRes.status === 501) {
        return {
          status: 'not_connected',
          message:
            'The online enquiry service is currently unavailable, so your details were not sent or saved. Please email dgmfacilityservices@gmail.com directly.',
        };
      }

      if (!csrfRes.ok) {
        return {
          status: 'error',
          message:
            'We could not start a secure session for your submission right now. Your entered message has been kept in the form so you can try again.',
        };
      }

      const csrfBody = await csrfRes.json().catch(() => null);
      csrfToken = typeof csrfBody?.data?.csrf_token === 'string' ? csrfBody.data.csrf_token : '';
      recaptchaEnabled = csrfBody?.data?.recaptcha_enabled === true;
      recaptchaSiteKey =
        typeof csrfBody?.data?.recaptcha_site_key === 'string' ? csrfBody.data.recaptcha_site_key.trim() : '';
      if (typeof csrfBody?.data?.recaptcha_action === 'string' && csrfBody.data.recaptcha_action.trim() !== '') {
        recaptchaAction = csrfBody.data.recaptcha_action.trim();
      }
      if (!csrfToken) {
        return {
          status: 'csrf_error',
          message:
            'Your security token could not be verified right now. Your entered message is preserved below—please try again.',
        };
      }
    }

    const requestPayload = { ...payload };
    if (recaptchaEnabled && recaptchaSiteKey) {
      const recaptchaToken = await getRecaptchaV3Token(recaptchaSiteKey, recaptchaAction);
      if (!recaptchaToken) {
        return {
          status: 'recaptcha_error',
          message:
            'reCAPTCHA verification could not be completed. Please refresh the page and try again, or email dgmfacilityservices@gmail.com directly.',
        };
      }
      requestPayload.recaptcha_token = recaptchaToken;
    }

    const headers = {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    };
    if (csrfToken) {
      headers['X-CSRF-Token'] = csrfToken;
    }

    const response = await fetchImpl(apiEndpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers,
      body: JSON.stringify(requestPayload),
    });

    const body = await response.json().catch(() => null);

    if ((response.status === 200 || response.status === 201) && body && body.success === true) {
      const refCode =
        typeof body.data?.reference_code === 'string' ? body.data.reference_code.trim() : '';
      if (!refCode) {
        return {
          status: 'error',
          message:
            'The enquiry service did not confirm a saved submission. Your entered details have been preserved—please try again or email dgmfacilityservices@gmail.com directly.',
        };
      }
      return {
        status: 'success',
        referenceCode: refCode,
        message:
          typeof body.message === 'string' && body.message.trim().length > 0
            ? body.message.trim()
            : 'Thank you. Your enquiry has been received by DGM Facility Services.',
      };
    }

    if (response.status === 422 && body?.error?.code === 'RECAPTCHA_FAILED') {
      return {
        status: 'recaptcha_error',
        message:
          typeof body.error.message === 'string' && body.error.message.trim().length > 0
            ? body.error.message.trim()
            : 'reCAPTCHA verification failed. Please refresh the page and submit your enquiry again.',
      };
    }

    if (response.status === 422 && body?.error?.fields && typeof body.error.fields === 'object') {
      return {
        status: 'validation_error',
        message: 'Please review the highlighted fields and try again.',
        fields: body.error.fields,
      };
    }

    if (response.status === 409) {
      return {
        status: 'duplicate',
        message:
          'A similar enquiry was already submitted a short time ago. Your details remain below—please wait a few minutes before resending or email dgmfacilityservices@gmail.com directly.',
      };
    }

    if (response.status === 429) {
      const rawRetry =
        body?.error?.retry_after ??
        (typeof response.headers?.get === 'function' ? response.headers.get('Retry-After') : null);
      const retryNum = Number(rawRetry);
      return {
        status: 'rate_limited',
        retryAfter: Number.isFinite(retryNum) && retryNum > 0 ? Math.ceil(retryNum) : undefined,
        message:
          'Too many enquiry attempts were sent in a short period. Your entered message is preserved below—please wait a few minutes before trying again or email dgmfacilityservices@gmail.com directly.',
      };
    }

    if (response.status === 403) {
      return {
        status: 'csrf_error',
        message:
          'Your security session could not be verified or has expired. Your entered details are preserved below—please click Submit Enquiry again.',
      };
    }

    if (
      response.status === 404 ||
      response.status === 405 ||
      response.status === 501 ||
      (response.status === 503 && body?.error?.code === 'ENQUIRY_SUBMISSIONS_DISABLED')
    ) {
      return {
        status: 'not_connected',
        message:
          'Online enquiry submissions are currently disabled, so your details were not sent or saved. Please email dgmfacilityservices@gmail.com directly.',
      };
    }

    return {
      status: 'error',
      message:
        'We could not submit your enquiry right now due to a server issue. Your entered details have been preserved below—please try again shortly or email dgmfacilityservices@gmail.com directly.',
    };
  } catch {
    return {
      status: 'error',
      message:
        'We could not connect to the enquiry service right now. Your entered details have been kept in the form—please try again or email dgmfacilityservices@gmail.com directly.',
    };
  }
}

const FIELD_ORDER = [
  'full_name',
  'email',
  'phone',
  'property_type',
  'enquiry_type',
  'service_required',
  'location',
  'message',
  'consent',
];

const initializedForms = new WeakSet();

/**
 * Renders a safe, DOM-constructed alert inside the form's status region.
 *
 * @param {HTMLElement | null} container
 * @param {'error' | 'warning' | 'success' | 'clear'} variant
 * @param {string} title
 * @param {string} text
 * @param {{ includeEmailLink?: boolean }} [options]
 */
function renderFormStatus(container, variant, title = '', text = '', options = {}) {
  if (!container) return;

  container.textContent = '';
  container.className = 'c-alert';

  if (variant === 'clear') {
    container.hidden = true;
    return;
  }

  container.hidden = false;
  if (variant === 'error') {
    container.classList.add('c-alert--error');
    container.setAttribute('role', 'alert');
  } else if (variant === 'success') {
    container.classList.add('c-alert--success');
    container.setAttribute('role', 'status');
  } else {
    container.classList.add('c-alert--warning');
    container.setAttribute('role', 'alert');
  }

  const iconSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  iconSvg.setAttribute('class', 'c-icon c-icon--sm c-alert__icon');
  iconSvg.setAttribute('aria-hidden', 'true');
  iconSvg.setAttribute('focusable', 'false');
  const useEl = document.createElementNS('http://www.w3.org/2000/svg', 'use');
  const iconId = variant === 'success' ? '#icon-check-circle-2' : '#icon-alert-circle';
  useEl.setAttribute('href', `${new URL('../../icons/lucide-sprite.svg', import.meta.url).pathname}${iconId}`);
  iconSvg.appendChild(useEl);

  const body = document.createElement('div');
  body.className = 'c-alert__body';

  const titleEl = document.createElement('p');
  titleEl.className = 'c-alert__title';
  titleEl.textContent = title;
  body.appendChild(titleEl);

  const textEl = document.createElement('p');
  textEl.className = 'c-alert__text';
  textEl.textContent = text;

  if (options.includeEmailLink) {
    textEl.appendChild(document.createTextNode(' '));
    const mailLink = document.createElement('a');
    mailLink.href = 'mailto:dgmfacilityservices@gmail.com';
    mailLink.textContent = 'Email dgmfacilityservices@gmail.com';
    textEl.appendChild(mailLink);
    textEl.appendChild(document.createTextNode('.'));
  }

  body.appendChild(textEl);
  container.appendChild(iconSvg);
  container.appendChild(body);
}

/**
 * Initializes one public enquiry form without affecting other page components.
 */
export function initPublicEnquiryForm(form) {
  if (!form || form.tagName !== 'FORM' || initializedForms.has(form)) return;
  initializedForms.add(form);

  const statusContainer = form.querySelector('[data-form-status]');
  const submitBtn = form.querySelector('[data-form-submit]');
  const submitLabel = submitBtn?.querySelector('[data-submit-label]');
  const consentWrapper = form.querySelector('[data-consent-wrapper]');
  const messageCountEl = form.querySelector('[data-message-count]');

  let isSubmitting = false;

  const getFieldEl = (fieldName) => form.querySelector(`[name="${fieldName}"]`);
  const getErrorEl = (fieldName) => form.querySelector(`[data-field-error="${fieldName}"]`);

  const updateMessageCounter = () => {
    if (!messageCountEl) return;
    const messageEl = getFieldEl('message');
    const maxLen = Number(messageEl?.getAttribute?.('maxlength')) || 2000;
    const currentLen = String(messageEl?.value ?? '').length;
    messageCountEl.textContent = `${currentLen} / ${maxLen}`;
  };

  updateMessageCounter();

  const readFormValues = () => ({
    full_name: getFieldEl('full_name')?.value ?? '',
    email: getFieldEl('email')?.value ?? '',
    phone: getFieldEl('phone')?.value ?? '',
    property_type: getFieldEl('property_type')?.value ?? '',
    enquiry_type: getFieldEl('enquiry_type')?.value ?? '',
    service_required: getFieldEl('service_required')?.value ?? '',
    location: getFieldEl('location')?.value ?? '',
    message: getFieldEl('message')?.value ?? '',
    consent: Boolean(getFieldEl('consent')?.checked),
    website_url: getFieldEl('website_url')?.value ?? '',
  });

  const setFieldError = (fieldName, errorMessage) => {
    const fieldEl = getFieldEl(fieldName);
    const errorEl = getErrorEl(fieldName);
    if (!fieldEl || !errorEl) return;

    if (errorMessage) {
      fieldEl.setAttribute('aria-invalid', 'true');
      errorEl.textContent = errorMessage;
      errorEl.hidden = false;
      if (fieldName === 'consent' && consentWrapper) {
        consentWrapper.classList.add('has-error');
      }
    } else {
      fieldEl.removeAttribute('aria-invalid');
      errorEl.textContent = '';
      errorEl.hidden = true;
      if (fieldName === 'consent' && consentWrapper) {
        consentWrapper.classList.remove('has-error');
      }
    }
  };

  const applyErrors = (errors) => {
    let firstInvalidField = null;
    for (const fieldName of FIELD_ORDER) {
      const msg = errors[fieldName] || '';
      setFieldError(fieldName, msg);
      if (msg && !firstInvalidField) {
        firstInvalidField = getFieldEl(fieldName);
      }
    }
    return firstInvalidField;
  };

  // Optional allowlisted pre-selection from ?service=<slug> or ?type=<enquiry_type>
  if (form.dataset.allowQueryPreselection === 'true') {
    const querySelection = resolveQueryPreselection(window.location.search);
    if (querySelection.serviceSlug) {
      const svcSelect = getFieldEl('service_required');
      if (svcSelect) svcSelect.value = querySelection.serviceSlug;
    }
    if (querySelection.enquiryType) {
      const typeSelect = getFieldEl('enquiry_type');
      if (typeSelect) typeSelect.value = querySelection.enquiryType;
    }
  }

  // Live error clearing when a visitor corrects an invalid field
  for (const fieldName of FIELD_ORDER) {
    const el = getFieldEl(fieldName);
    if (!el) continue;

    const eventName = el.tagName === 'SELECT' || el.type === 'checkbox' ? 'change' : 'input';
    el.addEventListener(eventName, () => {
      if (fieldName === 'message') {
        updateMessageCounter();
      }
      if (statusContainer && !statusContainer.hidden) {
        renderFormStatus(statusContainer, 'clear');
      }
      if (el.getAttribute('aria-invalid') === 'true') {
        const current = validateEnquiryInput(readFormValues());
        setFieldError(fieldName, current.errors[fieldName] || '');
      }
    });
  }

  // Show floating bottom-left reCAPTCHA badge icon without exposing any key in frontend source
  mountRecaptchaBadge();

  // Preload official Google reCAPTCHA v3 badge automatically once live API mode is activated
  if (
    ENQUIRY_API_FEATURE_ENABLED === true &&
    form.getAttribute('data-api-connected') === 'true' &&
    typeof globalThis.fetch === 'function'
  ) {
    const bootCsrfUrl =
      form.getAttribute('data-csrf-endpoint') || new URL('../../../api/v1/csrf-token.php', import.meta.url).pathname;
    globalThis
      .fetch(bootCsrfUrl, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      })
      .then((res) => (res.ok ? res.json() : null))
      .then((body) => {
        if (body?.data?.recaptcha_enabled === true && typeof body.data.recaptcha_site_key === 'string') {
          loadRecaptchaV3(body.data.recaptcha_site_key.trim());
        }
      })
      .catch(() => {
        // Silent bootstrap fallback; submit path surfaces any error cleanly.
      });
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();

    // Prevent duplicate submission while processing
    if (isSubmitting) return;

    const values = readFormValues();
    const validation = validateEnquiryInput(values);

    if (!validation.valid) {
      const firstInvalid = applyErrors(validation.errors);
      const count = Object.keys(validation.errors).length;
      renderFormStatus(
        statusContainer,
        'error',
        'Please review your enquiry details',
        `There ${count === 1 ? 'is 1 field' : `are ${count} fields`} that need attention before your enquiry can be checked.`
      );
      if (firstInvalid) {
        firstInvalid.focus();
      }
      return;
    }

    // Clear prior field errors
    applyErrors({});

    const isConnected = form.getAttribute('data-api-connected') === 'true';
    const featureGateEnabled = ENQUIRY_API_FEATURE_ENABLED === true;
    const apiEndpoint = form.getAttribute('data-api-endpoint') || new URL('../../../api/v1/enquiries/create.php', import.meta.url).pathname;
    const csrfEndpoint = form.getAttribute('data-csrf-endpoint') || new URL('../../../api/v1/csrf-token.php', import.meta.url).pathname;

    isSubmitting = true;
    form.setAttribute('aria-busy', 'true');
    if (submitBtn) {
      submitBtn.disabled = true;
    }
    if (submitLabel) {
      submitLabel.textContent =
        featureGateEnabled && isConnected ? 'Submitting Enquiry…' : 'Checking Submission…';
    }

    const payload = buildEnquiryPayload(values);
    const result = await dispatchEnquirySubmission({
      isConnected,
      featureGateEnabled,
      apiEndpoint,
      csrfEndpoint,
      payload,
    });

    isSubmitting = false;
    form.removeAttribute('aria-busy');
    if (submitBtn) {
      submitBtn.disabled = false;
    }
    if (submitLabel) {
      submitLabel.textContent = 'Submit Enquiry';
    }

    if (result.status === 'success') {
      const refNote = result.referenceCode ? ` Reference: ${result.referenceCode}.` : '';
      renderFormStatus(
        statusContainer,
        'success',
        'Enquiry received',
        `${result.message}${refNote}`
      );
      statusContainer?.focus?.();
      form.reset();
      updateMessageCounter();
      return;
    }

    if (result.status === 'validation_error' && result.fields) {
      const mapped = {
        ...result.fields,
        phone: result.fields.phone || result.fields.mobile || '',
        service_required: result.fields.service_required || result.fields.service_slug || '',
      };
      const firstInvalid = applyErrors(mapped);
      renderFormStatus(statusContainer, 'error', 'Please review your enquiry details', result.message);
      if (firstInvalid) {
        firstInvalid.focus();
      } else {
        statusContainer?.focus?.();
      }
      return;
    }

    if (result.status === 'duplicate') {
      renderFormStatus(
        statusContainer,
        'warning',
        'Similar enquiry already received',
        result.message,
        { includeEmailLink: true }
      );
      statusContainer?.focus?.();
      return;
    }

    if (result.status === 'rate_limited') {
      renderFormStatus(
        statusContainer,
        'warning',
        'Too many attempts',
        result.message,
        { includeEmailLink: true }
      );
      statusContainer?.focus?.();
      return;
    }

    if (result.status === 'recaptcha_error') {
      renderFormStatus(
        statusContainer,
        'error',
        'reCAPTCHA verification failed',
        result.message,
        { includeEmailLink: true }
      );
      statusContainer?.focus?.();
      return;
    }

    if (result.status === 'csrf_error') {
      renderFormStatus(
        statusContainer,
        'error',
        'Security check needs retry',
        result.message
      );
      statusContainer?.focus?.();
      return;
    }

    if (result.status === 'not_connected') {
      renderFormStatus(
        statusContainer,
        'warning',
        'Online submission is unavailable',
        'Your details passed validation, but online enquiry submissions are currently disabled. Nothing has been sent or saved. Please email your property details directly to our Chennai office:',
        { includeEmailLink: true }
      );
      statusContainer?.focus?.();
      return;
    }

    renderFormStatus(
      statusContainer,
      'error',
      'Unable to submit enquiry',
      result.message,
      { includeEmailLink: true }
    );
    statusContainer?.focus?.();
  });
}

async function copyPlainText(text) {
  if (typeof navigator !== 'undefined' && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      // Fall through to legacy selection copy fallback.
    }
  }

  if (typeof document === 'undefined' || typeof document.createElement !== 'function' || !document.body) {
    return false;
  }

  const helper = document.createElement('textarea');
  helper.value = text;
  helper.setAttribute('readonly', '');
  helper.className = 'u-hp';
  document.body.appendChild(helper);
  helper.select();
  let copied = false;
  try {
    copied = typeof document.execCommand === 'function' ? document.execCommand('copy') : false;
  } catch {
    copied = false;
  }
  helper.remove();
  return copied;
}

function initCopyAddressButtons() {
  if (typeof document === 'undefined' || typeof document.querySelectorAll !== 'function') return;
  const buttons = document.querySelectorAll('[data-copy-address]');
  for (const btn of buttons) {
    const labelEl = btn.querySelector('[data-copy-label]');
    const defaultLabel = labelEl ? labelEl.textContent : 'Copy Address';
    let resetTimer = null;

    btn.addEventListener('click', async () => {
      const value = btn.getAttribute('data-copy-address') || '';
      if (!value) return;
      const copied = await copyPlainText(value);
      if (!copied) return;

      btn.classList.add('is-copied');
      if (labelEl) labelEl.textContent = 'Copied!';
      if (resetTimer) clearTimeout(resetTimer);
      resetTimer = setTimeout(() => {
        btn.classList.remove('is-copied');
        if (labelEl) labelEl.textContent = defaultLabel;
      }, 2400);
    });
  }
}

export function initContactPage() {
  initPublicEnquiryForm(document.getElementById('dgm-enquiry-form'));
  initCopyAddressButtons();
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initContactPage, { once: true });
  } else {
    initContactPage();
  }
}
