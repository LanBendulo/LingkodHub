import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingDate, formatDateTime, statusMeta } from '../../../utils/bookings';
import { initials, peso } from '../../../utils/providers';
import '../../../styles/data-tables.css';
import '../../../styles/cards-and-charts.css';

const TABS = [
  { id: '', label: 'All' },
  { id: 'active', label: 'Active' },
  { id: 'suspended', label: 'Suspended' },
  { id: 'inactive', label: 'Inactive' },
  { id: 'archived', label: 'Archived' },
];

const STATUS = {
  active: { label: 'Active', color: '#166534', bg: '#dcfce7' },
  suspended: { label: 'Suspended', color: '#991b1b', bg: '#fee2e2' },
  inactive: { label: 'Inactive', color: '#92400e', bg: '#fef3c7' },
  archived: { label: 'Archived', color: '#475569', bg: '#e2e8f0' },
};

const ROLE = { resident: 'Resident', provider: 'Provider', admin: 'Admin' };
// An account can be a resident and a provider at once ("Resident + Provider").
const sidesLabel = (user) => (user.sides?.length ? user.sides : [user.role]).map((side) => ROLE[side]).join(' + ');

const shortDate = (iso) => (iso ? new Date(iso).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—');

const Avatar = ({ user }) => (user.profilePhoto
  ? <img src={user.profilePhoto} alt="" style={{ width: 36, height: 36, borderRadius: '50%', objectFit: 'cover' }} />
  : (
    <span aria-hidden="true" style={{
      width: 36, height: 36, borderRadius: '50%', background: '#dbeafe', color: '#1e40af', fontWeight: 700,
      fontSize: '0.8125rem', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', flexShrink: 0,
    }}>{initials(user.name)}</span>
  ));

const StatusBadge = ({ status }) => {
  const s = STATUS[status] ?? STATUS.inactive;
  return <span className="pv-badge" style={{ color: s.color, background: s.bg }}>{s.label}</span>;
};

/** What the account has done on LingkodHub, in one line. */
const activity = (u) => {
  if (u.provider) return `${u.provider.completedJobs} job${u.provider.completedJobs === 1 ? '' : 's'} · ${peso(u.provider.earnings)} earned`;
  if (u.resident) return `${u.resident.bookings} booking${u.resident.bookings === 1 ? '' : 's'} · ${peso(u.resident.spent)} spent`;
  return '—';
};

/** One account in a dialog: details, status history, recent bookings, and the actions an admin can take. */
const UserDialog = ({ userId, onClose, onChanged }) => {
  const [user, setUser] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [action, setAction] = useState(null); // 'suspend' | 'archive' while asking for a reason
  const [reason, setReason] = useState('');
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    let cancelled = false;
    api.get(`/admin/users/${userId}`)
      .then(({ data }) => { if (!cancelled) setUser(data.data); })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load this account.')); });
    return () => { cancelled = true; };
  }, [userId]);

  const run = async (name, body = {}) => {
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post(`/admin/users/${userId}/${name}`, body);
      setUser(data.data);
      setAction(null);
      setReason('');
      onChanged(data.data, data.message);
    } catch (err) {
      setError(err.response?.data?.errors?.reason?.[0] ?? getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
  const consequences = user && (
    <ul style={{ margin: '0 0 0.75rem', paddingLeft: '1.25rem', fontSize: '0.875rem', color: '#334155' }}>
      <li>They are signed out on every device and can&apos;t log in{action === 'archive' ? ' (their email stays taken)' : ''}.</li>
      {user.provider && <li>{user.provider.businessName} disappears from search and can&apos;t get new requests.</li>}
      <li>
        {user.affected.cancellable > 0
          ? `${plural(user.affected.cancellable, 'request or accepted job that hasn\'t started is', 'requests and accepted jobs that haven\'t started are')} cancelled, and the ${user.provider && user.resident ? 'other person on each is' : user.provider ? 'residents are' : 'provider is'} notified. Paid bookings become refunds to make.`
          : 'They have no requests or upcoming jobs to cancel.'}
      </li>
      {user.affected.underWay > 0 && (
        <li style={{ color: '#92400e' }}>
          {plural(user.affected.underWay, 'job is', 'jobs are')} under way.{' '}
          {action === 'archive' ? 'Finish or cancel them in Booking Monitoring before archiving.' : 'They stay open: finish or cancel them in Booking Monitoring.'}
        </li>
      )}
    </ul>
  );

  return (
    <div className="pv-overlay" onClick={() => !saving && onClose()}>
      <div className="pv-modal" style={{ maxWidth: 640 }} onClick={(e) => e.stopPropagation()} role="dialog" aria-modal="true" aria-labelledby="um-title">
        {!user && !loadError && <div className="pv-loading">Loading…</div>}
        {loadError && <div className="pv-alert pv-alert-danger">{loadError}</div>}
        {user && (
          <>
            <div style={{ display: 'flex', gap: '0.75rem', alignItems: 'center', marginBottom: '1rem' }}>
              <Avatar user={user} />
              <div style={{ flex: 1, minWidth: 0 }}>
                <h3 id="um-title" style={{ margin: 0 }}>{user.provider?.businessName ?? user.name}</h3>
                <div className="pv-hint" style={{ marginTop: 0 }}>
                  {sidesLabel(user)}{user.provider ? ` · owner ${user.name}` : ''} · joined {shortDate(user.joinedAt)}
                </div>
              </div>
              <StatusBadge status={user.status} />
            </div>

            {user.status !== 'active' && user.statusReason && (
              <div className="pv-alert pv-alert-info">
                <strong>{STATUS[user.status]?.label ?? 'Changed'}</strong>
                {user.statusChangedBy ? ` by ${user.statusChangedBy}` : ''}{user.statusChangedAt ? `, ${formatDateTime(user.statusChangedAt)}` : ''}: {user.statusReason}
              </div>
            )}

            <dl className="pv-dl">
              <dt>Email</dt><dd>{user.email}</dd>
              <dt>Phone</dt><dd>{user.phone || '—'}</dd>
              {user.address && <><dt>Address</dt><dd>{user.address}</dd></>}
              <dt>Last active</dt><dd>{user.lastActiveAt ? formatDateTime(user.lastActiveAt) : 'Never logged in'}</dd>
              {user.resident && (
                <>
                  <dt>Bookings</dt>
                  <dd>
                    {user.resident.bookings} ({user.resident.completed} completed) · {peso(user.resident.spent)} spent
                    {user.resident.lateCancellations > 0 && ` · ${user.resident.lateCancellations} late cancellation${user.resident.lateCancellations === 1 ? '' : 's'}`}
                  </dd>
                </>
              )}
              {user.provider && (
                <>
                  <dt>Business</dt>
                  <dd>
                    {user.provider.businessName} · {user.provider.verificationStatus}{' '}
                    <Link to="/admin/providers" className="pv-link">Provider Management</Link>
                  </dd>
                  <dt>Jobs</dt><dd>{user.provider.completedJobs} completed · {peso(user.provider.earnings)} earned · {user.provider.openBookings} open</dd>
                </>
              )}
            </dl>

            {user.recentBookings.length > 0 && (
              <>
                <h4 style={{ fontSize: '0.875rem', fontWeight: 700, margin: '1rem 0 0.5rem', color: '#0f172a' }}>Recent bookings</h4>
                <table className="pv-table">
                  <tbody>
                    {user.recentBookings.map((b) => {
                      const badge = statusMeta(b.status);
                      return (
                        <tr key={b.id}>
                          <td>{b.reference}</td>
                          <td>{b.service.name}</td>
                          <td>{formatBookingDate(b.date)}</td>
                          <td><span className="pv-badge" style={{ color: badge.color, background: badge.bg }}>{badge.label}</span></td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </>
            )}

            {action && (
              <form
                style={{ marginTop: '1rem', padding: '1rem', border: '1px solid #fecaca', borderRadius: '0.75rem', background: '#fef2f2' }}
                onSubmit={(e) => { e.preventDefault(); run(action, { reason }); }}
                noValidate
              >
                <strong style={{ display: 'block', marginBottom: '0.5rem', color: '#991b1b' }}>
                  {action === 'suspend' ? 'Suspend this account?' : 'Archive this account?'}
                </strong>
                {consequences}
                <div className="pv-field">
                  <label htmlFor="um-reason">Reason (kept with the account for other admins)</label>
                  <textarea id="um-reason" className="pv-input" rows={3} maxLength={500} value={reason}
                    onChange={(e) => { setReason(e.target.value); setError(''); }} disabled={saving} autoFocus />
                </div>
                {error && <div className="pv-error">{error}</div>}
                <div className="pv-actions">
                  <button type="button" className="pv-button pv-outline" onClick={() => { setAction(null); setError(''); }} disabled={saving}>Back</button>
                  <button type="submit" className="pv-button pv-danger" disabled={saving || reason.trim().length < 5}>
                    {saving ? 'Saving…' : action === 'suspend' ? 'Suspend account' : 'Archive account'}
                  </button>
                </div>
              </form>
            )}

            {!action && (
              <>
                {error && <div className="pv-error" style={{ marginTop: '0.75rem' }}>{error}</div>}
                <div className="pv-actions" style={{ marginTop: '1.25rem', flexWrap: 'wrap' }}>
                  {user.can.restore && <button type="button" className="pv-button pv-primary" onClick={() => run('restore')} disabled={saving}>Restore</button>}
                  {user.can.reactivate && <button type="button" className="pv-button pv-primary" onClick={() => run('reactivate')} disabled={saving}>Reactivate</button>}
                  {user.can.suspend && <button type="button" className="pv-button pv-danger" onClick={() => setAction('suspend')} disabled={saving}>Suspend</button>}
                  {user.can.archive && <button type="button" className="pv-button pv-outline" onClick={() => setAction('archive')} disabled={saving}>Archive</button>}
                  {user.role === 'admin' && <span className="pv-hint" style={{ marginRight: 'auto' }}>Admin accounts can&apos;t be suspended or archived here.</span>}
                  <button type="button" className="pv-button pv-outline" onClick={onClose} disabled={saving}>Close</button>
                </div>
              </>
            )}
          </>
        )}
      </div>
    </div>
  );
};

/** Every account on LingkodHub, with suspend / reactivate / archive / restore for residents and providers. */
const UserManagement = () => {
  const [status, setStatus] = useState('');
  const [role, setRole] = useState('');
  const [params] = useSearchParams();
  // ?q= comes from the top bar search.
  const [search, setSearch] = useState(() => params.get('q') ?? '');
  const [q, setQ] = useState(() => (params.get('q') ?? '').trim());
  const [page, setPage] = useState(1);
  const [refresh, setRefresh] = useState(0);
  const [openId, setOpenId] = useState(null);
  const [notice, setNotice] = useState('');
  const key = JSON.stringify({ status, role, q, page, refresh });
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    const timer = setTimeout(() => { setQ(search.trim()); setPage(1); }, 350);
    return () => clearTimeout(timer);
  }, [search]);

  useEffect(() => {
    let cancelled = false;
    const params = Object.fromEntries(Object.entries({ status, role, q, page }).filter(([, v]) => v !== '' && v !== null));
    api.get('/admin/users', { params })
      .then(({ data }) => { if (!cancelled) setResult({ key, data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult((r) => ({ ...r, key, error: getErrorMessage(err, 'Could not load accounts.') })); });
    return () => { cancelled = true; };
  }, [status, role, q, page, key]);

  const data = result.data;
  const loading = result.key !== key;
  const counts = data?.meta.counts ?? {};
  const roles = data?.meta.roles ?? {};

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right"></i>
            <span>User Management</span>
          </div>
          <h1 className="page-title">User Management</h1>
          <p className="page-subtitle">Every resident, provider and admin account. Suspend, archive or bring accounts back.</p>
        </div>
      </div>

      {notice && <div className="pv-alert pv-alert-success" role="status"><i className="bi bi-check-circle me-1"></i>{notice}</div>}
      {result.error && <div className="pv-alert pv-alert-danger">{result.error}</div>}

      <div className="pv-stats">
        <div className="pv-stat"><div className="pv-stat-label">Residents</div><div className="pv-stat-value">{roles.resident ?? '—'}</div></div>
        <div className="pv-stat"><div className="pv-stat-label">Providers</div><div className="pv-stat-value">{roles.provider ?? '—'}</div></div>
        <div className="pv-stat"><div className="pv-stat-label">Admins</div><div className="pv-stat-value">{roles.admin ?? '—'}</div></div>
        <div className="pv-stat">
          <div className="pv-stat-label">Suspended</div>
          <div className="pv-stat-value">{data ? counts.suspended : '—'}</div>
          <div className="pv-stat-note">{data ? `${counts.archived} archived` : ''}</div>
        </div>
      </div>

      <section className="pv-card">
        <div style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap', alignItems: 'center', marginBottom: '1rem' }}>
          <div className="pv-range" role="group" aria-label="Status">
            {TABS.map((t) => (
              <button key={t.id || 'all'} type="button" className={status === t.id ? 'active' : ''} onClick={() => { setStatus(t.id); setPage(1); }}>
                {t.label}{data ? ` (${t.id ? counts[t.id] : counts.all})` : ''}
              </button>
            ))}
          </div>
          <select className="pv-input" style={{ width: 'auto' }} value={role} onChange={(e) => { setRole(e.target.value); setPage(1); }} aria-label="Role">
            <option value="">All roles</option>
            <option value="resident">Residents</option>
            <option value="provider">Providers</option>
            <option value="admin">Admins</option>
          </select>
          <input type="search" className="pv-input" style={{ flex: 1, minWidth: 220 }} placeholder="Search name, email or business…"
            value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Search accounts" />
        </div>

        {!data && loading && <div className="pv-loading">Loading…</div>}
        {data && data.data.length === 0 && <p className="pv-hint" style={{ textAlign: 'center', padding: '2rem 0' }}>No accounts match.</p>}
        {data && data.data.length > 0 && (
          <div style={{ overflowX: 'auto', opacity: loading ? 0.6 : 1 }}>
            <table className="pv-table">
              <thead>
                <tr>
                  <th>Account</th>
                  <th>Role</th>
                  <th>Joined</th>
                  <th>Activity</th>
                  <th>Last active</th>
                  <th>Status</th>
                  <th><span className="visually-hidden">Actions</span></th>
                </tr>
              </thead>
              <tbody>
                {data.data.map((u) => (
                  <tr key={u.id}>
                    <td>
                      <div style={{ display: 'flex', gap: '0.625rem', alignItems: 'center' }}>
                        <Avatar user={u} />
                        <div style={{ minWidth: 0 }}>
                          <div style={{ fontWeight: 600 }}>{u.name}</div>
                          <div className="pv-hint" style={{ marginTop: 0 }}>{u.email}</div>
                        </div>
                      </div>
                    </td>
                    <td>
                      {sidesLabel(u)}
                      {u.provider && <div className="pv-hint" style={{ marginTop: 0 }}>{u.provider.businessName}</div>}
                    </td>
                    <td>{shortDate(u.joinedAt)}</td>
                    <td>{activity(u)}</td>
                    <td>{u.lastActiveAt ? shortDate(u.lastActiveAt) : '—'}</td>
                    <td title={u.statusReason ?? undefined}><StatusBadge status={u.status} /></td>
                    <td><button type="button" className="pv-button pv-outline" onClick={() => { setOpenId(u.id); setNotice(''); }}>Manage</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {data && data.meta.last_page > 1 && (
          <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '1rem', marginTop: '1rem' }}>
            <button type="button" className="pv-button pv-outline" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span className="pv-hint" style={{ marginTop: 0 }}>Page {page} of {data.meta.last_page}</span>
            <button type="button" className="pv-button pv-outline" disabled={page >= data.meta.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        )}
      </section>

      {openId && (
        <UserDialog
          userId={openId}
          onClose={() => setOpenId(null)}
          onChanged={(_, message) => { setNotice(message); setRefresh((n) => n + 1); }}
        />
      )}
    </AdminLayout>
  );
};

export default UserManagement;
