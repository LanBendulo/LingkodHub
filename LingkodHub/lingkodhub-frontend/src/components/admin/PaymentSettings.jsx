import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { peso } from '../../utils/providers';

const EMPTY = { platform_fee: '', gcash_account_name: '', gcash_number: '', maya_account_name: '', maya_number: '' };

const fromApi = (data) => {
  const method = (id) => data.methods.find((m) => m.method === id) ?? {};
  return {
    platform_fee: String(data.platformFee),
    gcash_account_name: method('gcash').accountName ?? '',
    gcash_number: method('gcash').accountNumber ?? '',
    maya_account_name: method('maya').accountName ?? '',
    maya_number: method('maya').accountNumber ?? '',
  };
};

const hint = { display: 'block', marginTop: '0.375rem', color: '#64748b', fontSize: '0.8125rem' };
const error = { display: 'block', marginTop: '0.375rem', color: '#dc2626', fontSize: '0.8125rem' };

/** Admin Settings > Payments & Fees: the platform fee and LingkodHub's GCash and Maya accounts. */
const PaymentSettings = () => {
  const [form, setForm] = useState(EMPTY);
  const [loaded, setLoaded] = useState(false);
  const [loadError, setLoadError] = useState('');
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState('');

  useEffect(() => {
    let cancelled = false;
    api.get('/admin/settings/payments')
      .then(({ data }) => { if (!cancelled) { setForm(fromApi(data.data)); setLoaded(true); } })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load the payment settings.')); });
    return () => { cancelled = true; };
  }, []);

  const change = (e) => {
    const { name, value } = e.target;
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
      const payload = Object.fromEntries(Object.entries(form).map(([key, value]) => [key, value.trim() === '' ? null : value.trim()]));
      const { data } = await api.put('/admin/settings/payments', payload);
      setForm(fromApi(data.data));
      setNotice(data.message);
    } catch (err) {
      const fieldErrors = err.response?.data?.errors;
      if (fieldErrors) setErrors(Object.fromEntries(Object.entries(fieldErrors).map(([key, list]) => [key, list[0]])));
      else setErrors({ form: getErrorMessage(err) });
    } finally {
      setSaving(false);
    }
  };

  const field = (name, label, props = {}) => (
    <div className="form-group-enhanced">
      <label className="form-label-enhanced" htmlFor={`ps-${name}`}>{label}</label>
      <input id={`ps-${name}`} name={name} className="form-input-enhanced" value={form[name]} onChange={change} disabled={!loaded} {...props} />
      {errors[name] && <small style={error}>{errors[name]}</small>}
    </div>
  );

  const wallet = (id, label) => (
    <div style={{ border: '1px solid #e2e8f0', borderRadius: '0.625rem', padding: '1rem 1rem 0.25rem', marginBottom: '1rem' }}>
      <div style={{ fontWeight: 700, marginBottom: '0.75rem', display: 'flex', justifyContent: 'space-between' }}>
        <span>LingkodHub {label} account</span>
        <small style={{ color: form[`${id}_number`] && form[`${id}_account_name`] ? '#047857' : '#94a3b8', fontWeight: 600 }}>
          {form[`${id}_number`] && form[`${id}_account_name`] ? 'Residents can pay by ' + label : 'Off'}
        </small>
      </div>
      {field(`${id}_account_name`, 'Account name', { maxLength: 100, placeholder: 'e.g. LingkodHub Davao' })}
      {field(`${id}_number`, 'Mobile number', { maxLength: 11, inputMode: 'numeric', placeholder: '09XXXXXXXXX' })}
    </div>
  );

  return (
    <form className="settings-card" onSubmit={save}>
      <div className="settings-card-header">
        <h3 className="settings-card-title">Payments & Fees</h3>
      </div>
      <div className="settings-card-body">
        {loadError && <p style={error}>{loadError}</p>}

        {field('platform_fee', 'Platform fee (₱ per booking)', { type: 'number', min: 0, max: 1000, step: '0.01' })}
        <small style={{ ...hint, marginTop: '-0.5rem', marginBottom: '1.25rem' }}>
          Added to every new booking and paid by the resident. {form.platform_fee !== '' && `Example: a ₱370 service costs the resident ${peso(370 + Number(form.platform_fee || 0))}.`}
        </small>

        {wallet('gcash', 'GCash')}
        {wallet('maya', 'Maya')}
        <small style={{ ...hint, marginTop: '-0.25rem', marginBottom: '1.25rem' }}>
          Residents send GCash and Maya payments to these accounts and enter the reference number; you confirm them on the Payments page.
          Leave both fields empty to turn a method off. Cash is always available.
        </small>

        {errors.form && <p style={error}>{errors.form}</p>}
        {notice && <p style={{ color: '#047857', fontSize: '0.875rem', fontWeight: 600 }}><i className="bi bi-check-circle-fill me-2"></i>{notice}</p>}

        <button type="submit" className="action-btn action-btn-primary" style={{ width: 'auto', padding: '0.625rem 1.5rem', height: 'auto' }} disabled={!loaded || saving}>
          <i className="bi bi-check-circle me-2"></i>
          {saving ? 'Saving…' : 'Save Payment Settings'}
        </button>
      </div>
    </form>
  );
};

export default PaymentSettings;
