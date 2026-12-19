import { useEffect, useMemo, useState } from 'react';
import ProviderLayout from '../../../layouts/ProviderLayout';
import api, { getErrorMessage } from '../../../api/client';
import {
  PROVIDER_PRICE_NOTE, PROVIDER_QUOTE_NOTE, isQuote, perUnit, peso, priceRange,
} from '../../../utils/providers';
import { useProviderRequests } from '../../../hooks/useProviderRequests';
import { SuggestServiceDialog, SuggestionList } from '../../../components/provider/ProviderRequests';
import '../ProviderPages.css';
import '../../../styles/job-times.css';
import '../../../styles/cards-and-charts.css';

const firstError = (err) => {
  const errors = err.response?.data?.errors;
  return errors ? Object.values(errors)[0][0] : getErrorMessage(err);
};

const unitSuffix = (service) => (service?.priceUnit ? ` per ${service.priceUnit}` : '');

/**
 * A service's usual time: how long new bookings keep the provider busy (their own time or LingkodHub's estimate),
 * their typical real time once they have finished enough jobs, and a one-tap suggestion.
 */
const ServiceTime = ({ service, busy, onUse }) => {
  const t = service.time;
  const left = t.jobsNeeded - t.timedJobs;
  return (
    <div className="jt-box">
      <div className="jt-usual">
        <i className="bi bi-stopwatch" aria-hidden="true"></i>
        <span>Usual time <strong>{t.label}{unitSuffix(service)}</strong></span>
        <span className={`jt-tag ${t.ownMinutes ? 'jt-tag-own' : ''}`}>{t.ownMinutes ? 'Your own' : "LingkodHub's estimate"}</span>
      </div>
      {t.ownOutOfRange && (
        <div className="jt-warn">
          <i className="bi bi-exclamation-triangle-fill me-1"></i>LingkodHub changed the estimate for this service, so bookings use {t.label} until you choose again.
        </div>
      )}
      <div className="jt-real">
        {t.typicalMinutes !== null
          ? <>Your jobs usually take <strong>{t.typicalLabel}</strong>{unitSuffix(service)} (from {t.timedJobs} finished job{t.timedJobs === 1 ? '' : 's'}).</>
          : <>Your real time shows after {left} more finished job{left === 1 ? '' : 's'} ({t.timedJobs} of {t.jobsNeeded} so far).</>}
      </div>
      {t.suggestedMinutes !== null && (
        <div className="jt-suggest">
          <span><i className="bi bi-lightbulb me-1"></i>Suggested usual time: <strong>{t.suggestedLabel}</strong></span>
          <button type="button" onClick={() => onUse(service, t.suggestedMinutes)} disabled={busy}>Use {t.suggestedLabel}</button>
        </div>
      )}
    </div>
  );
};

