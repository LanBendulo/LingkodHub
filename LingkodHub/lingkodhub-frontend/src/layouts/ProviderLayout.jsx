import { useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import api from '../api/client';
import { useRefreshSignal } from '../hooks/useRefreshSignal';
import { useSideSwitch } from '../hooks/useSideSwitch';
import { useAuth } from '../hooks/useAuth';
import { hasSide } from '../utils/sides';
import PortalLayout from './PortalLayout';

const SEARCHES = [
  { label: 'Requests and jobs', icon: 'bi-inbox', path: '/provider/requests' },
];

const ACTIONS = [
  { label: 'Answer new requests', icon: 'bi-inbox', path: '/provider/requests?tab=pending', keywords: 'accept decline pending' },
  { label: "Today's jobs", icon: 'bi-calendar-day', path: '/provider/todays-schedule', keywords: 'schedule start job' },
  { label: 'Set working hours and areas', icon: 'bi-clock', path: '/provider/schedule', keywords: 'barangay availability' },
  { label: 'Add or change services and prices', icon: 'bi-tools', path: '/provider/services', keywords: 'price rate' },
  { label: 'Edit business profile', icon: 'bi-shop', path: '/provider/profile', keywords: 'logo photo description' },
];

const ACCOUNT_LINKS = [
  { to: '/provider/profile', label: 'Business profile', icon: 'bi-shop' },
  { to: '/provider/notifications', label: 'Notifications', icon: 'bi-bell' },
];

// Shown to providers whose account can't book services yet.
const BOOK_TOO_LINK = { to: '/provider/book-services', label: 'Book services too', icon: 'bi-house-add' };

/** Shown on every provider page until an admin approves the business. */
const ApplicationBanner = ({ status, canBook }) => {
  if (status !== 'pending' && status !== 'rejected') return null;
  const pending = status === 'pending';
  return (
    <div className={`shl-banner ${pending ? 'is-pending' : 'is-rejected'}`} role="status">
      <i className={`bi ${pending ? 'bi-hourglass-split' : 'bi-x-circle'}`} aria-hidden="true"></i>
      <div>
        <strong>{pending ? 'Application under review' : 'Application not approved'}</strong>
        <span>
          {pending
            ? "An admin is checking your details, ID and selfie. Residents can't find or book you until it's approved."
            : 'Residents cannot find or book you. The reason is on your business profile.'}
          {canBook && pending && ' You can keep booking services meanwhile.'}
        </span>
      </div>
      <Link to="/provider/profile" className="shl-banner-link">Business profile</Link>
    </div>
  );
};

/** Provider portal frame: see PortalLayout. The requests badge counts requests waiting for an answer. */
const ProviderLayout = ({ children }) => {
  const location = useLocation();
  const [pendingRequests, setPendingRequests] = useState(0);
  const signal = useRefreshSignal();
  const { user } = useAuth();
  const sideSwitch = useSideSwitch('provider');
  const accountLinks = hasSide(user, 'resident') ? ACCOUNT_LINKS : [...ACCOUNT_LINKS, BOOK_TOO_LINK];

  // Checked again on every page change, after anything is saved and every minute, so the badge follows
  // accepts and declines and shows new requests.
  useEffect(() => {
    let cancelled = false;
    api.get('/provider/bookings', { params: { status: 'pending', per_page: 1 } })
      .then(({ data }) => { if (!cancelled) setPendingRequests(data.meta?.total ?? 0); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [location.pathname, signal]);

  const sections = [
    {
      title: 'Overview',
      items: [
        { path: '/provider/dashboard', label: 'Dashboard', icon: 'bi-grid-1x2', activeIcon: 'bi-grid-1x2-fill' },
        { path: '/provider/analytics', label: 'Analytics', icon: 'bi-graph-up-arrow' },
      ],
    },
    {
      title: 'Operations',
      items: [
        {
          path: '/provider/requests', label: 'Booking Requests', icon: 'bi-inbox', activeIcon: 'bi-inbox-fill',
          match: ['/provider/booking', '/provider/service-in-progress', '/provider/todays-schedule'],
          ...(pendingRequests > 0 ? { badge: pendingRequests, badgeLabel: `${pendingRequests} waiting for your answer` } : {}),
        },
        { path: '/provider/schedule', label: 'Working Hours & Areas', icon: 'bi-calendar-week', activeIcon: 'bi-calendar-week-fill', match: ['/provider/calendar'] },
        { path: '/provider/services', label: 'Services & Prices', icon: 'bi-tools' },
        { path: '/provider/messages', label: 'Messages', icon: 'bi-chat-dots', activeIcon: 'bi-chat-dots-fill' },
      ],
    },
    {
      title: 'Performance',
      items: [
        { path: '/provider/earnings', label: 'Earnings & Payouts', icon: 'bi-cash-coin' },
        { path: '/provider/reviews', label: 'Reviews & Ratings', icon: 'bi-star', activeIcon: 'bi-star-fill' },
      ],
    },
    {
      title: 'Account',
      items: [
        { path: '/provider/profile', label: 'Business Profile', icon: 'bi-shop' },
        { path: '/provider/notifications', label: 'Notifications', icon: 'bi-bell', activeIcon: 'bi-bell-fill' },
      ],
    },
  ];

  return (
    <PortalLayout
      homePath="/provider/dashboard"
      tag="Provider"
      roleName="Service provider"
      sections={sections}
      accountLinks={accountLinks}
      sideSwitch={sideSwitch}
      banner={<ApplicationBanner status={user?.providerStatus} canBook={hasSide(user, 'resident')} />}
      notificationsPath="/provider/notifications"
      searches={SEARCHES}
      actions={ACTIONS}
    >
      {children}
    </PortalLayout>
  );
};

export default ProviderLayout;
