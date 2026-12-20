import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import EmailSettings from '../../../components/account/EmailSettings';
import api, { getErrorMessage } from '../../../api/client';
import { useAuth } from '../../../hooks/useAuth';
import { hasSide } from '../../../utils/sides';
import '../../../styles/resident-account.css';

const BUSINESS_STATUS = {
  pending: 'Your application is waiting for an admin to review it. You can keep booking services meanwhile.',
  approved: 'Residents can find and book you. Switch to your business to answer requests and manage your services.',
  rejected: 'Your application was not approved. The reason is on your business profile.',
};

/** The account's business side: start one, or go to it. */
const BusinessCard = ({ user }) => {
  const hasBusiness = hasSide(user, 'provider');
  return (
    <section className="ra-card">
      <div className="ra-card-head">
        <div>
          <h2><i className="bi bi-shop"></i> {hasBusiness ? 'Your business' : 'Offer your services'}</h2>
          <p>
            {hasBusiness
              ? BUSINESS_STATUS[user.providerStatus] ?? BUSINESS_STATUS.pending
              : 'Good with repairs, cleaning or other home services? Add a business to this account and get booked by residents near you. An admin checks your ID first.'}
          </p>
        </div>
      </div>
      <Link to={hasBusiness ? '/provider/dashboard' : '/resident/become-provider'} className="ra-button ra-primary">
        {hasBusiness ? <>Switch to my business <i className="bi bi-arrow-left-right"></i></> : <>Add a business <i className="bi bi-arrow-right"></i></>}
      </Link>
    </section>
  );
};

const fieldErrors = (err) => {
  const errors = err.response?.status === 422 ? err.response.data.errors : null;
  return errors ? Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]])) : null;
};

const toForm = (p) => ({
  first_name: p.firstName ?? '',
  last_name: p.lastName ?? '',
  phone: p.phone ?? '',
  house_no: p.houseNo ?? '',
  street: p.street ?? '',
  barangay: p.barangay ?? '',
  postal_code: p.postalCode ?? '',
});

const memberSince = (iso) => (iso ? new Date(iso).toLocaleDateString('en-PH', { month: 'long', year: 'numeric' }) : '—');

/** One input with its label and error, for the forms below. */
const Field = ({ name, label, errors, hint, children }) => (
  <div className="ra-field">
    <label htmlFor={`ra-${name}`}>{label}</label>
    {children}
    {errors[name] ? <div className="ra-error" id={`ra-${name}-error`}>{errors[name]}</div> : hint && <div className="ra-hint">{hint}</div>}
  </div>
);

/** Change the login email: needs the current password. */
const EmailForm = ({ currentEmail, onChanged }) => {
  const [form, setForm] = useState({ email: '', current_password: '' });
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const change = (e) => { setForm({ ...form, [e.target.name]: e.target.value }); setErrors({ ...errors, [e.target.name]: undefined }); };

  const submit = async (e) => {
    e.preventDefault();
    setSaving(true);
    try {
      const { data } = await api.put('/account/email', form);
      setForm({ email: '', current_password: '' });
      setErrors({});
      onChanged(data);
    } catch (err) {
      setErrors(fieldErrors(err) ?? { email: getErrorMessage(err) });
    } finally {
      setSaving(false);
    }
  };

  return (
    <form className="ra-form" onSubmit={submit} noValidate>
      <div className="ra-row">
        <Field name="email" label="New email" errors={errors} hint={`Now: ${currentEmail}`}>
          <input id="ra-email" name="email" type="email" autoComplete="email" className="ra-input" value={form.email} onChange={change}
            disabled={saving} aria-invalid={!!errors.email} />
        </Field>
        <Field name="current_password" label="Current password" errors={errors}>
          <input id="ra-current_password" name="current_password" type="password" autoComplete="current-password" className="ra-input"
            value={form.current_password} onChange={change} disabled={saving} aria-invalid={!!errors.current_password} />
        </Field>
      </div>
      <div className="ra-actions">
        <button type="submit" className="ra-button ra-primary" disabled={saving || !form.email || !form.current_password}>
          {saving ? 'Saving…' : 'Change email'}
        </button>
      </div>
    </form>
  );
};

