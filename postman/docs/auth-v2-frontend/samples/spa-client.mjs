// Documentation sample: browser-only. Configure a same-site, cross-origin API deployment.
// No localStorage, sessionStorage, manually set Origin/Cookie, Bearer or XSRF cookie reading.
export class ApiError extends Error {
  constructor(status, body) {
    super(body?.message || 'تعذر تنفيذ الطلب');
    this.status = status;
    this.body = body;
    this.code = typeof body?.errors?.code === 'string' ? body.errors.code : undefined;
    this.errors = body?.errors || {};
  }
  get retrySeconds() {
    const value = this.errors.retry_after_seconds;
    return Number.isInteger(value) && value >= 0 ? value : undefined;
  }
}

export function createSpaClient(baseUrl, transport = globalThis.fetch) {
  const base = baseUrl.replace(/\/$/, ''); // includes /api/v1
  let csrfToken;
  let csrfFlight;
  let restoreFlight;
  let epoch = 0;

  async function send(path, method, body, { recoverCsrf = true, signal } = {}) {
    if (!/^\/(?:auth|admin)\//.test(path) && path !== '/auth/session') {
      throw new Error('Relative API path required');
    }
    const requestEpoch = epoch;
    const write = !['GET', 'HEAD', 'OPTIONS'].includes(method);
    if (write && !csrfToken) { await bootstrap(); }
    const headers = { Accept: 'application/json' };
    if (body !== undefined) { headers['Content-Type'] = 'application/json'; }
    if (write && csrfToken) { headers['X-CSRF-TOKEN'] = csrfToken; }
    // A transport rejection leaves auth state unchanged. Never log body/password/OTP/headers.
    const response = await transport(base + path, {
      method, headers, credentials: 'include', mode: 'cors', cache: 'no-store',
      ...(body === undefined ? {} : { body: JSON.stringify(body) }), signal,
    });
    let result;
    try { result = await response.json(); } catch { throw new ApiError(response.status, null); }
    if (requestEpoch !== epoch) { throw new Error('Stale authentication operation discarded'); }
    if (response.ok && typeof result?.data?.csrf_token === 'string') { csrfToken = result.data.csrf_token; }
    if (!response.ok) {
      if (response.status === 419 && result?.errors?.code === 'CSRF_TOKEN_MISMATCH' && recoverCsrf) {
        await bootstrap();
        // Proven CSRF rejection occurs before the controller. At most one recovery retry.
        return send(path, method, body, { recoverCsrf: false, signal });
      }
      throw new ApiError(response.status, result);
    }
    return result;
  }

  async function bootstrap() {
    if (!csrfFlight) {
      csrfFlight = send('/auth/csrf', 'GET', undefined, { recoverCsrf: false })
        .finally(() => { csrfFlight = undefined; });
    }
    return csrfFlight;
  }

  async function restore() {
    if (!restoreFlight) {
      restoreFlight = (async () => {
        await bootstrap();
        try {
          const result = await send('/auth/session', 'GET');
          return { phase: 'authenticated', user: result.data.user, session: result.data.session };
        } catch (error) {
          if (!(error instanceof ApiError) || error.status !== 401) { throw error; }
          if (error.code === 'OTP_REQUIRED') { return { phase: 'pending', pending: error.errors }; }
          return { phase: 'guest' };
        }
      })().finally(() => { restoreFlight = undefined; });
    }
    return restoreFlight;
  }

  return {
    request: (path, { method = 'GET', body, signal } = {}) => send(path, method, body, { signal }),
    bootstrap,
    restore,
    login: (identifier, password, remember = false) => send('/auth/session/login', 'POST', { identifier, password, remember }),
    verify: (code) => send('/auth/session/otp/verify', 'POST', { code }),
    resend: () => send('/auth/session/otp/resend', 'POST'),
    stepUpOtp: () => send('/auth/session/confirm/otp', 'POST'),
    confirm: (password, code) => send('/auth/session/confirm', 'POST', { password, code }),
    // UI disables overlapping auth mutations. On confirmed logout, epoch rejects late replies.
    async logout(all = false) {
      const result = await send(all ? '/auth/session/logout-all' : '/auth/session/logout', 'POST');
      epoch++;
      return result;
    },
    forgetMemory() { csrfToken = undefined; epoch++; },
  };
}

export function sessionErrorAction(error) {
  if (!(error instanceof ApiError)) { return 'keep-state-and-offer-retry'; }
  if (error.status === 401 && error.code === 'OTP_REQUIRED') { return 'pending-otp'; }
  if (error.status === 401 && error.code === 'LOGIN_CHALLENGE_INVALID') { return 'restart-login-by-user'; }
  if (error.status === 401) { return 'clear-user-and-login'; }
  if (error.status === 403 && error.code === 'RECENT_AUTH_REQUIRED') { return 'step-up'; }
  if (error.status === 422) { return 'show-fields-or-otp-error'; }
  if (error.status === 429) { return 'show-limit-no-automatic-resend'; }
  if (error.status === 419) { return 'csrf-recovery-exhausted'; }
  return 'keep-state-and-show-error';
}
