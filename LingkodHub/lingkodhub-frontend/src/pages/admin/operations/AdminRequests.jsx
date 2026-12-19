import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../../api/client';
import { formatDateTime } from '../../../utils/bookings';
import { formatRating, peso } from '../../../utils/providers';
import {
  PRICING_OPTIONS, fieldErrors, minutesLabel, pricingLabel, requestStatus,
} from '../../../utils/providerRequests';
import '../../../components/payments/Payments.css';
import './AdminRequests.css';

const TABS = [
  { id: 'names', label: 'Name changes', icon: 'bi-pencil-square', type: 'business_name', status: 'pending' },
  { id: 'services', label: 'New services', icon: 'bi-plus-square', type: 'new_service', status: 'pending' },
  { id: 'history', label: 'History', icon: 'bi-clock-history', status: 'decided' },
];

const roundTo10 = (value) => Math.max(10, Math.round(value / 10) * 10);

/** Starting values for the catalogue form, from what the provider suggested. */
const serviceForm = (d) => {
  const price = Number(d.price) || 0;
  const quote = d.pricing === 'quote';
  return {
    category_id: String(d.categoryId ?? ''),
    name: d.name ?? '',
    description: d.description ?? '',
    pricing: d.pricing ?? 'job',
    price_unit: d.priceUnit ?? '',
    max_quantity: '10',
    min_price: quote ? '' : String(roundTo10(price * 0.6)),
    max_price: quote ? '' : String(roundTo10(price * 1.5)),
    base_price: quote ? '' : String(price),
    inspection_min_price: quote ? String(roundTo10(price * 0.6)) : '',
    inspection_max_price: quote ? String(roundTo10(price * 1.5)) : '',
    duration_from: String(d.durationFrom ?? ''),
    duration_to: String(d.durationTo ?? ''),
  };
};

/** The price the asking provider would get: theirs, moved inside the range the admin set. */
const priceTheyGet = (form, asked) => {
  const quote = form.pricing === 'quote';
  const min = Number(quote ? form.inspection_min_price : form.min_price);
  const max = Number(quote ? form.inspection_max_price : form.max_price);
  if (!form[quote ? 'inspection_min_price' : 'min_price'] || !form[quote ? 'inspection_max_price' : 'max_price'] || min > max) return null;
  return Math.min(Math.max(asked, min), max);
};

const ProviderBlock = ({ provider }) => (
  <div>
    <div className="aq-label">Provider</div>
    <strong>{provider.businessName}</strong>
    <div className="pc-muted">{provider.ownerName} · {provider.email}</div>
    <div className="pc-muted">★ {formatRating(provider.averageRating)} · {provider.totalReviews} review{provider.totalReviews === 1 ? '' : 's'}</div>
    {provider.previousName && provider.nameChangedAt && (
      <div className="pc-muted">Renamed from {provider.previousName} on {formatDateTime(provider.nameChangedAt)}</div>
    )}
  </div>
);

const Decision = ({ r }) => {
  const s = requestStatus(r.status);
  if (r.status === 'pending') return null;
  return (
    <div className="aq-decision">
      <span className="aq-badge" style={{ color: s.color, background: s.bg }}><i className={`bi ${s.icon}`}></i> {s.label}</span>
      {r.status === 'withdrawn'
        ? <> by the provider on {formatDateTime(r.decidedAt)}</>
        : <> by {r.decidedBy ?? 'an admin'} on {formatDateTime(r.decidedAt)}</>}
      {r.status === 'approved' && r.service && <> · added as <strong>{r.service.name}</strong></>}
      {r.adminNote && <p>{r.adminNote}</p>}
    </div>
  );
};

