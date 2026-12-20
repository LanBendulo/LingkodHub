import { useState } from 'react';
import { Link, Navigate } from 'react-router-dom';
import { useAuth } from '../../../hooks/useAuth';
import { hasSide } from '../../../utils/sides';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import RegisterProvider from '../../public/RegisterProvider';
import '../../../components/account/Email.css';

/**
 * A resident adds a business to their account: the provider application without the account step.
 * Someone who already has a business side is sent to it. Applying needs a confirmed email (the API refuses it
 * otherwise), so until then this page says so instead of showing a form that can't be sent.
 */
const BecomeProvider = () => {
  const { user } = useAuth();
  // Checked once: after submitting, the account has a provider side and the result screen must stay.
  const [alreadyProvider] = useState(() => hasSide(user, 'provider'));
  if (alreadyProvider) return <Navigate to="/provider/dashboard" replace />;
  if (user?.emailVerified === false) {
    return (
      <MarketplaceLayout>
        <div className="container">
          <div className="em-gate">
            <span className="em-gate-icon"><i className="bi bi-envelope-exclamation" aria-hidden="true"></i></span>
            <h1>Confirm your email first</h1>
            <p>
              Residents and LingkodHub reach businesses by email, so applying as a provider needs a confirmed email.
              Open the link we sent to <strong>{user.email}</strong>, or use the yellow bar above to get a new one.
            </p>
            <Link to="/resident/dashboard" className="em-btn">Back to home</Link>
          </div>
        </div>
      </MarketplaceLayout>
    );
  }
  return <RegisterProvider upgrade />;
};

export default BecomeProvider;
