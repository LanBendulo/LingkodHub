import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import {
  PRICING_OPTIONS, fieldErrors, minutesLabel, pricingLabel, requestStatus,
} from '../../utils/providerRequests';
import './ProviderRequests.css';

const formatDay = (iso) => new Date(iso).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });

const StatusBadge = ({ status }) => {
  const s = requestStatus(status);
  return (
    <span className="pq-badge" style={{ color: s.color, background: s.bg }}>
      <i className={`bi ${s.icon}`}></i> {s.label}
    </span>
  );
};

/** Asking LingkodHub for a new business name. */
const NameDialog = ({ current, waitDays, onClose, onSaved }) => {
  const [name, setName] = useState('');
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  const save = async (e) => {
    e.preventDefault();
    if (name.trim().length < 3) {
      setErrors({ name: 'Enter the new business name (at least 3 characters).' });
      return;
    }
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post('/provider/requests/business-name', { name: name.trim(), reason: reason.trim() || null });
      onSaved(data, data.message);
    } catch (err) {
      const fields = fieldErrors(err);
      if (fields) setErrors(fields);
      else setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  return (
    <div className="pv-overlay" onClick={() => !saving && onClose()}>
      <form className="pv-modal" onClick={(e) => e.stopPropagation()} onSubmit={save} noValidate role="dialog" aria-modal="true" aria-labelledby="pq-name-title">
        <h3 id="pq-name-title">Change your business name</h3>
        <div className="pv-form">
          <p className="pv-hint" style={{ marginTop: 0 }}>
            Now: <strong>{current}</strong>. LingkodHub checks the new name before it shows. Until then residents see your current name.
            Finished bookings and receipts keep the name they were made under. After a change, you can&apos;t ask again for {waitDays} days.
          </p>
          <div className="pv-field">
            <label htmlFor="pq-name">New business name</label>
            <input id="pq-name" className="pv-input" maxLength={150} value={name} disabled={saving} autoFocus
              onChange={(e) => { setName(e.target.value); setErrors({}); }} />
            {errors.name && <div className="pv-error">{errors.name}</div>}
          </div>
          <div className="pv-field">
            <label htmlFor="pq-name-reason">Why are you changing it? (optional)</label>
            <textarea id="pq-name-reason" className="pv-input" rows={3} maxLength={500} value={reason} disabled={saving}
              onChange={(e) => { setReason(e.target.value); setErrors((p) => ({ ...p, reason: undefined })); }}
              placeholder="e.g. We registered a new name with DTI." />
            {errors.reason && <div className="pv-error">{errors.reason}</div>}
          </div>
          {error && <div className="pv-alert pv-alert-danger" style={{ marginBottom: 0 }}>{error}</div>}
          <div className="pv-actions">
            <button type="button" className="pv-button pv-outline" onClick={onClose} disabled={saving}>Cancel</button>
            <button type="submit" className="pv-button pv-primary" disabled={saving}>{saving ? 'Sending…' : 'Send request'}</button>
          </div>
        </div>
      </form>
    </div>
  );
};

/**
 * Under the business name on Business Profile: what can be done about the name right now
 * (ask, the request waiting, the wait after a change, or why the last request was declined).
 */
export const NameChangeCard = ({ payload, formerName, onChange }) => {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  if (!payload) return null;
  const { name } = payload.meta;
  const nameRequests = payload.data.filter((r) => r.type === 'business_name');
  const pending = nameRequests.find((r) => r.id === name.pendingId);
  const last = nameRequests[0];

  const withdraw = async () => {
    if (!window.confirm('Withdraw your name change request?')) return;
    setBusy(true);
    setError('');
    try {
      const { data } = await api.post(`/provider/requests/${pending.id}/withdraw`);
      onChange(data, data.message);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="pq-name">
      {formerName && <div className="pv-hint">Formerly {formerName}</div>}
      {pending ? (
        <div className="pq-name-status">
          <span><i className="bi bi-hourglass-split"></i> You asked to be renamed to <strong>{pending.details.requestedName}</strong> on {formatDay(pending.createdAt)}. LingkodHub will let you know.</span>
          <button type="button" className="pq-link" onClick={withdraw} disabled={busy}>Withdraw</button>
        </div>
      ) : name.waitUntil ? (
        <div className="pv-hint"><i className="bi bi-lock me-1"></i>Name changed on {formatDay(name.changedAt)}. You can ask for another change from {formatDay(name.waitUntil)}.</div>
      ) : (
        <div className="pq-name-status pq-name-plain">
          {last?.status === 'declined' && (
            <span className="pq-declined">
              <i className="bi bi-x-circle"></i> Your request for <strong>{last.details.requestedName}</strong> was not approved{last.adminNote ? `: ${last.adminNote}` : '.'}
            </span>
          )}
          {name.canAsk
            ? <button type="button" className="pq-link" onClick={() => setOpen(true)}><i className="bi bi-pencil-square"></i> Ask to change the name</button>
            : <span className="pv-hint"><i className="bi bi-lock me-1"></i>You can ask to change the name once your application is approved.</span>}
        </div>
      )}
      {error && <div className="pv-error">{error}</div>}
      {open && (
        <NameDialog
          current={name.current}
          waitDays={name.waitDays}
          onClose={() => setOpen(false)}
          onSaved={(data, message) => { setOpen(false); onChange(data, message); }}
        />
      )}
    </div>
  );
};

const EMPTY_SERVICE = {
  category_id: '', name: '', description: '', pricing: 'job', price_unit: '', price: '', duration_from: '', duration_to: '', reason: '',
};

/** Suggesting a service that isn't in the catalogue. */
export const SuggestServiceDialog = ({ meta, onClose, onSaved }) => {
  const [form, setForm] = useState(EMPTY_SERVICE);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  const set = (field, value) => {
    setForm((prev) => ({ ...prev, [field]: value }));
    setErrors((prev) => ({ ...prev, [field]: undefined }));
  };
  const change = (e) => set(e.target.name, e.target.value);

  const check = () => {
    const found = {};
    if (!form.category_id) found.category_id = 'Choose a category.';
    if (form.name.trim().length < 3) found.name = 'Enter the service name.';
    if (form.description.trim().length < 20) found.description = 'Describe what the service includes (at least 20 characters).';
    if (form.pricing === 'unit' && !form.price_unit.trim()) found.price_unit = 'Say what residents pay for, e.g. "window" or "seat".';
    if (!(Number(form.price) > 0)) found.price = 'Enter the price you would charge.';
    if (!form.duration_from) found.duration_from = 'Choose the shortest time.';
    if (!form.duration_to) found.duration_to = 'Choose the longest time.';
    else if (form.duration_from && Number(form.duration_to) < Number(form.duration_from)) found.duration_to = 'The longest time can\'t be shorter than the shortest.';
    return found;
  };

  const save = async (e) => {
    e.preventDefault();
    const found = check();
    if (Object.keys(found).length) {
      setErrors(found);
      return;
    }
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post('/provider/requests/service', {
        ...form,
        category_id: Number(form.category_id),
        price: Number(form.price),
        price_unit: form.pricing === 'unit' ? form.price_unit.trim() : null,
        duration_from: Number(form.duration_from),
        duration_to: Number(form.duration_to),
        reason: form.reason.trim() || null,
      });
      onSaved(data, data.message);
    } catch (err) {
      const fields = fieldErrors(err);
      if (fields) setErrors(fields);
      else setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  const unit = form.price_unit.trim() || 'item';
  const priceLabel = form.pricing === 'quote' ? 'Your inspection fee (₱)' : form.pricing === 'unit' ? `Your price per ${unit} (₱)` : 'Your price for the job (₱)';
  const field = (name, label, input, hint) => (
    <div className="pv-field">
      <label htmlFor={`pq-${name}`}>{label}</label>
      {input}
      {errors[name] ? <div className="pv-error">{errors[name]}</div> : hint && <div className="pv-hint">{hint}</div>}
    </div>
  );

  return (
    <div className="pv-overlay" onClick={() => !saving && onClose()}>
      <form className="pv-modal" onClick={(e) => e.stopPropagation()} onSubmit={save} noValidate role="dialog" aria-modal="true" aria-labelledby="pq-service-title">
        <h3 id="pq-service-title">Suggest a service</h3>
        <div className="pv-form">
          <p className="pv-hint" style={{ marginTop: 0 }}>
            For work you do that isn&apos;t in LingkodHub&apos;s list. If LingkodHub adds it, every provider can offer it, and it is added to
            your services at your price (or the closest price inside the range LingkodHub sets).
          </p>
          {field('category_id', 'Category', (
            <select id="pq-category_id" name="category_id" className="pv-input" value={form.category_id} onChange={change} disabled={saving}>
              <option value="">Choose a category</option>
              {meta.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          ))}
          {field('name', 'Service name', <input id="pq-name" name="name" className="pv-input" maxLength={150} value={form.name} onChange={change} disabled={saving} placeholder="e.g. Sofa Cleaning" />)}
          {field('description', 'What it includes', (
            <textarea id="pq-description" name="description" className="pv-input" rows={3} maxLength={1000} value={form.description} onChange={change} disabled={saving}
              placeholder="e.g. Deep cleaning of fabric sofas with a wet vacuum, stain treatment included." />
          ), 'Residents see this when they choose the service.')}
          <fieldset className="pq-options" disabled={saving}>
            <legend className="pv-label">How you would charge</legend>
            {PRICING_OPTIONS.map((o) => (
              <label key={o.value} className={`pq-option ${form.pricing === o.value ? 'active' : ''}`}>
                <input type="radio" name="pricing" value={o.value} checked={form.pricing === o.value} onChange={change} />
                <span><strong>{o.label}</strong><span className="pv-hint">{o.hint}</span></span>
              </label>
            ))}
          </fieldset>
          <div className="pv-form-row">
            {form.pricing === 'unit' && field('price_unit', 'Per what?', (
              <input id="pq-price_unit" name="price_unit" className="pv-input" maxLength={30} value={form.price_unit} onChange={change} disabled={saving} placeholder="e.g. seat" />
            ))}
            {field('price', priceLabel, (
              <input id="pq-price" name="price" type="number" min="1" step="1" className="pv-input" value={form.price} onChange={change} disabled={saving} />
            ))}
          </div>
          <div className="pv-form-row">
            {field('duration_from', 'Usually takes at least', (
              <select id="pq-duration_from" name="duration_from" className="pv-input" value={form.duration_from} onChange={change} disabled={saving}>
                <option value="">Choose</option>
                {meta.durations.map((m) => <option key={m} value={m}>{minutesLabel(m)}</option>)}
              </select>
            ))}
            {field('duration_to', 'And at most', (
              <select id="pq-duration_to" name="duration_to" className="pv-input" value={form.duration_to} onChange={change} disabled={saving}>
                <option value="">Choose</option>
                {meta.durations.map((m) => <option key={m} value={m}>{minutesLabel(m)}</option>)}
              </select>
            ), form.pricing === 'unit' ? `For one ${unit}.` : null)}
          </div>
          {field('reason', 'Anything LingkodHub should know? (optional)', (
            <textarea id="pq-reason" name="reason" className="pv-input" rows={2} maxLength={1000} value={form.reason} onChange={change} disabled={saving}
              placeholder="e.g. Residents often ask for it; I have done it for 5 years." />
          ))}
          {error && <div className="pv-alert pv-alert-danger" style={{ marginBottom: 0 }}>{error}</div>}
          <div className="pv-actions">
            <button type="button" className="pv-button pv-outline" onClick={onClose} disabled={saving}>Cancel</button>
            <button type="submit" className="pv-button pv-primary" disabled={saving}>{saving ? 'Sending…' : 'Send suggestion'}</button>
          </div>
        </div>
      </form>
    </div>
  );
};

/** The provider's suggested services and what LingkodHub decided. */
export const SuggestionList = ({ payload, onChange, onError }) => {
  const [busyId, setBusyId] = useState(null);
  const suggestions = payload?.data.filter((r) => r.type === 'new_service') ?? [];
  if (suggestions.length === 0) return null;

  const withdraw = async (request) => {
    if (!window.confirm(`Withdraw your suggestion "${request.details.name}"?`)) return;
    setBusyId(request.id);
    try {
      const { data } = await api.post(`/provider/requests/${request.id}/withdraw`);
      onChange(data, data.message);
    } catch (err) {
      onError(getErrorMessage(err));
    } finally {
      setBusyId(null);
    }
  };

  return (
    <section className="pv-card pq-suggestions" aria-labelledby="pq-suggestions-title">
      <div className="pv-card-head"><h2 id="pq-suggestions-title"><i className="bi bi-lightbulb"></i> Your suggestions</h2></div>
      <ul className="pq-list">
        {suggestions.map((r) => {
          const d = r.details;
          const price = `${peso(d.price)}${d.pricing === 'unit' ? ` / ${d.priceUnit}` : d.pricing === 'quote' ? ' inspection' : ''}`;
          return (
            <li key={r.id} className="pq-item">
              <div className="pq-item-head">
                <strong>{d.name}</strong>
                <StatusBadge status={r.status} />
              </div>
              <div className="pq-meta">{d.category} · {pricingLabel(d.pricing)} · {price} · {d.duration} · sent {formatDateTime(r.createdAt)}</div>
              {r.status === 'approved' && (
                <div className="pq-note pq-note-good">
                  Added to the catalogue{r.service?.name && r.service.name !== d.name ? ` as ${r.service.name}` : ''} and to your services above.
                  {r.adminNote && <> Note: {r.adminNote}</>}
                </div>
              )}
              {r.status === 'declined' && <div className="pq-note pq-note-bad">{r.adminNote}</div>}
              {r.status === 'pending' && (
                <button type="button" className="pq-link" onClick={() => withdraw(r)} disabled={busyId === r.id}>Withdraw</button>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
};