/** Admins answer provider requests: business name changes and services to add to the catalogue. */
const AdminRequests = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const tab = TABS.find((t) => t.id === searchParams.get('tab')) ?? TABS[0];
  const [tick, setTick] = useState(0);
  const [result, setResult] = useState({ key: null, rows: [], meta: null, error: '' });
  const [notice, setNotice] = useState('');

  const [dialog, setDialog] = useState(null); // { mode: 'approve'|'decline', request }
  const [form, setForm] = useState(null);
  const [note, setNote] = useState('');
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  const requestKey = `${tab.id}#${tick}`;
  useEffect(() => {
    let cancelled = false;
    api.get('/admin/requests', { params: { status: tab.status, type: tab.type } })
      .then(({ data }) => { if (!cancelled) setResult({ key: requestKey, rows: data.data, meta: data.meta, error: '' }); })
      .catch((err) => { if (!cancelled) setResult((c) => ({ ...c, key: requestKey, error: getErrorMessage(err, 'Could not load requests.') })); });
    return () => { cancelled = true; };
  }, [tab.status, tab.type, requestKey]);

  const loading = result.key !== requestKey;
  const counts = result.meta?.counts ?? {};
  const switchTab = (id) => { setNotice(''); setSearchParams(id === 'names' ? {} : { tab: id }); };

  const open = (mode, request) => {
    setDialog({ mode, request });
    setForm(mode === 'approve' && request.type === 'new_service' ? serviceForm(request.details) : null);
    setNote('');
    setErrors({});
    setFormError('');
  };
  const close = () => { if (!saving) setDialog(null); };
  const set = (field, value) => {
    setForm((prev) => ({ ...prev, [field]: value }));
    setErrors((prev) => ({ ...prev, [field]: undefined }));
    setFormError('');
  };

  const submit = async (e) => {
    e.preventDefault();
    const { mode, request } = dialog;
    if (mode === 'decline' && !note.trim()) {
      setErrors({ note: 'Tell the provider why, so they know what to change.' });
      return;
    }
    setSaving(true);
    setFormError('');
    try {
      const body = { note: note.trim() || null };
      if (form) {
        const numbers = ['category_id', 'max_quantity', 'min_price', 'max_price', 'base_price', 'inspection_min_price', 'inspection_max_price', 'duration_from', 'duration_to'];
        Object.assign(body, Object.fromEntries(Object.entries(form).map(([k, v]) => [k, numbers.includes(k) ? (v === '' ? null : Number(v)) : v])));
        if (form.pricing !== 'unit') Object.assign(body, { price_unit: null, max_quantity: null });
        if (form.pricing !== 'quote') Object.assign(body, { inspection_min_price: null, inspection_max_price: null });
      }
      const { data } = await api.post(`/admin/requests/${request.id}/${mode}`, body);
      setNotice(`${request.provider.businessName}: ${data.message}`);
      setDialog(null);
      setTick((t) => t + 1);
    } catch (err) {
      const fields = fieldErrors(err);
      if (fields) {
        setErrors(fields);
        if (!form || Object.keys(fields).some((k) => k === 'note')) setFormError(Object.values(fields)[0]);
      } else {
        setFormError(getErrorMessage(err));
      }
      if (err.response?.status === 409) setTick((t) => t + 1);
    } finally {
      setSaving(false);
    }
  };

  const field = (name, label, input, hint) => (
    <div className="aq-field">
      <label htmlFor={`aq-${name}`}>{label}</label>
      {input}
      {errors[name] ? <div className="aq-error">{errors[name]}</div> : hint && <div className="pc-muted aq-hint">{hint}</div>}
    </div>
  );
  const input = (name, props = {}) => (
    <input id={`aq-${name}`} className="pc-input" value={form[name]} onChange={(e) => set(name, e.target.value)} disabled={saving} {...props} />
  );
  const money = (name) => input(name, { type: 'number', min: 0, step: 1, inputMode: 'numeric' });
  const durationSelect = (name) => (
    <select id={`aq-${name}`} className="pc-input" value={form[name]} onChange={(e) => set(name, e.target.value)} disabled={saving}>
      <option value="">Choose</option>
      {(result.meta?.durations ?? []).map((m) => <option key={m} value={m}>{minutesLabel(m)}</option>)}
    </select>
  );

  const asked = dialog?.request.type === 'new_service' ? Number(dialog.request.details.price) : 0;
  const gets = form ? priceTheyGet(form, asked) : null;

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Provider Requests</span>
          </div>
          <h1 className="page-title">Provider Requests</h1>
          <p className="page-subtitle">New business names and services providers asked for. A new service you approve is added to the catalogue for every provider.</p>
        </div>
      </div>

      <div className="pc-tabs aq-tabs" role="tablist">
        {TABS.map((t) => {
          const count = t.type ? counts[t.type] : 0;
          return (
            <button key={t.id} type="button" role="tab" aria-selected={tab.id === t.id} className={`pc-tab ${tab.id === t.id ? 'active' : ''}`} onClick={() => switchTab(t.id)}>
              <i className={`bi ${t.icon}`}></i>
              {t.label}
              {count > 0 && <span className="pc-count">{count}</span>}
            </button>
          );
        })}
      </div>

      {notice && (
        <div className="pc-alert" style={{ background: '#ecfdf5', color: '#047857' }}>
          <i className="bi bi-check-circle-fill"></i>
          <span>{notice}</span>
        </div>
      )}
      {result.error && <div className="pc-alert pc-alert-danger"><span>{result.error}</span></div>}

      {result.rows.length === 0 && (
        <div className="pc-panel">
          <div className="pc-empty">
            {loading ? 'Loading…' : tab.id === 'history' ? 'No answered requests yet.' : 'Nothing waiting. Nice!'}
          </div>
        </div>
      )}

      <div className="aq-list" style={{ opacity: loading && result.rows.length ? 0.6 : 1 }}>
        {result.rows.map((r) => {
          const d = r.details;
          const isName = r.type === 'business_name';
          return (
            <div key={r.id} className="pc-panel aq-card">
              <div className="aq-head">
                {isName ? (
                  <div className="aq-title">
                    <span className="aq-kind"><i className="bi bi-pencil-square"></i> Name change</span>
                    <span className="aq-rename"><span className="aq-old">{d.currentName}</span> <i className="bi bi-arrow-right"></i> <strong>{d.requestedName}</strong></span>
                  </div>
                ) : (
                  <div className="aq-title">
                    <span className="aq-kind"><i className="bi bi-plus-square"></i> New service · {d.category ?? 'No category'}</span>
                    <strong className="aq-service">{d.name}</strong>
                  </div>
                )}
                <span className="pc-muted aq-sent">Sent {formatDateTime(r.createdAt)}</span>
              </div>

              <div className="aq-grid">
                <ProviderBlock provider={r.provider} />
                {!isName && (
                  <div>
                    <div className="aq-label">How they would charge</div>
                    {pricingLabel(d.pricing)}
                    <div className="pc-muted">
                      {d.pricing === 'quote' ? 'Inspection fee' : 'Their price'} {peso(d.price)}{d.pricing === 'unit' ? ` per ${d.priceUnit}` : ''} · takes {d.duration}
                    </div>
                  </div>
                )}
              </div>

              {!isName && <p className="aq-text">{d.description}</p>}
              {r.reason && (
                <div className="aq-reason">
                  <div className="aq-label">{isName ? 'Why' : 'Provider\'s note'}</div>
                  <p>{r.reason}</p>
                </div>
              )}

              <Decision r={r} />

              {r.status === 'pending' && (
                <div className="pc-actions aq-actions">
                  <Link className="pc-small-button" to={`/admin/providers?q=${encodeURIComponent(r.provider.businessName)}`}><i className="bi bi-person-badge"></i> Provider</Link>
                  <button type="button" className="pc-small-button pc-danger" onClick={() => open('decline', r)}>
                    <i className="bi bi-x-lg"></i> Decline
                  </button>
                  <button type="button" className="pc-small-button pc-primary" onClick={() => open('approve', r)}>
                    <i className="bi bi-check2"></i> {isName ? 'Approve' : 'Review and add'}
                  </button>
                </div>
              )}
            </div>
          );
        })}
      </div>

      {dialog && (
        <div className="pc-modal-backdrop" onClick={close}>
          <div className={`pc-modal ${form ? 'aq-modal-wide' : ''}`} role="dialog" aria-modal="true" aria-labelledby="aq-dialog-title" onClick={(e) => e.stopPropagation()}>
            <form onSubmit={submit} noValidate>
              {dialog.mode === 'decline' && (
                <>
                  <h3 id="aq-dialog-title">Decline {dialog.request.type === 'business_name' ? 'the name change' : `"${dialog.request.details.name}"`}</h3>
                  <p className="pc-message">{dialog.request.provider.businessName} will see your reason.</p>
                </>
              )}
              {dialog.mode === 'approve' && !form && (
                <>
                  <h3 id="aq-dialog-title">Approve the new name</h3>
                  <p className="pc-message">
                    <strong>{dialog.request.details.currentName}</strong> becomes <strong>{dialog.request.details.requestedName}</strong>.
                    Residents see the new name on the provider&apos;s page, in search and on bookings still under way. Finished bookings
                    and receipts keep the old name, and the page shows &quot;formerly {dialog.request.details.currentName}&quot; for 90 days.
                  </p>
                </>
              )}
              {form && (
                <>
                  <h3 id="aq-dialog-title">Add to the catalogue</h3>
                  <p className="pc-message">Check and adjust the details. Every provider will be able to offer this service.</p>
                  <div className="aq-form-row">
                    {field('category_id', 'Category', (
                      <select id="aq-category_id" className="pc-input" value={form.category_id} onChange={(e) => set('category_id', e.target.value)} disabled={saving}>
                        <option value="">Choose</option>
                        {(result.meta?.categories ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                      </select>
                    ))}
                    {field('name', 'Service name', input('name', { maxLength: 150 }))}
                  </div>
                  {field('description', 'Description', (
                    <textarea id="aq-description" className="pc-input" rows={3} maxLength={1000} value={form.description} onChange={(e) => set('description', e.target.value)} disabled={saving} />
                  ))}
                  <fieldset className="aq-options" disabled={saving}>
                    <legend>Pricing</legend>
                    {PRICING_OPTIONS.map((o) => (
                      <label key={o.value} className={`aq-option ${form.pricing === o.value ? 'active' : ''}`}>
                        <input type="radio" name="aq-pricing" value={o.value} checked={form.pricing === o.value} onChange={() => set('pricing', o.value)} />
                        <span><strong>{o.label}</strong></span>
                      </label>
                    ))}
                  </fieldset>
                  {form.pricing === 'unit' && (
                    <div className="aq-form-row">
                      {field('price_unit', 'Per what?', input('price_unit', { maxLength: 30, placeholder: 'e.g. seat' }))}
                      {field('max_quantity', 'Most per booking', input('max_quantity', { type: 'number', min: 1, max: 50 }))}
                    </div>
                  )}
                  {form.pricing === 'quote' && (
                    <div className="aq-form-row">
                      {field('inspection_min_price', 'Lowest inspection fee (₱)', money('inspection_min_price'))}
                      {field('inspection_max_price', 'Highest inspection fee (₱)', money('inspection_max_price'))}
                    </div>
                  )}
                  <div className="aq-form-row aq-form-row-3">
                    {field('min_price', form.pricing === 'quote' ? 'Repair from (₱)' : 'Lowest price (₱)', money('min_price'))}
                    {field('max_price', form.pricing === 'quote' ? 'Repair up to (₱)' : 'Highest price (₱)', money('max_price'))}
                    {field('base_price', 'Typical (₱)', money('base_price'))}
                  </div>
                  <div className="pc-muted aq-hint" style={{ marginTop: '-0.25rem' }}>
                    {form.pricing === 'quote'
                      ? 'Providers set their inspection fee inside the fee range. The repair range is what residents are told the repair usually costs.'
                      : `Providers must price inside this range${form.pricing === 'unit' ? ' (per item)' : ''}. Residents see the typical price.`}
                  </div>
                  <div className="aq-form-row">
                    {field('duration_from', 'Takes at least', durationSelect('duration_from'))}
                    {field('duration_to', 'And at most', durationSelect('duration_to'), 'Bookings block the longer time.')}
                  </div>
                  {gets !== null && (
                    <div className="aq-gets">
                      {dialog.request.provider.businessName} asked {peso(asked)}{form.pricing === 'quote' ? ' for the inspection' : ''}.{' '}
                      {gets === asked
                        ? <>It is added to their services at <strong>{peso(gets)}</strong>.</>
                        : <>That is outside the range, so they get <strong>{peso(gets)}</strong> (they can change it later).</>}
                    </div>
                  )}
                </>
              )}
              <label htmlFor="aq-note">{dialog.mode === 'decline' ? 'Reason (shown to the provider)' : 'Note to the provider (optional)'}</label>
              <textarea id="aq-note" className="pc-input" rows={3} maxLength={1000} value={note} disabled={saving}
                onChange={(e) => { setNote(e.target.value); setErrors((p) => ({ ...p, note: undefined })); setFormError(''); }}
                placeholder={dialog.mode === 'decline' ? 'e.g. Please use the name on your DTI permit.' : ''} />
              {errors.note && <div className="aq-error">{errors.note}</div>}
              {formError && <div className="pc-alert pc-alert-danger" style={{ marginTop: '0.75rem' }}><span>{formError}</span></div>}
              {form && Object.values(errors).some(Boolean) && !errors.note && (
                <div className="pc-alert pc-alert-danger" style={{ marginTop: '0.75rem' }}><span>Please fix the highlighted fields.</span></div>
              )}
              <div className="pc-modal-actions">
                <button type="button" className="pc-small-button" onClick={close} disabled={saving}>Cancel</button>
                <button type="submit" className={`pc-small-button ${dialog.mode === 'decline' ? 'pc-danger' : 'pc-primary'}`} disabled={saving}>
                  {saving ? 'Saving…' : dialog.mode === 'decline' ? 'Decline' : form ? 'Add to the catalogue' : 'Approve'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminLayout>
  );
};

export default AdminRequests;
