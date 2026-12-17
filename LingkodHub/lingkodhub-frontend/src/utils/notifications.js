/** Icon colours for each notification tone (matches the status colours used elsewhere). */
export const TONE_COLORS = {
  primary: { color: '#2563eb', bg: 'rgba(37, 99, 235, 0.1)' },
  success: { color: '#059669', bg: 'rgba(16, 185, 129, 0.12)' },
  warning: { color: '#d97706', bg: 'rgba(245, 158, 11, 0.14)' },
  danger: { color: '#dc2626', bg: 'rgba(220, 38, 38, 0.1)' },
  info: { color: '#0891b2', bg: 'rgba(6, 182, 212, 0.12)' },
  secondary: { color: '#64748b', bg: 'rgba(100, 116, 139, 0.12)' },
};

export const toneColors = (tone) => TONE_COLORS[tone] ?? TONE_COLORS.primary;

/** "Just now", "5 min ago", "3 hr ago", "Yesterday", "4 days ago", then the date. */
export const timeAgo = (iso, now = Date.now()) => {
  if (!iso) return '';
  const seconds = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));
  if (seconds < 60) return 'Just now';
  const minutes = Math.round(seconds / 60);
  if (minutes < 60) return `${minutes} min ago`;
  const hours = Math.round(minutes / 60);
  if (hours < 24) return `${hours} hr ago`;
  const days = Math.round(hours / 24);
  if (days === 1) return 'Yesterday';
  if (days < 7) return `${days} days ago`;
  return new Date(iso).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'Asia/Manila' });
};

/** Where "View all" goes for each role. */
export const notificationsPath = (role) => `/${role}/notifications`;
