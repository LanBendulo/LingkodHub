import { useContext } from 'react';
import { AuthContext } from '../context/authContextObject';

/** { user, loading, isAuthenticated, login, registerResident, logout, updateUser } — see AuthProvider. */
export const useAuth = () => {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside AuthProvider');
  return context;
};
