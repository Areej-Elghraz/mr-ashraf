// Documentation sample. React is not installed in this Laravel repository.
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { ApiError, sessionErrorAction } from './spa-client.mjs';

const AuthContext = createContext(null);
export const useAuth = () => useContext(AuthContext);

// Pass one browser client instance from your application bootstrap; never share it across SSR users.
export function AuthProvider({ api, children }) {
  const [auth, setAuth] = useState({ phase: 'checking' });
  const [failure, setFailure] = useState(null);
  const [busy, setBusy] = useState(false);
  const mutationInFlight = useRef(false);
  const restore = useCallback(async () => {
    setFailure(null);
    try { setAuth(await api.restore()); }
    catch (error) { setFailure(error); } // An outage does not fabricate a guest or authenticated state.
  }, [api]);
  useEffect(() => {
    let active = true;
    api.restore().then((value) => { if (active) setAuth(value); })
      .catch((error) => { if (active) setFailure(error); });
    return () => { active = false; };
  }, [api]);

  async function mutate(action, next) {
    if (mutationInFlight.current) throw new Error('Another authentication action is in progress');
    mutationInFlight.current = true;
    setBusy(true); setFailure(null);
    try { const result = await action(); setAuth(next(result)); return result; }
    catch (error) {
      setFailure(error);
      if (sessionErrorAction(error) === 'clear-user-and-login') { setAuth({ phase: 'guest' }); api.forgetMemory(); }
      if (sessionErrorAction(error) === 'restart-login-by-user') { setAuth({ phase: 'guest' }); }
      // 422/429/network errors retain pending state and known user; no automatic OTP issuance.
      throw error;
    } finally { mutationInFlight.current = false; setBusy(false); }
  }
  const login = (id, password, remember) => mutate(() => api.login(id, password, remember), (r) => ({ phase: 'pending', pending: r.data }));
  const verify = (code) => mutate(() => api.verify(code), (r) => ({ phase: 'authenticated', user: r.data.user, session: r.data.session }));
  const resend = () => mutate(() => api.resend(), (r) => ({ ...auth, pending: { ...auth.pending, ...r.data } }));
  const logout = (all = false) => mutate(() => api.logout(all), () => ({ phase: 'guest' }));
  return <AuthContext.Provider value={{ api, auth, busy, failure, restore, login, verify, resend, logout }}>{children}</AuthContext.Provider>;
}

export function LoginScreen() {
  const { login, busy, failure } = useAuth();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(false);
  async function submit(event) {
    event.preventDefault(); if (busy) return;
    try { await login(identifier, password, remember); } catch { /* Provider renders failure. */ }
    finally { setPassword(''); }
  }
  return <form onSubmit={submit}>
    <label>البريد أو رقم الموبايل<input value={identifier} onChange={(e) => setIdentifier(e.target.value)} autoComplete="username" required /></label>
    <label>كلمة المرور<input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required /></label>
    <label><input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />افتكر الجهاز</label>
    {failure ? <p role="alert">{failure.message}</p> : null}
    {failure instanceof ApiError && Array.isArray(failure.errors.identifier) ? <p>{failure.errors.identifier.join(' ')}</p> : null}
    <button disabled={busy}>إرسال رمز الدخول</button>
  </form>;
}

export function OtpScreen() {
  const { auth, verify, resend, busy, failure } = useAuth();
  const [code, setCode] = useState('');
  const [deadline, setDeadline] = useState(0);
  const [now, setNow] = useState(Date.now());
  const seconds = auth.pending?.resend_after_seconds;
  useEffect(() => { setDeadline(Date.now() + Math.max(0, Number(seconds) || 0) * 1000); }, [seconds, auth.pending]);
  useEffect(() => {
    if (failure instanceof ApiError && failure.status === 429 && failure.retrySeconds !== undefined) {
      setDeadline(Date.now() + failure.retrySeconds * 1000);
    }
  }, [failure]);
  useEffect(() => { const timer = setInterval(() => setNow(Date.now()), 1000); return () => clearInterval(timer); }, []);
  const wait = Math.max(0, Math.ceil((deadline - now) / 1000));
  async function submit(event) {
    event.preventDefault(); if (busy || !/^[0-9]{6}$/.test(code)) return;
    try { await verify(code); } catch { /* Show provider failure; don't resend automatically. */ }
    finally { setCode(''); }
  }
  return <section>
    <p>الرمز اتبعت على {auth.pending?.masked_email}؛ زمن pending وOTP بيتراجع من السيرفر.</p>
    <form onSubmit={submit}><label>رمز البريد<input value={code} onChange={(e) => setCode(e.target.value.replace(/[^0-9]/g, '').slice(0, 6))} inputMode="numeric" autoComplete="one-time-code" required /></label><button disabled={busy}>تأكيد الدخول</button></form>
    <button disabled={busy || wait > 0 || failure?.code === 'OTP_RESEND_LIMIT' || failure?.code === 'OTP_SEND_LIMIT'} onClick={() => { if (!busy) resend().catch(() => {}); }}>إعادة إرسال {wait ? `بعد ${wait} ثانية` : ''}</button>
    {failure ? <p role="alert">{failure.message}</p> : null}
  </section>;
}

export function ProtectedContent({ children }) {
  const { auth, failure, restore } = useAuth();
  if (auth.phase === 'checking') return <p>بنتأكد من الجلسة… {failure ? <button onClick={restore}>جرّب تاني</button> : null}</p>;
  if (auth.phase === 'pending') return <OtpScreen />;
  if (auth.phase === 'guest') return <LoginScreen />;
  return children;
}

export function LogoutButton() {
  const { logout, busy } = useAuth();
  return <button disabled={busy} onClick={() => { logout().catch(() => {}); }}>تسجيل خروج الجهاز ده</button>;
}
