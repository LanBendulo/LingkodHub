import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../../api/client';
import '../../../styles/job-times.css';

const FLAGS = {
  slower: { label: 'Takes longer', icon: 'bi-exclamation-triangle-fill', hint: 'Jobs usually run past the time bookings block, so they can run into the next booking.' },
  faster: { label: 'Much quicker', icon: 'bi-lightning-charge-fill', hint: 'Jobs usually take half the blocked time or less, so providers lose free time.' },
  ok: { label: 'About right', icon: 'bi-check-circle-fill', hint: 'Real times fit the estimate.' },
};

const firstError = (err) => {
  const errors = err.response?.data?.errors;
  return errors ? Object.values(errors)[0][0] : getErrorMessage(err);
};

/** Starting values for a new estimate around the typical real time: from about two-thirds of it up to the next step. */
const proposal = (row, steps) => {
  const minutes = steps.map((s) => s.minutes);
  const to = minutes.find((m) => m >= row.typicalMinutes) ?? minutes[minutes.length - 1];
  const from = [...minutes].reverse().find((m) => m <= row.typicalMinutes * 0.67 && m < to) ?? minutes[0];
  return { from, to };
};

const labelFor = (steps, minutes) => steps.find((s) => s.minutes === minutes)?.label ?? `${minutes} mins`;

/** Like the catalogue's labels: "30–45 mins", "1–2 hours", "45 mins–1 hour". */
const rangeLabel = (steps, from, to) => {
  if (from >= to) return labelFor(steps, to);
  const [a, aUnit] = labelFor(steps, from).split(' ');
  const [b, bUnit] = labelFor(steps, to).split(' ');
  return (aUnit === bUnit || (aUnit !== 'mins' && bUnit !== 'mins')) ? `${a}–${b} ${bUnit === 'hour' ? 'hours' : bUnit}` : `${a} ${aUnit}–${b} ${bUnit}`;
};

