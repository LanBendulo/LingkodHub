import { useCallback, useEffect, useState } from 'react';
import api, { tokenStorage } from '../api/client';
import { AuthContext } from './authContextObject';
import { initialsAvatar } from '../utils/avatar';

// Read it with useAuth() from hooks/useAuth.

// Adds the display fields the pages expect (e.g. avatar) to the user from the API.
// Without a photo, the avatar is an initials picture made locally (no outside service sees the name).
const toAppUser = (apiUser) => ({
  ...apiUser,
  avatar: apiUser.profilePhoto || initialsAvatar(apiUser.name),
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

  /**
   * Ends the session here first (so nothing else is sent with this token and the user isn't kept waiting),
   * then asks the backend to revoke the token. Never throws.
   */
  const logout = async () => {
    const token = tokenStorage.get();
    tokenStorage.clear();
    setUser(null);
    if (!token) return;
    try {
      await api.post('/logout', null, { headers: { Authorization: `Bearer ${token}` } });
    } catch {
      // Token already invalid or server unreachable: the local session is gone anyway.
    }
  };

  /** Replaces the signed-in user with the one the API returned after a profile, photo or email change. */
  const updateUser = (apiUser) => setUser(toAppUser(apiUser));

  /**
   * Loads the signed-in user again, for changes made by someone else (an admin approving the business).
   * Never throws: on failure the current user stays (an ended session is handled by the API client).
   */
  const refreshUser = useCallback(async () => {
    try {
      const { data } = await api.get('/me');
      setUser(toAppUser(data.data));
    } catch {
      // Offline or session ended: keep what we have.
    }
  }, []);

  const value = {
    user,
    login,
    registerResident,
    logout,
    updateUser,
    refreshUser,
    loading,
    isAuthenticated: !!user,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
};
