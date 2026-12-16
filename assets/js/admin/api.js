export const SITE_BASE = new URL('../../../', import.meta.url).pathname.replace(/\/+$/, '');
const API_ROOT = `${SITE_BASE}/api/v1`;
const CSRF_KEY = 'dgm_admin_csrf';

export function siteUrl(path) {
  const str = String(path ?? '');
  if (str === '' || /^(?:https?:|mailto:|tel:|data:|blob:|#)/i.test(str)) {
    return str;
  }
  if (SITE_BASE && (str === SITE_BASE || str.startsWith(`${SITE_BASE}/`))) {
    return str;
  }
  return `${SITE_BASE}/${str.replace(/^\/+/, '')}`;
}

async function readResponse(response) {
  const body = await response.json().catch(() => ({}));
  if (!response.ok || body.success !== true) {
    const message = body?.error?.message || 'The request could not be completed.';
    const error = new Error(message);
    error.status = response.status;
    error.code = body?.error?.code || 'REQUEST_FAILED';
    error.fields = body?.error?.fields || null;
    throw error;
  }
  return body.data ?? {};
}

export function buildQuery(params = {}) {
  const qs = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && String(value).trim() !== '') {
      qs.set(key, String(value).trim());
    }
  }
  const encoded = qs.toString();
  return encoded ? `?${encoded}` : '';
}

export async function csrfToken(forceRefresh = false) {
  if (!forceRefresh) {
    const saved = sessionStorage.getItem(CSRF_KEY);
    if (saved) return saved;
  }
  const data = await readResponse(await fetch(`${API_ROOT}/csrf-token.php`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  }));
  if (typeof data.csrf_token !== 'string' || data.csrf_token.length < 32) {
    throw new Error('Could not establish a secure session token.');
  }
  sessionStorage.setItem(CSRF_KEY, data.csrf_token);
  return data.csrf_token;
}

export async function apiRequest(path, options = {}) {
  const method = (options.method || 'GET').toUpperCase();
  const headers = new Headers(options.headers || {});
  headers.set('Accept', 'application/json');

  let body = options.body;
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
  if (body !== undefined && typeof body !== 'string' && !isFormData) {
    headers.set('Content-Type', 'application/json');
    body = JSON.stringify(body);
  }
  if (method !== 'GET' && method !== 'HEAD') {
    headers.set('X-CSRF-Token', await csrfToken());
  }

  return readResponse(await fetch(`${API_ROOT}${path}`, {
    ...options,
    method,
    body,
    headers,
    credentials: 'same-origin',
  }));
}

export async function signOut() {
  await apiRequest('/admin/logout.php', { method: 'POST' });
  sessionStorage.removeItem(CSRF_KEY);
  window.location.assign(siteUrl('/auth/login.html'));
}

export function requireAuthenticated(error) {
  if (error?.status === 401) {
    sessionStorage.removeItem(CSRF_KEY);
    window.location.replace(siteUrl('/auth/login.html'));
    return true;
  }
  return false;
}
