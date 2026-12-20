import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import api, { getErrorMessage } from '../../../api/client';
import { useAuth } from '../../../hooks/useAuth';
import { useBarangays } from '../../../hooks/useBarangays';
import { DEFAULT_POSTAL_CODE } from '../../../data/davaoCity';
import { hasSide } from '../../../utils/sides';
import '../ProviderPages.css';

const EMPTY = { house_no: '', street: '', barangay: '', postal_code: DEFAULT_POSTAL_CODE };

/**
 * A provider adds a resident side to their account, to book other providers' services.
 * Only a home address is needed: the account, name and phone are the ones they already have.
 */
const AddResidentSide = () => {
  const navigate = useNavigate();
  const { user, updateUser } = useAuth();
  const barangays = useBarangays();
  const [form, setForm] = useState(EMPTY);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);
  const [alreadyResident] = useState(() => hasSide(user, 'resident'));

  if (alreadyResident) return <Navigate to="/resident/dashboard" replace />;

  const change = (e) => {
    setForm((current) => ({ ...current, [e.target.name]: e.target.value }));
    setErrors((current) => ({ ...current, [e.target.name]: '' }));
  };

  const submit = async (e) => {
    e.preventDefault();
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post('/account/resident-side', {
        ...form,
        house_no: form.house_no.trim(),
        street: form.street.trim(),
      });
      updateUser(data.user);
      navigate('/resident/dashboard', { replace: true });
    } catch (err) {
      const fieldErrors = err.response?.status === 422 ? err.response.data.errors : null;
      if (fieldErrors) setErrors(Object.fromEntries(Object.entries(fieldErrors).map(([k, v]) => [k, v[0]])));
      else setError(getErrorMessage(err, 'Could not add booking to your account. Please try again.'));
      setSaving(false);
    }
  };

  const field = (name, label, input, hint) => (
    <div className="pv-field">
      <label htmlFor={`pv-${name}`}>{label}</label>
      {input}
      {errors[name] ? <div className="pv-error">{errors[name]}</div> : hint && <div className="pv-hint">{hint}</div>}
    </div>
  );

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Account</span>
            <i className="bi bi-chevron-right"></i>
            <span>Book services too</span>
          </div>
          <h1 className="page-title">Book services from other providers</h1>
          <p className="page-subtitle">Use this same account to get help at home, like any resident.</p>
        </div>
      </div>

      {error && <div className="pv-alert pv-alert-danger">{error}</div>}

      <section className="pv-card" style={{ maxWidth: 720 }}>
        <div className="pv-card-head">
          <h2><i className="bi bi-house-heart"></i> Your home address</h2>
        </div>
        <p className="pv-hint" style={{ marginTop: 0 }}>
          Providers you send a request to see this address, so they can check the distance. Your name and phone stay the same as on this account.
          Your business is not affected, and you can switch between the two from the account menu.
        </p>
        <form className="pv-form" onSubmit={submit} noValidate>
          <div className="pv-form-row">
            {field('house_no', 'House or unit no.', <input id="pv-house_no" name="house_no" className="pv-input" maxLength={50} value={form.house_no} onChange={change} disabled={saving} placeholder="Blk 5 Lot 12" />)}
            {field('street', 'Street', <input id="pv-street" name="street" className="pv-input" maxLength={150} value={form.street} onChange={change} disabled={saving} placeholder="Mabini St." />)}
          </div>
          <div className="pv-form-row">
            {field('barangay', 'Barangay', (
              <select id="pv-barangay" name="barangay" className="pv-input" value={form.barangay} onChange={change} disabled={saving}>
                <option value="">Choose a barangay</option>
                {barangays.map((b) => <option key={b.id} value={b.name}>{b.name}</option>)}
              </select>
            ), 'Only providers who serve your barangay can be booked.')}
            {field('postal_code', 'Postal code', <input id="pv-postal_code" name="postal_code" className="pv-input" inputMode="numeric" maxLength={4} value={form.postal_code} onChange={change} disabled={saving} />)}
          </div>
          <div className="pv-actions">
            <button type="button" className="pv-button pv-outline" onClick={() => navigate(-1)} disabled={saving}>Cancel</button>
            <button type="submit" className="pv-button pv-primary" disabled={saving}>
              {saving ? 'Adding…' : <>Start booking services <i className="bi bi-arrow-right"></i></>}
            </button>
          </div>
        </form>
      </section>
    </ProviderLayout>
  );
};

export default AddResidentSide;
