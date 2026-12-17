import { useCallback, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

/** Signs out (revokes the token on the server) and goes to the login page. Returns [signOut, signingOut]. */
export const useSignOut = () => {
  const { logout } = useAuth();
  const navigate = useNavigate();
  const [signingOut, setSigningOut] = useState(false);

  const signOut = useCallback(async () => {
    setSigningOut(true);
    await logout(); // never throws: clears the session locally even if the server can't be reached
    navigate('/login', { replace: true });
  }, [logout, navigate]);

  return [signOut, signingOut];
};
