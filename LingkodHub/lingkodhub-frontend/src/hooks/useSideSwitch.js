import { useAuth } from './useAuth';
import { useNotifications } from './useNotifications';
import { hasSide, homeOf } from '../utils/sides';

// `short` is the side's name, for the narrow sidebar button ("Switch to" above it).
const SWITCHES = {
  provider: { label: 'Switch to my business', short: 'My business', icon: 'bi-shop' },
  resident: { label: 'Switch to booking services', short: 'Booking services', icon: 'bi-house-door' },
};

/**
 * The button that moves a two-sided account to its other side, or null when the account has one side.
 * `dot` is true when the other side has unread notifications or messages.
 */
export const useSideSwitch = (currentSide) => {
  const { user } = useAuth();
  const { unreadBySide } = useNotifications();
  const other = currentSide === 'provider' ? 'resident' : 'provider';
  if (!hasSide(user, other)) return null;
  const unread = unreadBySide?.[other] ?? 0;
  return {
    ...SWITCHES[other],
    to: homeOf(other),
    side: other,
    dot: unread > 0,
    dotLabel: unread > 0 ? `${unread} new on the other side` : undefined,
  };
};
