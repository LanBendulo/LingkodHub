import { useId } from 'react';
import { Link } from 'react-router-dom';
import './Logo.css';

/**
 * The LingkodHub mark: a helper standing inside a home, on the brand-blue tile,
 * with an amber "hub" dot. The same drawing is in public/favicon.svg.
 */
export const LogoMark = ({ size = 36, className = '' }) => {
  const id = useId().replace(/:/g, '');
  return (
    <svg
      className={`lkh-mark ${className}`}
      width={size}
      height={size}
      viewBox="0 0 48 48"
      aria-hidden="true"
      focusable="false"
    >
      <defs>
        <linearGradient id={`lkh-g-${id}`} x1="0" y1="0" x2="48" y2="48" gradientUnits="userSpaceOnUse">
          <stop offset="0" stopColor="#3b82f6" />
          <stop offset="1" stopColor="#1d4ed8" />
        </linearGradient>
      </defs>
      <rect width="48" height="48" rx="13" fill={`url(#lkh-g-${id})`} />
      <path
        d="M11.5 22.5 24 12l12.5 10.5V35a2.5 2.5 0 0 1-2.5 2.5H14a2.5 2.5 0 0 1-2.5-2.5z"
        fill="none"
        stroke="#fff"
        strokeWidth="3.2"
        strokeLinejoin="round"
      />
      <circle cx="24" cy="24.6" r="3.6" fill="#fff" />
      <path d="M17.2 37.5c0-4.2 3-7.3 6.8-7.3s6.8 3.1 6.8 7.3z" fill="#fff" />
      <circle cx="37.5" cy="11" r="4.2" fill="#fbbf24" stroke="#2c69ef" strokeWidth="2" />
    </svg>
  );
};

/**
 * The full logo (mark + "LingkodHub" wordmark) used in every header, sidebar,
 * footer and printout. `tone="light"` is for dark backgrounds. `tag` adds a
 * small label after the name (e.g. "Admin"). Pass `to` to make it a link.
 */
const Logo = ({ to, tone = 'dark', size = 36, tag, label = 'LingkodHub home', className = '' }) => {
  const classes = `lkh-logo lkh-logo-${tone} ${className}`.trim();
  const content = (
    <>
      <LogoMark size={size} />
      <span className="lkh-word" style={{ fontSize: `${Math.round(size * 0.56)}px` }}>
        Lingkod<span className="lkh-hub">Hub</span>
      </span>
      {tag && <span className="lkh-tag">{tag}</span>}
    </>
  );

  return to
    ? <Link to={to} className={classes} aria-label={label}>{content}</Link>
    : <span className={classes}>{content}</span>;
};

export default Logo;
