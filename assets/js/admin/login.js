import { apiRequest, csrfToken, siteUrl } from './api.js';

const form = document.querySelector('#admin-login-form');
const message = document.querySelector('#login-message');

if (form && message) {
  try {
    await csrfToken(true);
    const current = await apiRequest('/admin/me.php');
    if (current.admin) window.location.replace(siteUrl('/admin/dashboard.html'));
  } catch (error) {
    if (error?.status !== 401 && error?.status !== 404) {
      message.textContent = error.message || 'The sign-in service is not available.';
    }
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    message.textContent = '';
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const fields = new FormData(form);
      const data = await apiRequest('/admin/login.php', {
        method: 'POST',
        body: {
          email: String(fields.get('email') || ''),
          password: String(fields.get('password') || ''),
        },
      });
      if (typeof data.csrf_token === 'string' && data.csrf_token.length >= 32) {
        sessionStorage.setItem('dgm_admin_csrf', data.csrf_token);
      }
      window.location.assign(siteUrl('/admin/dashboard.html'));
    } catch (error) {
      message.textContent = error.message || 'Sign in failed. Check your details and try again.';
      await csrfToken(true).catch(() => {});
    } finally {
      submit.disabled = false;
    }
  });
}
