import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth.jsx';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export default function AuthPage({ mode }) {
  const isRegister = mode === 'register';
  const { login, register } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [form, setForm] = useState({ name: '', email: '', password: '' });
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [busy, setBusy] = useState(false);

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

  const validate = () => {
    const e = {};
    if (isRegister && form.name.trim().length < 2) e.name = 'Enter your name (at least 2 characters)';
    if (!EMAIL_RE.test(form.email.trim())) e.email = 'Enter a valid email address';
    if (isRegister) {
      if (form.password.length < 8 || form.password.length > 72 || !/[A-Za-z]/.test(form.password) || !/\d/.test(form.password))
        e.password = 'Use 8–72 characters with at least one letter and one number';
    } else if (!form.password) e.password = 'Enter your password';
    return e;
  };

  const submit = async (ev) => {
    ev.preventDefault();
    const e = validate();
    setErrors(e);
    setFormError('');
    if (Object.keys(e).length) return;
    setBusy(true);
    try {
      await (isRegister ? register(form) : login({ email: form.email, password: form.password }));
      navigate(location.state?.from?.pathname || '/', { replace: true });
    } catch (err) {
      setErrors(err.details || {});
      setFormError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card auth" onSubmit={submit} noValidate>
      <h1>{isRegister ? 'Create your account' : 'Log in'}</h1>
      {formError && <p className="alert" role="alert">{formError}</p>}
      {isRegister && (
        <label>Name
          <input value={form.name} onChange={set('name')} autoComplete="name" />
          {errors.name && <small className="err">{errors.name}</small>}
        </label>
      )}
      <label>Email
        <input type="email" value={form.email} onChange={set('email')} autoComplete="email" />
        {errors.email && <small className="err">{errors.email}</small>}
      </label>
      <label>Password
        <input type="password" value={form.password} onChange={set('password')} autoComplete={isRegister ? 'new-password' : 'current-password'} />
        {errors.password && <small className="err">{errors.password}</small>}
      </label>
      <button disabled={busy}>{busy ? 'Please wait…' : isRegister ? 'Create account' : 'Log in'}</button>
      <p className="muted">
        {isRegister ? <>Already registered? <Link to="/login">Log in</Link></> : <>New here? <Link to="/register">Create an account</Link></>}
      </p>
    </form>
  );
}