/** Add a service, or edit an offered one: price (inside the service's range), usual time and experience. */
const ServiceDialog = ({ catalog, editing, onClose, onSaved, onSuggest }) => {
  const [serviceId, setServiceId] = useState(editing ? editing.serviceId : '');
  const [price, setPrice] = useState(editing ? String(editing.price) : '');
  const [minutes, setMinutes] = useState(editing ? String(editing.time.minutes) : '');
  const [experience, setExperience] = useState(editing?.experience ?? '');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const service = editing ?? catalog.find((s) => String(s.id) === String(serviceId));

  const save = async (e) => {
    e.preventDefault();
    if (!service) {
      setError('Choose a service.');
      return;
    }
    const value = Number(price);
    const [min, max] = priceRange(service);
    if (!price || Number.isNaN(value) || value < min || value > max) {
      setError(`Enter ${isQuote(service) ? 'an inspection fee' : 'a price'} between ${peso(min)} and ${peso(max)}.`);
      return;
    }
    setSaving(true);
    setError('');
    try {
      const body = { price: value, experience: experience.trim() || null };
      if (editing && Number(minutes) !== editing.time.minutes) body.duration_minutes = Number(minutes);
      const { data } = editing
        ? await api.patch(`/provider/services/${editing.id}`, body)
        : await api.post('/provider/services', { service_id: service.id, ...body });
      onSaved(data.data, data.message);
    } catch (err) {
      setError(firstError(err));
      setSaving(false);
    }
  };

  return (
    <div className="pv-overlay" onClick={() => !saving && onClose()}>
      <form className="pv-modal" onClick={(e) => e.stopPropagation()} onSubmit={save} noValidate role="dialog" aria-modal="true" aria-labelledby="pv-service-title">
        <h3 id="pv-service-title">{editing ? `Edit ${editing.name}` : 'Add a service'}</h3>
        <div className="pv-form">
          {!editing && (
            <div className="pv-field">
              <label htmlFor="pv-service">Service</label>
              <select id="pv-service" className="pv-input" value={serviceId} onChange={(e) => { setServiceId(e.target.value); setError(''); }} disabled={saving}>
                <option value="">Choose a service</option>
                {Object.entries(catalog.reduce((groups, s) => ({ ...groups, [s.category]: [...(groups[s.category] ?? []), s] }), {}))
                  .sort(([a], [b]) => a.localeCompare(b))
                  .map(([category, services]) => (
                    <optgroup key={category} label={category}>
                      {services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </optgroup>
                  ))}
              </select>
            </div>
          )}
          {!editing && onSuggest && (
            <p className="pv-hint" style={{ marginTop: '-0.25rem' }}>
              Not in the list? <button type="button" className="pq-link" onClick={onSuggest} disabled={saving}>Suggest a service</button>
            </p>
          )}
          {service && (
            <p className="pv-hint" style={{ marginTop: 0 }}>
              {service.description} · Usually takes {service.estimatedDuration}{unitSuffix(service)}.
            </p>
          )}
          <div className="pv-field">
            <label htmlFor="pv-price">
              {isQuote(service) ? 'Your inspection fee (₱)' : 'Your price (₱)'}{service?.priceUnit && ` per ${service.priceUnit}`}
            </label>
            <input id="pv-price" className="pv-input" type="number" step="1" min={service && priceRange(service)[0]} max={service && priceRange(service)[1]}
              value={price} onChange={(e) => { setPrice(e.target.value); setError(''); }} disabled={saving || !service} />
            {service && isQuote(service) && (
              <div className="pv-hint">
                Allowed: {peso(service.inspectionMinPrice)} – {peso(service.inspectionMaxPrice)} for the inspection.
                The cause of this problem is only known on site, so residents book an inspection: they pay your fee
                plus LingkodHub&apos;s platform fee, and you send a quote for the repair after checking (it usually
                costs {peso(service.minPrice)} – {peso(service.maxPrice)}). The fee counts toward the quote, and if the
                resident declines it they pay the fee only. Changes apply to new bookings only.
              </div>
            )}
            {service && !isQuote(service) && (
              <div className="pv-hint">
                Allowed: {peso(service.minPrice)} – {peso(service.maxPrice)}{perUnit(service)} (typical {peso(service.basePrice)}).
                {service.priceUnit
                  ? ` Residents choose how many ${service.priceUnitPlural} (up to ${service.maxQuantity}) and pay your price for each, plus LingkodHub's platform fee.`
                  : " Residents pay this for the job, plus LingkodHub's platform fee."}
                {' '}{PROVIDER_PRICE_NOTE} Changes apply to new bookings only.
              </div>
            )}
          </div>
          {editing && (
            <div className="pv-field">
              <label htmlFor="pv-minutes">Your usual time{unitSuffix(editing)}</label>
              <select id="pv-minutes" className="pv-input" value={minutes} onChange={(e) => { setMinutes(e.target.value); setError(''); }} disabled={saving}>
                {editing.time.options.map((o) => (
                  <option key={o.minutes} value={o.minutes}>
                    {o.label}{o.minutes === editing.time.catalogMinutes ? " (LingkodHub's estimate)" : ''}
                    {o.minutes === editing.time.suggestedMinutes ? ' (suggested)' : ''}
                  </option>
                ))}
              </select>
              <div className="pv-hint">
                New bookings keep you busy this long{editing.priceUnit ? ` for each ${editing.priceUnit}` : ''}, so residents can&apos;t book
                you for overlapping times. Residents see it on your profile. Pick what a job really takes you, travel not included.
                Jobs already booked keep their time.
              </div>
            </div>
          )}
          <div className="pv-field">
            <label htmlFor="pv-experience">Your experience with this service (optional)</label>
            <textarea id="pv-experience" className="pv-input" rows={3} maxLength={1000} value={experience}
              onChange={(e) => setExperience(e.target.value)} disabled={saving} placeholder="e.g. 8 years fixing household plumbing" />
          </div>
          {error && <div className="pv-error">{error}</div>}
          <div className="pv-actions">
            <button type="button" className="pv-button pv-outline" onClick={onClose} disabled={saving}>Cancel</button>
            <button type="submit" className="pv-button pv-primary" disabled={saving}>{saving ? 'Saving…' : editing ? 'Save changes' : 'Add service'}</button>
          </div>
        </div>
      </form>
    </div>
  );
};

/** The services a provider offers: prices, show/hide, adding more from LingkodHub's catalog, and suggesting new ones. */
const ServicesManagement = () => {
  const [data, setData] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [dialog, setDialog] = useState(null); // { editing } or {}
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [suggesting, setSuggesting] = useState(false);
  const requests = useProviderRequests();
  const canSuggest = requests.payload?.meta.services.canSuggest;
  const suggestHint = requests.payload && !canSuggest
    ? (requests.payload.meta.approved
      ? `You have ${requests.payload.meta.services.max} suggestions waiting. Wait for LingkodHub's answer before suggesting more.`
      : 'You can suggest services once your application is approved.')
    : '';
  const onRequests = (next, message) => { requests.setPayload(next); setNotice(message); setError(''); };
  const openSuggest = () => {
    setDialog(null);
    setNotice('');
    if (canSuggest) setSuggesting(true);
    else setError(requests.error || suggestHint || 'Your requests are still loading. Try again in a moment.');
  };

  useEffect(() => {
    let cancelled = false;
    api.get('/provider/services')
      .then(({ data: res }) => { if (!cancelled) setData(res.data); })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load your services.')); });
    return () => { cancelled = true; };
  }, []);

  const services = useMemo(() => data?.services ?? [], [data]);
  const shown = services.filter((s) => s.isAvailable).length;

  const patch = async (service, body) => {
    setBusyId(service.id);
    setError('');
    setNotice('');
    try {
      const { data: res } = await api.patch(`/provider/services/${service.id}`, body);
      setData(res.data);
      setNotice(res.message);
    } catch (err) {
      setError(firstError(err));
    } finally {
      setBusyId(null);
    }
  };
  const toggle = (service) => patch(service, { is_available: !service.isAvailable });
  const applyTime = (service, minutes) => patch(service, { duration_minutes: minutes });

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right"></i>
            <span>Services</span>
          </div>
          <h1 className="page-title">Services &amp; Prices</h1>
          <p className="page-subtitle">What residents can book from you, and what you charge for your work</p>
        </div>
        {data && (
          <div className="header-actions-right">
            <button type="button" className="pv-button pv-outline" onClick={openSuggest} title={suggestHint || undefined}>
              <i className="bi bi-lightbulb"></i> Suggest a service
            </button>
            <button type="button" className="pv-button pv-primary" onClick={() => { setDialog({}); setNotice(''); }} disabled={data.catalog.length === 0}>
              <i className="bi bi-plus-lg"></i> Add a service
            </button>
          </div>
        )}
      </div>

      {loadError && <div className="pv-alert pv-alert-danger">{loadError}</div>}
      {error && <div className="pv-alert pv-alert-danger">{error}</div>}
      {notice && <div className="pv-alert pv-alert-success"><i className="bi bi-check-circle me-1"></i>{notice}</div>}
      {!data && !loadError && <div className="pv-loading">Loading…</div>}

      {data && (
        <>
          <div className="pv-stats">
            <div className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-tools"></i> Services offered</div>
              <div className="pv-stat-value">{services.length}</div>
              <div className="pv-stat-note">{shown} bookable, {services.length - shown} hidden</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-check2-all"></i> Completed jobs</div>
              <div className="pv-stat-value">{services.reduce((sum, s) => sum + s.completedJobs, 0)}</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-calendar-check"></i> Open bookings</div>
              <div className="pv-stat-value">{services.reduce((sum, s) => sum + s.openBookings, 0)}</div>
              <div className="pv-stat-note">Requests and accepted jobs</div>
            </div>
          </div>

          {shown === 0 && (
            <div className="pv-alert pv-alert-info">
              <i className="bi bi-eye-slash me-1"></i> All your services are hidden, so residents can&apos;t find or book you. Turn at least one on.
            </div>
          )}

          {services.some((s) => s.outOfRange) && (
            <div className="pv-alert pv-alert-info">
              <i className="bi bi-exclamation-triangle me-1"></i>
              LingkodHub updated the allowed price ranges to match current Davao rates.{' '}
              {services.filter((s) => s.outOfRange).map((s) => s.name).join(', ')}{' '}
              {services.filter((s) => s.outOfRange).length === 1 ? 'is' : 'are'} now outside the range. Please review{' '}
              {services.filter((s) => s.outOfRange).length === 1 ? 'that price' : 'those prices'}.
            </div>
          )}

          <p className="pv-hint" style={{ marginTop: 0, marginBottom: '1rem' }}>
            <i className="bi bi-info-circle me-1" style={{ color: '#2563eb' }}></i>{PROVIDER_PRICE_NOTE}
            {services.some(isQuote) && ` ${PROVIDER_QUOTE_NOTE}`}
          </p>

          <div className="pv-services">
            {services.map((service) => (
              <article key={service.id} className={`pv-service ${service.isAvailable ? '' : 'pv-service-off'}`}>
                <div className="pv-service-head">
                  <div className="pv-service-icon"><i className={`bi ${service.categoryIcon || 'bi-tools'}`}></i></div>
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div className="pv-service-name">{service.name}</div>
                    <div className="pv-service-cat">{service.category}</div>
                  </div>
                  <span className="pv-badge" style={service.isAvailable ? { color: '#166534', background: '#dcfce7' } : { color: '#475569', background: '#f1f5f9' }}>
                    {service.isAvailable ? 'Bookable' : 'Hidden'}
                  </span>
                </div>
                <div>
                  <div className="pv-service-price">
                    {peso(service.price)}
                    {service.priceUnit && <span className="pv-service-unit">{perUnit(service)}</span>}
                    {isQuote(service) && <span className="pv-service-unit"> inspection</span>}
                  </div>
                  <div className="pv-service-range">
                    Allowed {peso(priceRange(service)[0])} – {peso(priceRange(service)[1])}
                    {isQuote(service) && ' · repair quoted on site'}
                    {service.outOfRange && (
                      <div className="pv-out-of-range">
                        <i className="bi bi-exclamation-triangle-fill"></i> Outside the allowed range. Residents can still book it at this
                        price, but please update it: the next price change must be inside the range.
                      </div>
                    )}
                  </div>
                </div>
                {service.experience && <div className="pv-hint" style={{ marginTop: 0 }}>{service.experience}</div>}
                <div className="pv-service-stats">
                  <span><i className="bi bi-check2-all me-1"></i>{service.completedJobs} completed</span>
                  <span><i className="bi bi-calendar-check me-1"></i>{service.openBookings} open</span>
                </div>
                <ServiceTime service={service} busy={busyId === service.id} onUse={applyTime} />
                {!service.isActive && <div className="pv-hint" style={{ color: '#b45309' }}>LingkodHub has paused this service, so residents can&apos;t book it.</div>}
                <div className="pv-service-actions">
                  <button type="button" className="pv-button pv-outline" onClick={() => { setDialog({ editing: service }); setNotice(''); }}>
                    <i className="bi bi-pencil"></i> {isQuote(service) ? 'Edit fee & time' : 'Edit price & time'}
                  </button>
                  <label className="pv-toggle">
                    <input type="checkbox" checked={service.isAvailable} onChange={() => toggle(service)} disabled={busyId === service.id} />
                    Residents can book this
                  </label>
                </div>
              </article>
            ))}
          </div>

          <SuggestionList payload={requests.payload} onChange={onRequests} onError={setError} />
        </>
      )}

      {dialog && (
        <ServiceDialog
          catalog={data.catalog}
          editing={dialog.editing}
          onClose={() => setDialog(null)}
          onSaved={(next, message) => { setData(next); setNotice(message); setDialog(null); }}
          onSuggest={openSuggest}
        />
      )}

      {suggesting && requests.payload && (
        <SuggestServiceDialog
          meta={requests.payload.meta}
          onClose={() => setSuggesting(false)}
          onSaved={(next, message) => { setSuggesting(false); onRequests(next, message); }}
        />
      )}
    </ProviderLayout>
  );
};

export default ServicesManagement;