const EstimateDialog = ({ row, steps, onClose, onSaved }) => {
  const [range, setRange] = useState(() => proposal(row, steps));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const per = row.priceUnit ? ` per ${row.priceUnit}` : '';

  const save = async (e) => {
    e.preventDefault();
    if (range.from > range.to) {
      setError('The longest time must be at least the shortest time.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const { data } = await api.patch(`/admin/services/${row.id}/estimate`, { duration_from: range.from, duration_to: range.to });
      onSaved(data.message);
    } catch (err) {
      setError(firstError(err));
      setSaving(false);
    }
  };

  const select = (field, id, label) => (
    <div className="pv-field">
      <label htmlFor={id}>{label}</label>
      <select id={id} className="pv-input" value={range[field]} disabled={saving}
        onChange={(e) => { setRange((r) => ({ ...r, [field]: Number(e.target.value) })); setError(''); }}>
        {steps.map((s) => <option key={s.minutes} value={s.minutes}>{s.label}</option>)}
      </select>
    </div>
  );

  return (
    <div className="pv-overlay" onClick={() => !saving && onClose()}>
      <form className="pv-modal" onClick={(e) => e.stopPropagation()} onSubmit={save} noValidate role="dialog" aria-modal="true" aria-labelledby="jt-estimate-title">
        <h3 id="jt-estimate-title">Change estimate: {row.name}</h3>
        <div className="pv-form">
          <p className="pv-hint" style={{ marginTop: 0 }}>
            Now {row.estimate}{per}, so bookings block {labelFor(steps, row.blockMinutes)}{per}.
            Jobs usually take {row.typicalLabel}{per} ({row.jobs} finished job{row.jobs === 1 ? '' : 's'}, {row.providers} provider{row.providers === 1 ? '' : 's'}).
          </p>
          <div className="jt-pair">
            {select('from', 'jt-from', `Shortest${per}`)}
            {select('to', 'jt-to', `Longest${per}`)}
          </div>
          <div className="jt-preview">
            Residents will see <strong>{rangeLabel(steps, range.from, range.to)}{per}</strong>. New bookings block the longest time
            ({labelFor(steps, range.to)}{per}) unless the provider set their own usual time, which can be half to double that.
            Jobs already booked keep their time.
          </div>
          {error && <div className="pv-error">{error}</div>}
          <div className="pv-actions">
            <button type="button" className="pv-button pv-outline" onClick={onClose} disabled={saving}>Cancel</button>
            <button type="submit" className="pv-button pv-primary" disabled={saving}>{saving ? 'Saving…' : 'Save estimate'}</button>
          </div>
        </div>
      </form>
    </div>
  );
};

/** Admin Reports: how long jobs really take (all completed jobs so far) against the catalogue estimates. */
const JobTimesCard = () => {
  const [payload, setPayload] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [editing, setEditing] = useState(null);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    let cancelled = false;
    api.get('/admin/job-times')
      .then(({ data }) => { if (!cancelled) { setPayload(data); setError(''); } })
      .catch((err) => { if (!cancelled) setError(getErrorMessage(err, 'Could not load job times.')); });
    return () => { cancelled = true; };
  }, [reload]);

  const rows = payload?.data ?? [];
  const meta = payload?.meta;
  const flagged = rows.filter((r) => r.flag === 'slower' || r.flag === 'faster').length;

  return (
    <section className="pv-card" aria-labelledby="jt-heading">
      <div className="pv-card-head">
        <div>
          <h2 id="jt-heading"><i className="bi bi-stopwatch"></i> Job times</h2>
          <p className="pv-card-sub">
            How long jobs really take, from Start to Mark as done, against the catalogue estimates. All completed jobs so far, not just this period.
          </p>
        </div>
      </div>
      {error && <div className="pv-alert pv-alert-danger" role="alert">{error}</div>}
      {notice && <div className="pv-alert pv-alert-success"><i className="bi bi-check-circle me-1"></i>{notice}</div>}
      {!payload && !error && <div className="pv-loading">Loading…</div>}
      {payload && rows.length === 0 && (
        <p className="pv-hint">No timed jobs yet. Times appear here once providers start and finish jobs.</p>
      )}
      {rows.length > 0 && (
        <>
          <p className="pv-hint" style={{ marginTop: 0 }}>
            {meta.timedJobs} timed job{meta.timedJobs === 1 ? '' : 's'} across {rows.length} service{rows.length === 1 ? '' : 's'}.
            {' '}{flagged > 0 ? `${flagged} estimate${flagged === 1 ? ' looks' : 's look'} wrong.` : 'No estimate looks wrong so far.'}
            {' '}A service is checked once it has {meta.minJobs} finished jobs. Per-unit services are timed per unit.
          </p>
          <div className="jt-table-wrap">
            <table className="pv-table">
              <thead>
                <tr>
                  <th>Service</th>
                  <th>Estimate</th>
                  <th>Usually takes</th>
                  <th className="pv-num">Jobs</th>
                  <th className="pv-num">Own times</th>
                  <th>Check</th>
                  <th><span className="visually-hidden">Action</span></th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => {
                  const flag = FLAGS[row.flag];
                  const per = row.priceUnit ? ` per ${row.priceUnit}` : '';
                  return (
                    <tr key={row.id}>
                      <td>{row.name}<span className="jt-sub">{row.category}</span></td>
                      <td>{row.estimate}{per}<span className="jt-sub">Blocks {labelFor(meta.steps, row.blockMinutes)}</span></td>
                      <td><strong>{row.typicalLabel}</strong>{per}</td>
                      <td className="pv-num">{row.jobs}<span className="jt-sub">{row.providers} provider{row.providers === 1 ? '' : 's'}</span></td>
                      <td className="pv-num" title="Providers who set their own usual time for this service">{row.ownTimes}</td>
                      <td>
                        {flag ? (
                          <span className={`jt-flag jt-flag-${row.flag}`} title={flag.hint}>
                            <i className={`bi ${flag.icon}`} aria-hidden="true"></i>{flag.label}
                          </span>
                        ) : (
                          <span className="jt-flag jt-flag-few" title={`Checked once it has ${meta.minJobs} finished jobs.`}>
                            <i className="bi bi-hourglass-split" aria-hidden="true"></i>Too few jobs
                          </span>
                        )}
                      </td>
                      <td>
                        <button type="button" className="btn btn-outline-primary btn-sm" style={{ whiteSpace: 'nowrap' }}
                          onClick={() => { setEditing(row); setNotice(''); }}>
                          Change estimate
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </>
      )}
      {editing && (
        <EstimateDialog
          row={editing}
          steps={meta.steps}
          onClose={() => setEditing(null)}
          onSaved={(message) => { setEditing(null); setNotice(message); setReload((n) => n + 1); }}
        />
      )}
    </section>
  );
};

export default JobTimesCard;