/** Change the password: needs the current one; signs out other devices. */
const PasswordForm = ({ onChanged }) => {
  const empty = { current_password: '', password: '', password_confirmation: '' };
  const [form, setForm] = useState(empty);
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const change = (e) => { setForm({ ...form, [e.target.name]: e.target.value }); setErrors({ ...errors, [e.target.name]: undefined }); };

  const submit = async (e) => {
    e.preventDefault();
    if (form.password !== form.password_confirmation) {
      setErrors({ password_confirmation: 'The new passwords do not match.' });
      return;
    }
    setSaving(true);
    try {
      const { data } = await api.put('/account/password', form);
      setForm(empty);
      setErrors({});
      onChanged(data);
    } catch (err) {
      setErrors(fieldErrors(err) ?? { password: getErrorMessage(err) });
    } finally {
      setSaving(false);
    }
  };

  return (
    <form className="ra-form" onSubmit={submit} noValidate>
      <Field name="pw_current" label="Current password" errors={{ pw_current: errors.current_password }}>
        <input id="ra-pw_current" name="current_password" type="password" autoComplete="current-password" className="ra-input"
          value={form.current_password} onChange={change} disabled={saving} aria-invalid={!!errors.current_password} />
      </Field>
      <div className="ra-row">
        <Field name="password" label="New password" errors={errors} hint="At least 8 characters.">
          <input id="ra-password" name="password" type="password" autoComplete="new-password" className="ra-input"
            value={form.password} onChange={change} disabled={saving} aria-invalid={!!errors.password} />
        </Field>
        <Field name="password_confirmation" label="New password again" errors={errors}>
          <input id="ra-password_confirmation" name="password_confirmation" type="password" autoComplete="new-password" className="ra-input"
            value={form.password_confirmation} onChange={change} disabled={saving} aria-invalid={!!errors.password_confirmation} />
        </Field>
      </div>
      <div className="ra-hint" style={{ marginTop: 0 }}>Changing your password signs you out on your other phones and computers.</div>
      <div className="ra-actions">
        <button type="submit" className="ra-button ra-primary" disabled={saving || !form.current_password || !form.password}>
          {saving ? 'Saving…' : 'Change password'}
        </button>
      </div>
    </form>
  );
};

