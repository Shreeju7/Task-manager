import { Navigate, Route, Routes, useLocation, Link } from 'react-router-dom';
import { useAuth } from './auth.jsx';
import AuthPage from './pages/AuthPage.jsx';
import Tasks from './pages/Tasks.jsx';
import Admin from './pages/Admin.jsx';

function RequireAuth({ children, admin = false }) {
  const { user, loading, isAdmin } = useAuth();
  const location = useLocation();
  if (loading) return <p className="center muted">Loading…</p>;
  if (!user) return <Navigate to="/login" replace state={{ from: location }} />;
  if (admin && !isAdmin) return <Navigate to="/" replace />;   // admin-only route hidden from regular users
  return children;
}

function Shell({ children }) {
  const { user, isAdmin, logout } = useAuth();
  return (
    <>
      <header className="bar">
        <strong>Task Manager</strong>
        <nav>
          <Link to="/">Tasks</Link>
          {isAdmin && <Link to="/admin">Team overview</Link>}
        </nav>
        <span className="grow" />
        <span className="muted">{user.name}{isAdmin && ' (admin)'}</span>
        <button className="ghost" onClick={logout}>Log out</button>
      </header>
      <main>{children}</main>
    </>
  );
}

export default function App() {
  const { user } = useAuth();
  return (
    <Routes>
      <Route path="/login" element={user ? <Navigate to="/" replace /> : <AuthPage mode="login" />} />
      <Route path="/register" element={user ? <Navigate to="/" replace /> : <AuthPage mode="register" />} />
      <Route path="/" element={<RequireAuth><Shell><Tasks /></Shell></RequireAuth>} />
      <Route path="/admin" element={<RequireAuth admin><Shell><Admin /></Shell></RequireAuth>} />
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
