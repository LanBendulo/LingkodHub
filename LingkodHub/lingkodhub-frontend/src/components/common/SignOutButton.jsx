import { useSignOut } from '../../hooks/useSignOut';
import './SignOutButton.css';

/** Visible "Sign out" button. variant: 'sidebar' (full width in a dark sidebar footer) or 'header' (inline in the dark resident top bar). */
const SignOutButton = ({ variant = 'sidebar' }) => {
  const [signOut, signingOut] = useSignOut();

  return (
    <button type="button" className={`signout-button is-${variant}`} onClick={signOut} disabled={signingOut}>
      <i className="bi bi-box-arrow-right"></i>
      <span className="signout-label">{signingOut ? 'Signing out…' : 'Sign out'}</span>
    </button>
  );
};

export default SignOutButton;