/** The resident's account: name, phone and home address (filled into new bookings), photo, email and password. */
const ResidentProfile = () => {
  const { user, updateUser } = useAuth();
  const [profile, setProfile] = useState(null);
  const [barangays, setBarangays] = useState([]);
  const [loadError, setLoadError] = useState('');
  const [form, setForm] = useState(null); // set while editing
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const photoInput = useRef(null);

  useEffect(() => {
    let cancelled = false;
    Promise.all([api.get('/resident/profile'), api.get('/barangays')])
      .then(([p, b]) => {
        if (cancelled) return;
        setProfile(p.data.data);
        setBarangays(b.data.data);
      })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load your profile.')); });
    return () => { cancelled = true; };
  }, []);

  /** After any change: show the new profile, refresh the name/photo in the header, and say what happened. */
  const applied = (data) => {
    if (data.data) setProfile(data.data);
    if (data.user) updateUser(data.user);
    setNotice(data.message ?? '');
    setError('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const startEditing = () => { setForm(toForm(profile)); setErrors({}); setNotice(''); setError(''); };
  const change = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
    setErrors((prev) => ({ ...prev, [name]: undefined }));
  };

  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    try {
      const { data } = await api.put('/resident/profile', form);
      setForm(null);
      applied(data);
    } catch (err) {
      const fields = fieldErrors(err);
      if (fields) setErrors(fields);
      else setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const uploadPhoto = async (e) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      setError('The photo must be 5 MB or smaller.');
      return;
    }
    const body = new FormData();
    body.append('photo', file);
    setSaving(true);
    try {
      const { data } = await api.post('/resident/profile/photo', body);
      applied(data);
    } catch (err) {
      setError(err.response?.data?.errors?.photo?.[0] ?? getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const removePhoto = async () => {
    if (!window.confirm('Remove your photo?')) return;
    setSaving(true);
    try {
      const { data } = await api.delete('/resident/profile/photo');
      applied(data);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const input = (name, props = {}) => (
    <input id={`ra-${name}`} name={name} className="ra-input" value={form[name]} onChange={change} disabled={saving}
      aria-invalid={!!errors[name]} aria-describedby={errors[name] ? `ra-${name}-error` : undefined} {...props} />
  );

  return (
    <MarketplaceLayout>
      <div className="ra-page">
        <div className="marketplace-container">
          <div className="ra-header">
            <h1>My Profile</h1>
            <p>Your details, home address and login</p>
          </div>

          {loadError && <div className="ra-alert ra-alert-danger">{loadError}</div>}
          {error && <div className="ra-alert ra-alert-danger" role="alert">{error}</div>}
          {notice && <div className="ra-alert ra-alert-success" role="status"><i className="bi bi-check-circle me-1"></i>{notice}</div>}
          {!profile && !loadError && <div className="ra-loading">Loading…</div>}

          {profile && (
            <div className="ra-layout">
              <aside>
                <section className="ra-card ra-summary">
                  <img src={user?.avatar} alt="" className="ra-photo" />
                  <h2>{profile.firstName} {profile.lastName}</h2>
                  <p className="ra-email">{profile.email}</p>
                  <input ref={photoInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={uploadPhoto} aria-label="Photo file" />
                  <div className="ra-photo-actions">
                    <button type="button" className="ra-button ra-outline" onClick={() => photoInput.current?.click()} disabled={saving}>
                      <i className="bi bi-camera"></i> {profile.profilePhoto ? 'Change photo' : 'Add photo'}
                    </button>
                    {profile.profilePhoto && (
                      <button type="button" className="ra-button ra-danger" onClick={removePhoto} disabled={saving}>Remove</button>
                    )}
                  </div>
                  <dl className="ra-facts">
                    <div><dt>Member since</dt><dd>{memberSince(profile.memberSince)}</dd></div>
                    <div><dt>Bookings</dt><dd>{profile.stats.bookings}</dd></div>
                    <div><dt>Completed jobs</dt><dd>{profile.stats.completed}</dd></div>
                    <div><dt>Reviews given</dt><dd>{profile.stats.reviews}</dd></div>
                    {profile.stats.lateCancellations > 0 && (
                      <div><dt>Late cancellations</dt><dd>{profile.stats.lateCancellations}</dd></div>
                    )}
                  </dl>
                </section>
              </aside>

              <div>
                <section className="ra-card">
                  <div className="ra-card-head">
                    <div>
                      <h2><i className="bi bi-person"></i> Details and home address</h2>
                      <p>Providers see your name and phone on accepted bookings. New bookings start with this address.</p>
                    </div>
                    {!form && <button type="button" className="ra-button ra-primary" onClick={startEditing}><i className="bi bi-pencil"></i> Edit</button>}
                  </div>

                  {!form ? (
                    <dl className="ra-dl">
                      <dt>Name</dt><dd>{profile.firstName} {profile.lastName}</dd>
                      <dt>Phone</dt><dd>{profile.phone}</dd>
                      <dt>Home address</dt>
                      <dd>{[[profile.houseNo, profile.street].filter(Boolean).join(' '), profile.barangay, profile.city, profile.postalCode].filter(Boolean).join(', ')}</dd>
                    </dl>
                  ) : (
                    <form className="ra-form" onSubmit={save} noValidate>
                      <div className="ra-row">
                        <Field name="first_name" label="First name" errors={errors}>{input('first_name', { autoComplete: 'given-name', maxLength: 100 })}</Field>
                        <Field name="last_name" label="Last name" errors={errors}>{input('last_name', { autoComplete: 'family-name', maxLength: 100 })}</Field>
                      </div>
                      <Field name="phone" label="Phone" errors={errors} hint="e.g. 09171234567">{input('phone', { type: 'tel', autoComplete: 'tel' })}</Field>
                      <div className="ra-row">
                        <Field name="house_no" label="House / unit / lot no." errors={errors}>{input('house_no', { maxLength: 50 })}</Field>
                        <Field name="street" label="Street" errors={errors}>{input('street', { maxLength: 150, autoComplete: 'address-line1' })}</Field>
                      </div>
                      <div className="ra-row">
                        <Field name="barangay" label="Barangay" errors={errors}>
                          <select id="ra-barangay" name="barangay" className="ra-input" value={form.barangay} onChange={change} disabled={saving} aria-invalid={!!errors.barangay}>
                            <option value="">Choose a barangay</option>
                            {barangays.map((b) => <option key={b.id} value={b.name}>{b.name}</option>)}
                          </select>
                        </Field>
                        <Field name="postal_code" label="Postal code" errors={errors}>{input('postal_code', { inputMode: 'numeric', maxLength: 4 })}</Field>
                      </div>
                      <div className="ra-actions">
                        <button type="button" className="ra-button ra-outline" onClick={() => setForm(null)} disabled={saving}>Cancel</button>
                        <button type="submit" className="ra-button ra-primary" disabled={saving}>{saving ? 'Saving…' : 'Save'}</button>
                      </div>
                    </form>
                  )}
                </section>

                <BusinessCard user={user} />

                <section className="ra-card">
                  <div className="ra-card-head">
                    <div>
                      <h2><i className="bi bi-envelope"></i> Login email</h2>
                      <p>The email you log in with. Your current password is needed to change it.</p>
                    </div>
                  </div>
                  <EmailForm currentEmail={profile.email} onChanged={(data) => { setProfile({ ...profile, email: data.user.email }); applied(data); }} />
                </section>

                <EmailSettings />

                <section className="ra-card">
                  <div className="ra-card-head">
                    <div>
                      <h2><i className="bi bi-shield-lock"></i> Password</h2>
                    </div>
                  </div>
                  <PasswordForm onChanged={applied} />
                </section>
              </div>
            </div>
          )}
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default ResidentProfile;
