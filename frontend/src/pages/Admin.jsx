import { useEffect, useState } from 'react';
import { api } from '../api.js';

export default function Admin() {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => { api.stats().then((r) => setRows(r.data)).catch((e) => setError(e.message)); }, []);

  return (
    <>
      <h1>Team overview</h1>
      {error && <p className="alert" role="alert">{error}</p>}
      {!rows && !error && <p className="muted">Loading…</p>}
      {rows && (
        <div className="card table-wrap">
          <table>
            <thead><tr><th>User</th><th>Email</th><th>To do</th><th>In progress</th><th>Done</th><th>Total</th></tr></thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.id}><td>{r.name}</td><td>{r.email}</td><td>{r.todo}</td><td>{r.in_progress}</td><td>{r.done}</td><td><strong>{r.total}</strong></td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}
