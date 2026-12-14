import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import LoadingSpinner from './LoadingSpinner';

/**
 * Wraps routes that need a logged-in user with a given role.
 * - Not logged in: go to /login (and come back here after logging in).
 * - Logged in with another role: go to that user's own dashboard.
 * The backend checks roles too; this only keeps users out of pages they can't use.
 */
const ProtectedRoute = ({ role }) => {
  const { user, loading } = useAuth();
  const location = useLocation();

  if (loading) {
    return <LoadingSpinner text="Checking your session..." />;
  }

  if (!user) {
    return <Navigate to="/login" replace state={{ from: location }} />;
  }

  if (role && user.role !== role) {
    return <Navigate to={`/${user.role}/dashboard`} replace />;
  }

  return <Outlet />;
};

export default ProtectedRoute;
