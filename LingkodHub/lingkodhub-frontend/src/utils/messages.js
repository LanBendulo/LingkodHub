const ZONE = 'Asia/Manila';

const dayKey = (date) => new Intl.DateTimeFormat('en-CA', { timeZone: ZONE }).format(date);

/** "Today", "Yesterday" or "Mon, Dec 14" (Davao time). */
export const formatMessageDay = (iso) => {
  const date = new Date(iso);
  const now = new Date();
  if (dayKey(date) === dayKey(now)) return 'Today';
  if (dayKey(date) === dayKey(new Date(now.getTime() - 86400000))) return 'Yesterday';
  return date.toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric', timeZone: ZONE });
};

/** "2:05 PM" (Davao time). */
export const formatMessageTime = (iso) =>
  new Date(iso).toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit', timeZone: ZONE });
