import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import { api, setAuthFailHandler } from './api.js';

const AuthContext = createContext(null);
export const useAuth = () => useContext(AuthContext);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    setAuthFailHandler(() => setUser(null));           // refresh failed → back to login
    api.restore().then(setUser).catch(() => setUser(null)).finally(() => setLoading(false));
  }, []);

  const value = useMemo(() => ({
    user, loading,
    isAdmin: user?.role === 'admin',
    login: async (b) => setUser(await api.login(b)),
    register: async (b) => setUser(await api.register(b)),
    logout: async () => { await api.logout().catch(() => {}); setUser(null); },
  }), [user, loading]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
