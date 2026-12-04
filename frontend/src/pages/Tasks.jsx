import { useCallback, useEffect, useState } from 'react';
import { api } from '../api.js';
import { useAuth } from '../auth.jsx';
import TaskForm, { STATUSES } from '../components/TaskForm.jsx';

export default function Tasks() {
  const { isAdmin } = useAuth();
  const [tasks, setTasks] = useState([]);
  const [meta, setMeta] = useState({ page: 1, total_pages: 1, total: 0 });
  const [status, setStatus] = useState('');
  const [owner, setOwner] = useState('');
  const [page, setPage] = useState(1);
  const [users, setUsers] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [editing, setEditing] = useState(null);   // null | 'new' | task
  const [reload, setReload] = useState(0);

  useEffect(() => { if (isAdmin) api.users().then((r) => setUsers(r.data)).catch(() => {}); }, [isAdmin]);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError('');
    const params = { page, per_page: 10 };
    if (status) params.status = status;
    if (isAdmin && owner) params.owner_id = owner;
    api.listTasks(params, ctrl.signal)
      .then((r) => { setTasks(r.data); setMeta(r.meta); if (page > r.meta.total_pages) setPage(r.meta.total_pages); })
      .catch((e) => { if (e.name !== 'AbortError') setError(e.message); })
      .finally(() => { if (!ctrl.signal.aborted) setLoading(false); });
    return () => ctrl.abort();
  }, [page, status, owner, isAdmin, reload]);

  const refresh = () => setReload((n) => n + 1);

  const save = async (payload) => {
    if (editing === 'new') await api.createTask(payload);
    else await api.updateTask(editing.id, payload);
    setEditing(null);
    refresh();
  };

  const changeStatus = async (task, next) => {
    const prev = tasks;
    setTasks(tasks.map((t) => (t.id === task.id ? { ...t, status: next } : t)));   // optimistic
    try { await api.updateTask(task.id, { status: next }); refresh(); }
    catch (e) { setTasks(prev); setError(e.message); }
  };

  const remove = async (task) => {
    if (!window.confirm(`Delete "${task.title}"? This cannot be undone.`)) return;
    try { await api.deleteTask(task.id); refresh(); } catch (e) { setError(e.message); }
  };

  const overdue = (t) => t.due_date && t.status !== 'done' && t.due_date < new Date().toISOString().slice(0, 10);

  return (
    <>
      <div className="row toolbar">
        <h1>{isAdmin ? 'All tasks' : 'My tasks'}</h1>
        <span className="grow" />
        <label className="inline">Status
          <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }}>
            <option value="">All</option>{STATUSES.map((s) => <option key={s}>{s}</option>)}
          </select>
        </label>
        {isAdmin && users && (
          <label className="inline">Owner
            <select value={owner} onChange={(e) => { setOwner(e.target.value); setPage(1); }}>
              <option value="">Everyone</option>{users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          </label>
        )}
        <button onClick={() => setEditing('new')}>Add task</button>
      </div>

      {editing && <TaskForm task={editing === 'new' ? null : editing} users={isAdmin ? users : null} onSave={save} onCancel={() => setEditing(null)} />}
      {error && <p className="alert" role="alert">{error} <button className="link" onClick={refresh}>Try again</button></p>}

      <div className="card table-wrap" aria-busy={loading}>
        {loading && !tasks.length ? <p className="muted pad">Loading tasks…</p>
          : !tasks.length && !error ? <p className="muted pad">{status ? `No ${status} tasks.` : 'No tasks yet. Add your first task to get started.'}</p>
          : (
            <table className={loading ? 'dim' : ''}>
              <thead><tr><th>Title</th>{isAdmin && <th>Owner</th>}<th>Status</th><th>Priority</th><th>Due</th><th /></tr></thead>
              <tbody>
                {tasks.map((t) => (
                  <tr key={t.id}>
                    <td><strong>{t.title}</strong>{t.description && <div className="muted small">{t.description}</div>}</td>
                    {isAdmin && <td>{t.owner_name}</td>}
                    <td>
                      <select value={t.status} aria-label={`Status of ${t.title}`} onChange={(e) => changeStatus(t, e.target.value)}>
                        {STATUSES.map((s) => <option key={s}>{s}</option>)}
                      </select>
                    </td>
                    <td><span className={`pill ${t.priority}`}>{t.priority}</span></td>
                    <td className={overdue(t) ? 'late' : ''}>{t.due_date || '—'}{overdue(t) && ' (overdue)'}</td>
                    <td className="actions">
                      <button className="ghost" onClick={() => setEditing(t)}>Edit</button>
                      <button className="ghost danger" onClick={() => remove(t)}>Delete</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
      </div>

      <div className="row pager">
        <button className="ghost" disabled={page <= 1 || loading} onClick={() => setPage(page - 1)}>Previous</button>
        <span className="muted">Page {meta.page} of {meta.total_pages} · {meta.total} task{meta.total === 1 ? '' : 's'}</span>
        <button className="ghost" disabled={page >= meta.total_pages || loading} onClick={() => setPage(page + 1)}>Next</button>
      </div>
    </>
  );
}
