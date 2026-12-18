import { useEffect, useMemo, useState } from 'react';
import ProviderLayout from '../../../layouts/ProviderLayout';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingTime } from '../../../utils/bookings';
import DaysOffCard from './DaysOffCard';
import '../ProviderPages.css';
import './WorkingHours.css';

// Monday first; day numbers follow the server (0 = Sunday).
const DAYS = [
  { day: 1, name: 'Monday' }, { day: 2, name: 'Tuesday' }, { day: 3, name: 'Wednesday' }, { day: 4, name: 'Thursday' },
  { day: 5, name: 'Friday' }, { day: 6, name: 'Saturday' }, { day: 0, name: 'Sunday' },
];

const toMinutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

const timeOptions = (from, to) => {
  const times = [];
  for (let m = toMinutes(from); m <= toMinutes(to); m += 30) {
    times.push(`${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`);
  }
  return times;
};

const toForm = (data) => ({
  days: Object.fromEntries(DAYS.map(({ day }) => {
    const shift = data.hours.find((h) => h.day === day);
    return [day, shift ? { open: true, start: shift.start, end: shift.end } : { open: false, start: '08:00', end: '17:00' }];
  })),
  areas: data.serviceAreas,
});

/** The provider's weekly working hours, days off and the barangays they serve. Residents can only book inside these. */
const WorkingHours = () => {
  const [loaded, setLoaded] = useState(null); // { data, barangays }
  const [form, setForm] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [search, setSearch] = useState('');
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;
    Promise.all([api.get('/provider/schedule'), api.get('/barangays')])
      .then(([schedule, barangays]) => {
        if (cancelled) return;
        setLoaded({ data: schedule.data.data, barangays: barangays.data.data });
        setForm(toForm(schedule.data.data));
      })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load your schedule.')); });
    return () => { cancelled = true; };
  }, []);

  const districts = useMemo(() => {
    if (!loaded) return [];
    const term = search.trim().toLowerCase();
    const groups = {};
    loaded.barangays
      .filter((b) => !term || b.name.toLowerCase().includes(term) || (b.district ?? '').toLowerCase().includes(term))
      .forEach((b) => { (groups[b.district || 'Other'] ??= []).push(b.name); });
    return Object.entries(groups).sort(([a], [b]) => a.localeCompare(b));
  }, [loaded, search]);

  const limits = loaded?.data.limits ?? { earliest: '06:00', latest: '21:00' };
  const startTimes = timeOptions(limits.earliest, limits.latest).slice(0, -1);
  const endTimes = timeOptions(limits.earliest, limits.latest).slice(1);

  const setDay = (day, changes) => {
    setForm((prev) => ({ ...prev, days: { ...prev.days, [day]: { ...prev.days[day], ...changes } } }));
    setNotice('');
    setError('');
  };
  const copyMondayToWeekdays = () => {
    setForm((prev) => ({
      ...prev,
      days: { ...prev.days, ...Object.fromEntries([2, 3, 4, 5].map((d) => [d, { ...prev.days[1] }])) },
    }));
    setNotice('');
  };
  const toggleArea = (name) => {
    setForm((prev) => ({
      ...prev,
      areas: prev.areas.includes(name) ? prev.areas.filter((a) => a !== name) : [...prev.areas, name].sort(),
    }));
    setNotice('');
    setError('');
  };
  const setDistrict = (names, on) => {
    setForm((prev) => ({
      ...prev,
      areas: on ? [...new Set([...prev.areas, ...names])].sort() : prev.areas.filter((a) => !names.includes(a)),
    }));
    setNotice('');
  };

  const save = async () => {
    const hours = DAYS.filter(({ day }) => form.days[day].open)
      .map(({ day }) => ({ day, start: form.days[day].start, end: form.days[day].end }));
    const bad = DAYS.find(({ day }) => form.days[day].open && form.days[day].end <= form.days[day].start);
    if (bad) {
      setError(`${bad.name}: the closing time must be after the opening time.`);
      return;
    }
    if (form.areas.length === 0) {
      setError('Choose at least one barangay you serve.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const { data } = await api.put('/provider/schedule', { hours, service_areas: form.areas });
      setLoaded((prev) => ({ ...prev, data: data.data }));
      setForm(toForm(data.data));
      setNotice(data.message);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const openDays = form ? DAYS.filter(({ day }) => form.days[day].open).length : 0;

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right"></i>
            <span>Working Hours &amp; Areas</span>
          </div>
          <h1 className="page-title">Working Hours &amp; Areas</h1>
          <p className="page-subtitle">Residents can only book you on these days and times, in these barangays, outside your days off</p>
        </div>
      </div>

      {loadError && <div className="wh-alert wh-alert-danger">{loadError}</div>}
      {!form && !loadError && <div className="wh-empty">Loading…</div>}

      {form && (
        <div className="wh-layout">
          <div className="wh-col">
            <section className="wh-card">
              <div className="wh-card-head">
                <h2><i className="bi bi-clock"></i> Weekly hours</h2>
                <button type="button" className="wh-link" onClick={copyMondayToWeekdays} disabled={saving}>Copy Monday to Tue–Fri</button>
              </div>
              <p className="wh-hint">
                Bookings start on the hour within your hours (e.g. 8:00–17:00 offers 8:00 AM to 4:00 PM).
                Jobs already booked are not changed.
              </p>
              {DAYS.map(({ day, name }) => {
                const value = form.days[day];
                return (
                  <div key={day} className={`wh-day ${value.open ? '' : 'wh-day-off'}`}>
                    <label className="wh-day-name">
                      <input type="checkbox" checked={value.open} onChange={(e) => setDay(day, { open: e.target.checked })} disabled={saving} />
                      {name}
                    </label>
                    {value.open ? (
                      <div className="wh-times">
                        <select aria-label={`${name} opening time`} value={value.start} onChange={(e) => setDay(day, { start: e.target.value })} disabled={saving}>
                          {startTimes.map((t) => <option key={t} value={t}>{formatBookingTime(t)}</option>)}
                        </select>
                        <span>to</span>
                        <select aria-label={`${name} closing time`} value={value.end} onChange={(e) => setDay(day, { end: e.target.value })} disabled={saving}>
                          {endTimes.map((t) => <option key={t} value={t}>{formatBookingTime(t)}</option>)}
                        </select>
                      </div>
                    ) : (
                      <span className="wh-closed">Not working</span>
                    )}
                  </div>
                );
              })}
              {openDays === 0 && (
                <p className="wh-warning">
                  <i className="bi bi-info-circle"></i> With no working days set, residents can book you any day from 6:00 AM to 8:00 PM.
                </p>
              )}
            </section>

            <DaysOffCard
              daysOff={loaded.data.daysOff ?? []}
              onSaved={(data) => setLoaded((prev) => ({ ...prev, data: { ...prev.data, daysOff: data.daysOff } }))}
            />
          </div>

          <section className="wh-card">
            <div className="wh-card-head">
              <h2><i className="bi bi-geo-alt"></i> Service areas</h2>
              <span className="wh-count">{form.areas.length} selected</span>
            </div>
            <p className="wh-hint">Residents outside these barangays can&apos;t book you.</p>
            {form.areas.length > 0 && (
              <div className="wh-chips">
                {form.areas.map((name) => (
                  <button key={name} type="button" className="wh-chip" onClick={() => toggleArea(name)} disabled={saving} aria-label={`Remove ${name}`}>
                    {name} <i className="bi bi-x"></i>
                  </button>
                ))}
              </div>
            )}
            <input type="search" className="wh-search" placeholder="Search barangay or district" value={search}
              onChange={(e) => setSearch(e.target.value)} aria-label="Search barangays" />
            <div className="wh-areas">
              {districts.map(([district, names]) => {
                const all = names.every((n) => form.areas.includes(n));
                return (
                  <div key={district} className="wh-district">
                    <div className="wh-district-head">
                      <span>{district}</span>
                      <button type="button" className="wh-link" onClick={() => setDistrict(names, !all)} disabled={saving}>
                        {all ? 'Clear' : 'Select all'}
                      </button>
                    </div>
                    {names.map((name) => (
                      <label key={name} className="wh-area">
                        <input type="checkbox" checked={form.areas.includes(name)} onChange={() => toggleArea(name)} disabled={saving} />
                        {name}
                      </label>
                    ))}
                  </div>
                );
              })}
              {districts.length === 0 && <p className="wh-hint">No barangay matches &ldquo;{search}&rdquo;.</p>}
            </div>
          </section>

          <div className="wh-footer">
            {error && <div className="wh-alert wh-alert-danger">{error}</div>}
            {notice && <div className="wh-alert wh-alert-success"><i className="bi bi-check-circle"></i> {notice}</div>}
            <button type="button" className="wh-save" onClick={save} disabled={saving}>
              <i className="bi bi-save"></i> {saving ? 'Saving…' : 'Save changes'}
            </button>
          </div>
        </div>
      )}
    </ProviderLayout>
  );
};

export default WorkingHours;
