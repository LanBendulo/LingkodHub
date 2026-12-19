import PortalLayout from './PortalLayout';
import { useAdminAttention } from '../hooks/useAdminAttention';

const SEARCHES = [
  { label: 'Bookings', icon: 'bi-calendar-check', path: '/admin/bookings' },
  { label: 'Providers', icon: 'bi-briefcase', path: '/admin/providers' },
  { label: 'Users', icon: 'bi-people', path: '/admin/users' },
];

const ACTIONS = [
  { label: 'Review provider applications', icon: 'bi-person-check', path: '/admin/providers', keywords: 'approve verify id selfie' },
  { label: 'Verify payments and refunds', icon: 'bi-wallet2', path: '/admin/payments', keywords: 'gcash receipt' },
  { label: 'Handle open disputes', icon: 'bi-flag', path: '/admin/disputes' },
  { label: 'Answer provider requests', icon: 'bi-inbox', path: '/admin/requests', keywords: 'business name change new service catalogue' },
  { label: 'Make a report', icon: 'bi-printer', path: '/admin/reports', keywords: 'pdf print' },
  { label: 'Change fees and booking rules', icon: 'bi-sliders', path: '/admin/settings', keywords: 'commission settings' },
];

const ACCOUNT_LINKS = [
  { to: '/admin/settings', label: 'Settings', icon: 'bi-gear' },
  { to: '/admin/notifications', label: 'Notifications', icon: 'bi-bell' },
];

/** Admin portal frame: see PortalLayout. Sidebar badges come from GET /admin/attention. */
const AdminLayout = ({ children }) => {
  const attention = useAdminAttention();
  const badge = (count, what) => (count > 0 ? { badge: count, badgeLabel: `${count} ${what}` } : {});
  const money = (attention?.payments ?? 0) + (attention?.refunds ?? 0);

  const sections = [
    {
      title: 'Overview',
      items: [
        { path: '/admin/dashboard', label: 'Dashboard', icon: 'bi-grid-1x2', activeIcon: 'bi-grid-1x2-fill' },
        { path: '/admin/analytics', label: 'Demand Analytics', icon: 'bi-graph-up-arrow' },
      ],
    },
    {
      title: 'Operations',
      items: [
        { path: '/admin/bookings', label: 'Booking Monitoring', icon: 'bi-calendar-check', activeIcon: 'bi-calendar-check-fill' },
        { path: '/admin/payments', label: 'Payments', icon: 'bi-wallet2', ...badge(money, 'to verify or refund') },
        { path: '/admin/disputes', label: 'Disputes', icon: 'bi-flag', activeIcon: 'bi-flag-fill', ...badge(attention?.disputes, 'open') },
        { path: '/admin/providers', label: 'Provider Management', icon: 'bi-briefcase', activeIcon: 'bi-briefcase-fill', ...badge(attention?.applications, 'to review') },
        { path: '/admin/requests', label: 'Provider Requests', icon: 'bi-inbox', activeIcon: 'bi-inbox-fill', ...badge(attention?.requests, 'waiting') },
        { path: '/admin/users', label: 'User Management', icon: 'bi-people', activeIcon: 'bi-people-fill' },
      ],
    },
    {
      title: 'Analytics',
      items: [
        { path: '/admin/reports', label: 'Reports', icon: 'bi-file-earmark-bar-graph', activeIcon: 'bi-file-earmark-bar-graph-fill' },
      ],
    },
    {
      title: 'System',
      items: [
        { path: '/admin/notifications', label: 'Notifications', icon: 'bi-bell', activeIcon: 'bi-bell-fill' },
        { path: '/admin/settings', label: 'Settings', icon: 'bi-gear', activeIcon: 'bi-gear-fill' },
      ],
    },
  ];

  return (
    <PortalLayout
      homePath="/admin/dashboard"
      tag="Admin"
      roleName="Administrator"
      sections={sections}
      accountLinks={ACCOUNT_LINKS}
      notificationsPath="/admin/notifications"
      searches={SEARCHES}
      actions={ACTIONS}
    >
      {children}
    </PortalLayout>
  );
};

export default AdminLayout;
