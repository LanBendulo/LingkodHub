import { createContext, useContext, useState, useEffect } from 'react';
import api, { tokenStorage } from '../api/client';

const AuthContext = createContext(null);

export const useAuth = () => {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
};

// Adds the display fields the pages expect (e.g. avatar) to the user from the API.
const toAppUser = (apiUser) => ({
  ...apiUser,
  avatar:
    apiUser.profilePhoto ||
    `https://ui-avatars.com/api/?name=${encodeURIComponent(apiUser.name)}&background=2563eb&color=fff`,
});

export const AuthProvider = ({ children }) => {
  const [user, setUser] = useState(null);
  // Only "loading" while a stored token is being checked with the backend.
  const [loading, setLoading] = useState(() => !!tokenStorage.get());

  useEffect(() => {
    // Restore the session: if a token is stored, ask the backend who it belongs to.
    if (!tokenStorage.get()) return;
    api
      .get('/me')
      .then(({ data }) => setUser(toAppUser(data.data)))
      .catch(() => tokenStorage.clear()) // expired or revoked token
      .finally(() => setLoading(false));
  }, []);

  /** Logs in against the backend. Throws on failure (use getErrorMessage to display it). */
  const login = async (email, password) => {
    const { data } = await api.post('/login', { email, password });
    tokenStorage.set(data.token);
    const appUser = toAppUser(data.user);
    setUser(appUser);
    return appUser;
  };

  /**
   * Registers a resident and logs them in. `fields` uses the API's field names
   * (first_name, email, barangay, profile_photo, ...). Throws on failure.
   */
  const registerResident = async (fields) => {
    const body = new FormData();
    Object.entries(fields).forEach(([key, value]) => {
      if (value !== null && value !== undefined) body.append(key, value);
    });
    const { data } = await api.post('/register', body);
    tokenStorage.set(data.token);
    const appUser = toAppUser(data.user);
    setUser(appUser);
    return appUser;
  };

  const register = async (userData) => {
    // Used by provider registration, which is not connected to the backend yet:
    // the "account" only exists in this browser until the page is reloaded.
    const mockUser = {
      id: Date.now(),
      ...userData,
      avatar: `https://ui-avatars.com/api/?name=${userData.email}&background=2563eb&color=fff`,
    };
    setUser(mockUser);
    return mockUser;
  };

  const logout = async () => {
    try {
      await api.post('/logout');
    } catch {
      // Token already invalid or server unreachable: still log out locally.
    } finally {
      tokenStorage.clear();
      setUser(null);
    }
  };

  const updateProfile = (updates) => {
    // Not connected to the backend yet: changes last until the page is reloaded.
    setUser((current) => ({ ...current, ...updates }));
  };

  const value = {
    user,
    login,
    register,
    registerResident,
    logout,
    updateProfile,
    loading,
    isAuthenticated: !!user,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
};
