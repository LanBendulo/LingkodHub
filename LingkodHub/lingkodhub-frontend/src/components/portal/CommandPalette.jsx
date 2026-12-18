import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';

const norm = (text) => text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

/**
 * "Search or jump to" dialog for the admin and provider portals (Ctrl/⌘ K).
 * - searches: lists that can be searched, e.g. { label: 'Bookings', icon, path: '/admin/bookings' };
 *   typing "juan" offers "Bookings matching “juan”", which opens the list with ?q=juan.
 * - actions: shortcuts shown before anything is typed, e.g. { label, icon, path, hint }.
 * - pages: every sidebar page, { label, icon, path, section }.
 */
const CommandPalette = ({ open, onClose, searches = [], actions = [], pages = [] }) => {
  const navigate = useNavigate();
  const listId = useId();
  const listRef = useRef(null);
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(0);

  const groups = useMemo(() => {
    const q = query.trim();
    const n = norm(q);
    const match = (item) => !n || norm(`${item.label} ${item.section ?? ''} ${item.keywords ?? ''}`).includes(n);
    const result = [];
    const actionItems = actions.filter(match).map((a) => ({
      key: `a-${a.path}-${a.label}`, icon: a.icon, label: a.label, hint: a.hint, go: () => navigate(a.path),
    }));
    const pageItems = pages.filter(match).map((p) => ({
      key: `p-${p.path}`, icon: p.icon, label: p.label, hint: p.section, go: () => navigate(p.path),
    }));
    const searchGroup = q && {
      title: 'Search',
      items: searches.map((s) => ({
        key: `s-${s.path}`,
        icon: s.icon,
        label: <>{s.label} matching <strong>“{q}”</strong></>,
        hint: 'Search',
        go: () => navigate(`${s.path}?q=${encodeURIComponent(q)}`, { state: { paletteSearch: Date.now() } }),
      })),
    };
    // A page or shortcut whose name matches comes first; otherwise the search does.
    if (q && pageItems.length) result.push({ title: 'Pages', items: pageItems });
    if (actionItems.length) result.push({ title: 'Quick actions', items: actionItems });
    if (!q && pageItems.length) result.push({ title: 'Pages', items: pageItems });
    if (searchGroup) result.push(searchGroup);
    return result.filter((g) => g.items.length);
  }, [query, searches, actions, pages, navigate]);

  const flat = useMemo(() => groups.flatMap((g) => g.items), [groups]);
  const current = Math.min(active, Math.max(flat.length - 1, 0));

  // The field takes focus as soon as it opens (autoFocus); focus goes back to where it was on close.
  useEffect(() => {
    if (!open) return undefined;
    const previous = document.activeElement;
    return () => previous?.focus?.();
  }, [open]);

  useEffect(() => {
    listRef.current?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
  }, [current, open]);

  if (!open) return null;

  const close = () => {
    setQuery('');
    setActive(0);
    onClose();
  };

  const choose = (item) => {
    close();
    item.go();
  };

  const onKeyDown = (event) => {
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setActive(flat.length ? (current + 1) % flat.length : 0);
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActive(flat.length ? (current - 1 + flat.length) % flat.length : 0);
    } else if (event.key === 'Enter') {
      event.preventDefault();
      if (flat[current]) choose(flat[current]);
    } else if (event.key === 'Escape') {
      event.preventDefault();
      close();
    }
  };

  let index = -1;
  return (
    <div className="shl-palette-backdrop" onMouseDown={(e) => { if (e.target === e.currentTarget) close(); }}>
      <div className="shl-palette" role="dialog" aria-modal="true" aria-label="Search or jump to">
        <div className="shl-palette-field">
          <i className="bi bi-search" aria-hidden="true"></i>
          <input
            autoFocus
            type="text"
            value={query}
            onChange={(e) => { setQuery(e.target.value); setActive(0); }}
            onKeyDown={onKeyDown}
            placeholder={searches.length ? 'Search or jump to…' : 'Jump to a page…'}
            role="combobox"
            aria-expanded="true"
            aria-controls={listId}
            aria-activedescendant={flat[current] ? `${listId}-${current}` : undefined}
            aria-autocomplete="list"
            autoComplete="off"
            spellCheck="false"
          />
          <kbd className="shl-kbd">Esc</kbd>
        </div>

        <div className="shl-palette-list" id={listId} role="listbox" ref={listRef}>
          {flat.length === 0 && <p className="shl-palette-empty">No pages match “{query.trim()}”.</p>}
          {groups.map((group) => (
            <div key={group.title} role="presentation">
              <div className="shl-palette-group" role="presentation">{group.title}</div>
              {group.items.map((item) => {
                index += 1;
                const i = index;
                return (
                  <div
                    key={item.key}
                    id={`${listId}-${i}`}
                    role="option"
                    aria-selected={i === current}
                    className={`shl-palette-item ${i === current ? 'is-active' : ''}`}
                    onMouseMove={() => { if (i !== current) setActive(i); }}
                    onClick={() => choose(item)}
                  >
                    <span className="shl-palette-icon"><i className={`bi ${item.icon}`} aria-hidden="true"></i></span>
                    <span className="shl-palette-label">{item.label}</span>
                    {item.hint && <span className="shl-palette-hint">{item.hint}</span>}
                  </div>
                );
              })}
            </div>
          ))}
        </div>

        <div className="shl-palette-foot" aria-hidden="true">
          <span><kbd className="shl-kbd">↑</kbd><kbd className="shl-kbd">↓</kbd> to move</span>
          <span><kbd className="shl-kbd">Enter</kbd> to open</span>
          <span><kbd className="shl-kbd">Esc</kbd> to close</span>
        </div>
      </div>
    </div>
  );
};

export default CommandPalette;
