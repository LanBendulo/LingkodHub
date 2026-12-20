import { useEffect } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import { hasSide, homeOf, lastSide, rememberSide } from '../../utils/sides';
import LoadingSpinner from './LoadingSpinner';

/**
 * Wraps routes that need a logged-in user with a given side of their account (resident, provider or admin).
 * - Not logged in: go to /login (and come back here after logging in).
 * - Logged in without that side: go to the home page of a side they have.
 * Opening a side remembers it, so the next sign-in starts there.
 * The backend checks sides too; this only keeps users out of pages they can't use.
 */
const ProtectedRoute = ({ role }) => {
  const { user, loading } = useAuth();
  const location = useLocation();
  const allowed = !!user && (!role || hasSide(user, role));

  useEffect(() => {
    if (allowed && role) rememberSide(user, role);
  }, [allowed, role, user]);

  if (loading) {
    return <LoadingSpinner text="Checking your session..." />;
  }

  if (!user) {
    return <Navigate to="/login" replace state={{ from: location }} />;
  }

  if (!allowed) {
    return <Navigate to={homeOf(lastSide(user))} replace />;
  }

  return <Outlet />;
};

export default ProtectedRoute;
