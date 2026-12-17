import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import JobList from '../../../components/provider/JobList';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingDate, todayInDavao } from '../../../utils/bookings';
import { peso } from '../../../utils/providers';
import '../ProviderPages.css';
import '../../../styles/cards-and-charts.css';

// Jobs that are on (or were done on) the day; requests and cancelled bookings are left out.
const ON_SCHEDULE = 'confirmed,scheduled,in-progress,for-confirmation,disputed,completed';

const shiftDate = (date, days) => {
  const [y, m, d] = date.split('-').map(Number);
  const next = new Date(Date.UTC(y, m - 1, d + days));
  return next.toISOString().slice(0, 10);
};

/** The provider's accepted jobs for one day (today by default), with Start for jobs that are due. */
const TodaysSchedule = () => {
  const navigate = useNavigate();
  const today = todayInDavao();
  const [date, setDate] = useState(today);
  const [tick, setTick] = useState(0);
  const [result, setResult] = useState({ key: null, bookings: [], error: '' });
  const [busyId, setBusyId] = useState(null);
  const [actionError, setActionError] = useState('');
  const key = `${date}|${tick}`;

  useEffect(() => {
    let cancelled = false;
    api.get('/provider/bookings', { params: { from: date, to: date, status: ON_SCHEDULE, sort: 'date', per_page: 50 } })
      .then(({ data }) => { if (!cancelled) setResult({ key, bookings: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key, bookings: [], error: getErrorMessage(err, 'Could not load the schedule.') }); });
    return () => { cancelled = true; };
  }, [date, key]);

  const start = async (booking) => {
    setBusyId(booking.id);
    setActionError('');
    try {
      await api.post(`/provider/bookings/${booking.id}/start`);
      navigate(`/provider/booking/${booking.id}`);
    } catch (err) {
      setActionError(getErrorMessage(err));
      setTick((t) => t + 1);
    } finally {
      setBusyId(null);
    }
  };

  const loading = result.key !== key;
  const bookings = result.bookings;
  const remaining = bookings.filter((b) => ['confirmed', 'scheduled', 'in-progress'].includes(b.status)).length;
  const done = bookings.filter((b) => ['for-confirmation', 'disputed', 'completed'].includes(b.status));
  const value = bookings.reduce((sum, b) => sum + b.servicePrice, 0);
  const isToday = date === today;

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right"></i>
            <span>Schedule</span>
          </div>
          <h1 className="page-title">{isToday ? "Today's Schedule" : 'Schedule'}</h1>
          <p className="page-subtitle">{formatBookingDate(date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}</p>
        </div>
        <div className="header-actions-right" style={{ display: 'flex', gap: '0.5rem', alignItems: 'center' }}>
          <button type="button" className="pv-button pv-outline" onClick={() => setDate(shiftDate(date, -1))} aria-label="Previous day">
            <i className="bi bi-chevron-left"></i>
          </button>
          <input type="date" className="pv-input" style={{ width: 'auto' }} value={date} onChange={(e) => e.target.value && setDate(e.target.value)} aria-label="Day" />
          <button type="button" className="pv-button pv-outline" onClick={() => setDate(shiftDate(date, 1))} aria-label="Next day">
            <i className="bi bi-chevron-right"></i>
          </button>
          {!isToday && <button type="button" className="pv-button pv-primary" onClick={() => setDate(today)}>Today</button>}
        </div>
      </div>

      {result.error && <div className="pv-alert pv-alert-danger">{result.error}</div>}
      {actionError && <div className="pv-alert pv-alert-danger">{actionError}</div>}

      <div className="pv-stats">
        <div className="pv-stat">
          <div className="pv-stat-label"><i className="bi bi-calendar-check"></i> Jobs</div>
          <div className="pv-stat-value">{loading ? '…' : bookings.length}</div>
        </div>
        <div className="pv-stat">
          <div className="pv-stat-label"><i className="bi bi-hourglass-split"></i> Still to do</div>
          <div className="pv-stat-value">{loading ? '…' : remaining}</div>
        </div>
        <div className="pv-stat">
          <div className="pv-stat-label"><i className="bi bi-check2-all"></i> Done</div>
          <div className="pv-stat-value">{loading ? '…' : done.length}</div>
        </div>
        <div className="pv-stat">
          <div className="pv-stat-label"><i className="bi bi-cash-stack"></i> Value (your price)</div>
          <div className="pv-stat-value">{loading ? '…' : peso(value)}</div>
        </div>
      </div>

      <section className="pv-card">
        <div className="pv-card-head">
          <div>
            <h2><i className="bi bi-list-check"></i> Jobs</h2>
            <p className="pv-card-sub">Open a job to start it, add photos, change the price or mark it done.</p>
          </div>
        </div>
        {loading ? <p className="pv-loading">Loading…</p> : (
          <JobList bookings={bookings} onStart={start} busyId={busyId}
            empty={isToday ? 'No jobs today.' : 'No jobs on this day.'} />
        )}
      </section>
    </ProviderLayout>
  );
};

export default TodaysSchedule;
