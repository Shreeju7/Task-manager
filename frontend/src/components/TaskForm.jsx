import { useState } from 'react';

export const STATUSES = ['todo', 'in-progress', 'done'];
export const PRIORITIES = ['low', 'medium', 'high'];

export default function TaskForm({ task, users, onSave, onCancel }) {
  const [form, setForm] = useState({
    title: task?.title ?? '',
    description: task?.description ?? '',
    status: task?.status ?? 'todo',
    priority: task?.priority ?? 'medium',
    due_date: task?.due_date ?? '',
    user_id: task?.user_id ?? '',
  });
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

  const validate = () => {
    const e = {};
    if (!form.title.trim()) e.title = 'Title is required';
    else if (form.title.trim().length > 150) e.title = 'Title must be 150 characters or fewer';
    if (form.description.length > 5000) e.description = 'Description must be 5000 characters or fewer';
    if (form.due_date && !/^\d{4}-\d{2}-\d{2}$/.test(form.due_date)) e.due_date = 'Use a valid date';
    return e;
  };

  const submit = async (ev) => {
    ev.preventDefault();
    const e = validate();
    setErrors(e);
    setFormError('');
    if (Object.keys(e).length) return;
    const payload = { ...form, title: form.title.trim(), due_date: form.due_date || null };
    if (!users) delete payload.user_id;                    // only admins pick an owner
    else if (!payload.user_id) delete payload.user_id;
    setBusy(true);
    try {
      await onSave(payload);
    } catch (err) {
      setErrors(err.details || {});
      setFormError(err.message);
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={submit} noValidate>
      <h2>{task ? 'Edit task' : 'New task'}</h2>
      {formError && <p className="alert" role="alert">{formError}</p>}
      <label>Title
        <input value={form.title} onChange={set('title')} maxLength={150} autoFocus />
        {errors.title && <small className="err">{errors.title}</small>}
      </label>
      <label>Description
        <textarea rows={3} value={form.description} onChange={set('description')} />
        {errors.description && <small className="err">{errors.description}</small>}
      </label>
      <div className="row">
        <label>Status
          <select value={form.status} onChange={set('status')}>{STATUSES.map((s) => <option key={s}>{s}</option>)}</select>
          {errors.status && <small className="err">{errors.status}</small>}
        </label>
        <label>Priority
          <select value={form.priority} onChange={set('priority')}>{PRIORITIES.map((s) => <option key={s}>{s}</option>)}</select>
        </label>
        <label>Due date
          <input type="date" value={form.due_date} onChange={set('due_date')} />
          {errors.due_date && <small className="err">{errors.due_date}</small>}
        </label>
        {users && (
          <label>Owner
            <select value={form.user_id} onChange={set('user_id')}>
              <option value="">Me</option>
              {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
            {errors.user_id && <small className="err">{errors.user_id}</small>}
          </label>
        )}
      </div>
      <div className="row end">
        <button type="button" className="ghost" onClick={onCancel}>Cancel</button>
        <button disabled={busy}>{busy ? 'Saving…' : task ? 'Save changes' : 'Add task'}</button>
      </div>
    </form>
  );
}
