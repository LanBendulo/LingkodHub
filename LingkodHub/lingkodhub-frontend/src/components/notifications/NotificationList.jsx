import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import { useNotifications } from '../../hooks/useNotifications';
import NotificationItem from './NotificationItem';
import './Notifications.css';

const PER_PAGE = 15;

/** Full notification list with All/Unread tabs, "mark all as read" and pages. Used by each role's Notifications page. */
const NotificationList = () => {
  const navigate = useNavigate();
  const { side, unreadCount, refresh, markRead, markAllRead } = useNotifications();
  const [filter, setFilter] = useState('all');
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
  const requestKey = `${filter}:${page}:${reloadKey}:${side}`;
  const [result, setResult] = useState({ key: null, items: [], meta: null, error: '' });
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let cancelled = false;
    api.get('/notifications', { params: { filter, page, per_page: PER_PAGE, ...(side ? { side } : {}) } })
      .then(({ data }) => { if (!cancelled) setResult({ key: requestKey, items: data.data, meta: data.meta, error: '' }); })
      .catch((err) => {
        if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: getErrorMessage(err, 'Could not load notifications.') }));
      });
    return () => { cancelled = true; };
  }, [filter, page, side, requestKey]);

  const loading = result.key !== requestKey;
  const items = result.items;
  const lastPage = result.meta?.lastPage ?? 1;

  // New notifications arrive through the bell's polling; reload this list when the unread count changes.
  const [seenUnread, setSeenUnread] = useState(unreadCount);
  if (seenUnread !== unreadCount) {
    setSeenUnread(unreadCount);
    setReloadKey((key) => key + 1);
  }

  const choose = (value) => { setFilter(value); setPage(1); };

  const openItem = async (item) => {
    if (!item.read) {
      try { await markRead(item.id); } catch { /* still open the page */ }
    }
    if (item.link) navigate(item.link);
  };

  const readAll = async () => {
    setBusy(true);
    try {
      await markAllRead();
      refresh();
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="nl-wrapper">
      <div className="nl-toolbar">
        <div className="nl-tabs" role="tablist" aria-label="Show">
          <button type="button" role="tab" aria-selected={filter === 'all'} className={filter === 'all' ? 'active' : ''} onClick={() => choose('all')}>
            All
          </button>
          <button type="button" role="tab" aria-selected={filter === 'unread'} className={filter === 'unread' ? 'active' : ''} onClick={() => choose('unread')}>
            Unread {unreadCount > 0 && <span className="nl-count">{unreadCount}</span>}
          </button>
        </div>
        <button type="button" className="nl-mark-all" onClick={readAll} disabled={busy || unreadCount === 0}>
          <i className="bi bi-check2-all"></i>
          Mark all as read
        </button>
      </div>

      <div className="nl-list" style={{ opacity: loading && items.length ? 0.6 : 1 }}>
        {result.error && !loading ? (
          <p className="nb-empty" style={{ color: '#dc2626' }}>{result.error}</p>
        ) : loading && items.length === 0 ? (
          <p className="nb-empty">Loading notifications…</p>
        ) : items.length === 0 ? (
          <p className="nb-empty nl-empty">
            <i className="bi bi-bell-slash"></i>
            {filter === 'unread' ? 'You have no unread notifications.' : 'You have no notifications yet.'}
          </p>
        ) : (
          items.map((item) => <NotificationItem key={item.id} item={item} onOpen={openItem} />)
        )}
      </div>

      {lastPage > 1 && (
        <div className="nl-pager">
          <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>
            <i className="bi bi-chevron-left"></i> Newer
          </button>
          <span>Page {page} of {lastPage}</span>
          <button type="button" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
            Older <i className="bi bi-chevron-right"></i>
          </button>
        </div>
      )}
    </div>
  );
};

export default NotificationList;
