import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';

const hint = { display: 'block', marginTop: '0.375rem', color: '#64748b', fontSize: '0.8125rem' };
const error = { display: 'block', marginTop: '0.375rem', color: '#dc2626', fontSize: '0.8125rem' };

const fromApi = (data) => ({
  late_cancel_hours: String(data.lateCancelHours),
  confirm_within_hours: String(data.confirmWithinHours),
  provider_signups_open: data.providerSignupsOpen,
});

const hoursText = (value) => {
  const n = Number(value);
  if (!Number.isFinite(n) || n <= 0) return '';
  if (n % 24 === 0) return `${n / 24} day${n === 24 ? '' : 's'}`;
  return `${n} hour${n === 1 ? '' : 's'}`;
};

/** Admin Settings > Booking rules: late-cancel window, auto-confirm time, provider sign-ups. */
const BookingRules = () => {
  const [form, setForm] = useState(null);
  const [meta, setMeta] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState('');

  useEffect(() => {
    let cancelled = false;
    api.get('/admin/settings/booking-rules')
      .then(({ data }) => { if (!cancelled) { setForm(fromApi(data.data)); setMeta(data.data); } })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load the booking rules.')); });
    return () => { cancelled = true; };
  }, []);

  const change = (name, value) => {
    setForm((current) => ({ ...current, [name]: value }));
    setErrors((current) => ({ ...current, [name]: undefined }));
    setNotice('');
  };

  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    setNotice('');
    try {
      const { data } = await api.put('/admin/settings/booking-rules', {
        late_cancel_hours: Number(form.late_cancel_hours),
        confirm_within_hours: Number(form.confirm_within_hours),
        provider_signups_open: form.provider_signups_open,
      });
      setForm(fromApi(data.data));
      setMeta(data.data);
      setNotice(data.message);
    } catch (err) {
      const fieldErrors = err.response?.data?.errors;
      if (fieldErrors) setErrors(Object.fromEntries(Object.entries(fieldErrors).map(([key, list]) => [key, list[0]])));
      else setErrors({ form: getErrorMessage(err) });
    } finally {
      setSaving(false);
    }
  };

  const hoursField = (name, key, label, help) => {
    const limits = meta?.limits[key];
    const isDefault = meta && Number(form?.[name]) === meta.defaults[key];
    return (
      <div className="form-group-enhanced">
        <label className="form-label-enhanced" htmlFor={`br-${name}`}>{label}</label>
        <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem', flexWrap: 'wrap' }}>
          <input
            id={`br-${name}`}
            type="number"
            className="form-input-enhanced"
            style={{ maxWidth: '8rem' }}
            min={limits?.min}
            max={limits?.max}
            step="1"
            value={form?.[name] ?? ''}
            onChange={(e) => change(name, e.target.value)}
            disabled={!form}
            aria-describedby={`br-${name}-help`}
          />
          <span style={{ color: '#475569', fontSize: '0.875rem' }}>
            hours{hoursText(form?.[name]) && Number(form?.[name]) >= 24 ? ` (${hoursText(form[name])})` : ''}
          </span>
          {meta && !isDefault && (
            <button type="button" className="pv-link" onClick={() => change(name, String(meta.defaults[key]))}>
              Reset to {meta.defaults[key]}
            </button>
          )}
        </div>
        <small id={`br-${name}-help`} style={hint}>
          {help}{limits && ` Between ${limits.min} and ${limits.max} hours.`}
        </small>
        {errors[name] && <small style={error}>{errors[name]}</small>}
      </div>
    );
  };

  return (
    <form className="settings-card" onSubmit={save}>
      <div className="settings-card-header">
        <h3 className="settings-card-title">Booking rules</h3>
      </div>
      <div className="settings-card-body">
        {loadError && <p style={error}>{loadError}</p>}

        {hoursField('late_cancel_hours', 'lateCancelHours', 'Late-cancel window',
          'Cancelling an accepted job less than this long before it starts needs a reason and is recorded as a late cancellation (residents and providers see the count). Applies to cancellations from now on, including jobs already accepted.')}

        {hoursField('confirm_within_hours', 'confirmWithinHours', 'Auto-confirm after',
          'When a provider marks a job as done, the resident has this long to confirm it or report a problem; after that it is confirmed automatically. Applies to jobs marked done from now on: residents keep the deadline they were already given.')}

        <div className="form-switch-enhanced">
          <div>
            <label className="form-switch-label" htmlFor="br-signups" style={{ margin: 0 }}>Provider sign-ups open</label>
            <small style={{ ...hint, marginTop: '0.125rem' }}>
              {form?.provider_signups_open === false
                ? 'Closed: the sign-up page tells new providers to check back later. Existing providers and pending applications are not affected.'
                : 'New providers can apply. Every application still needs your approval in Provider Management.'}
            </small>
            {errors.provider_signups_open && <small style={error}>{errors.provider_signups_open}</small>}
          </div>
          <div className="form-check form-switch m-0 ps-0" style={{ flexShrink: 0, marginLeft: '1rem' }}>
            <input
              id="br-signups"
              type="checkbox"
              role="switch"
              className="form-check-input m-0"
              style={{ width: '2.75rem', height: '1.5rem', cursor: 'pointer', float: 'none' }}
              checked={form?.provider_signups_open ?? true}
              onChange={(e) => change('provider_signups_open', e.target.checked)}
              disabled={!form}
            />
          </div>
        </div>

        {errors.form && <p style={error}>{errors.form}</p>}
        {notice && <p style={{ color: '#047857', fontSize: '0.875rem', fontWeight: 600 }}><i className="bi bi-check-circle-fill me-2"></i>{notice}</p>}

        <button type="submit" className="action-btn action-btn-primary" style={{ width: 'auto', padding: '0.625rem 1.5rem', height: 'auto' }} disabled={!form || saving}>
          <i className="bi bi-check-circle me-2"></i>
          {saving ? 'Saving…' : 'Save Booking Rules'}
        </button>
      </div>
    </form>
  );
};

export default BookingRules;
