import { useState } from 'react';
import { Navigate } from 'react-router-dom';
import { useAuth } from '../../../hooks/useAuth';
import { hasSide } from '../../../utils/sides';
import RegisterProvider from '../../public/RegisterProvider';

/**
 * A resident adds a business to their account: the provider application without the account step.
 * Someone who already has a business side is sent to it.
 */
const BecomeProvider = () => {
  const { user } = useAuth();
  // Checked once: after submitting, the account has a provider side and the result screen must stay.
  const [alreadyProvider] = useState(() => hasSide(user, 'provider'));
  if (alreadyProvider) return <Navigate to="/provider/dashboard" replace />;
  return <RegisterProvider upgrade />;
};

export default BecomeProvider;
