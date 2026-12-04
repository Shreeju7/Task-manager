// The access token lives only in memory (not localStorage), so XSS cannot read a long-lived credential.
// The refresh token is an httpOnly cookie managed by the server; on a 401 we silently refresh once and retry.
const BASE = '/api';
let accessToken = null;
let refreshing = null;
let onAuthFail = () => {};

export class ApiError extends Error {
  constructor(status, message, details) {
    super(message);
    this.status = status;
    this.details = details || {};
  }
}

export const setAuthFailHandler = (fn) => { onAuthFail = fn; };

async function raw(path, { method = 'GET', body, auth = true, signal } = {}) {
  const headers = {};
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (auth && accessToken) headers.Authorization = `Bearer ${accessToken}`;
  let res;
  try {
    res = await fetch(BASE + path, {
      method, headers, signal, credentials: 'same-origin',
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch (e) {
    if (e.name === 'AbortError') throw e;
    throw new ApiError(0, 'Cannot reach the server. Check that the API is running.');
  }
  if (res.status === 204) return null;
  const data = await res.json().catch(() => null);
  if (!res.ok) throw new ApiError(res.status, data?.error?.message || `Request failed (${res.status})`, data?.error?.details);
  return data;
}

function refresh() {
  if (!refreshing) {
    refreshing = raw('/auth/refresh', { method: 'POST', auth: false })
      .then((d) => { accessToken = d.access_token; return d.user; })
      .finally(() => { refreshing = null; });
  }
  return refreshing;
}

async function request(path, opts = {}) {
  try {
    return await raw(path, opts);
  } catch (e) {
    if (e instanceof ApiError && e.status === 401 && opts.auth !== false) {
      try { await refresh(); } catch { accessToken = null; onAuthFail(); throw e; }
      return raw(path, opts);
    }
    throw e;
  }
}

const startSession = async (path, body) => {
  const d = await request(path, { method: 'POST', body, auth: false });
  accessToken = d.access_token;
  return d.user;
};

export const api = {
  login: (b) => startSession('/auth/login', b),
  register: (b) => startSession('/auth/register', b),
  restore: () => refresh(),
  logout: async () => { try { await request('/auth/logout', { method: 'POST', auth: false }); } finally { accessToken = null; } },
  listTasks: (params, signal) => request('/tasks?' + new URLSearchParams(params), { signal }),
  createTask: (body) => request('/tasks', { method: 'POST', body }),
  updateTask: (id, body) => request(`/tasks/${id}`, { method: 'PATCH', body }),
  deleteTask: (id) => request(`/tasks/${id}`, { method: 'DELETE' }),
  users: () => request('/users'),
  stats: () => request('/admin/stats'),
};
