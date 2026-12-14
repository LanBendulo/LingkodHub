import { useEffect, useState } from 'react';
import api from '../../api/client';

const MESSAGES = {
  pending: {
    className: 'alert-warning',
    icon: 'bi-clock-history',
    title: 'Your application is under review',
    text: 'An administrator is checking your details and ID. You can explore your dashboard, but residents cannot book you until you are approved.',
  },
  rejected: {
    className: 'alert-danger',
    icon: 'bi-x-circle',
    title: 'Your application was not approved',
    text: 'Please contact the LingkodHub administrator for details.',
  },
};

/** Shows the logged-in provider's verification status until they are approved. */
const VerificationStatusBanner = () => {
  const [profile, setProfile] = useState(null);

  useEffect(() => {
    let cancelled = false;
    api
      .get('/provider/profile')
      .then(({ data }) => !cancelled && setProfile(data.data))
      .catch(() => {}); // the banner is optional; the dashboard still works without it
    return () => {
      cancelled = true;
    };
  }, []);

  const message = profile && MESSAGES[profile.verificationStatus];
  if (!message) return null; // approved (or not loaded): nothing to show

  const remarks = profile.application?.remarks;

  return (
    <div className={`alert ${message.className} d-flex align-items-start gap-3`} role="status">
      <i className={`bi ${message.icon} fs-4`}></i>
      <div>
        <strong>{message.title}</strong>
        <div>{message.text}</div>
        {remarks && <div className="mt-1 small">Administrator note: {remarks}</div>}
      </div>
    </div>
  );
};

export default VerificationStatusBanner;
