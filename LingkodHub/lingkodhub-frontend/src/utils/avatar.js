import { initials } from './providers';

const escapeXml = (text) => text.replace(/[<>&'"]/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', "'": '&apos;', '"': '&quot;' }[c]));

/**
 * A default profile picture (initials on LingkodHub blue) made in the browser, as an image URL.
 * Used for people without a photo, so their names are never sent to an outside avatar service.
 */
export const initialsAvatar = (name) => {
  const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">'
    + '<rect width="128" height="128" fill="#2563eb"/>'
    + '<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#ffffff" '
    + 'font-family="Inter, Segoe UI, Arial, sans-serif" font-size="52" font-weight="600">'
    + `${escapeXml(initials(String(name ?? '')) || '?')}</text></svg>`;
  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
};
