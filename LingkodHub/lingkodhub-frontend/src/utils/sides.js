/**
 * One account can have two sides: booking services (resident) and running a business (provider).
 * `user.sides` lists the ones it has, sign-up side first; admins have just ['admin'].
 * The side used last is remembered on this device, so signing in opens it again.
 */
const keyFor = (user) => `lingkodhub.side.${user.id}`;

export const SIDE_LABELS = {
  resident: 'Booking services',
  provider: 'My business',
  admin: 'Administrator',
};

const sidesOf = (user) => user?.sides ?? (user?.role ? [user.role] : []);

export const hasSide = (user, side) => sidesOf(user).includes(side);

/** The side to open after signing in: the last one used here if the account still has it, else the sign-up one. */
export const lastSide = (user) => {
  const sides = sidesOf(user);
  try {
    const saved = localStorage.getItem(keyFor(user));
    if (saved && sides.includes(saved)) return saved;
  } catch {
    // Private mode: fall back to the sign-up side.
  }
  return sides[0] ?? user.role;
};

export const rememberSide = (user, side) => {
  if (!user || sidesOf(user).length < 2) return;
  try { localStorage.setItem(keyFor(user), side); } catch { /* private mode */ }
};

/** The side a page belongs to, from its path (/resident/..., /provider/...), or null for shared pages. */
export const sideOfPath = (pathname) => {
  const match = /^\/(resident|provider|admin)(\/|$)/.exec(pathname ?? '');
  return match ? match[1] : null;
};

export const homeOf = (side) => `/${side}/dashboard`;
