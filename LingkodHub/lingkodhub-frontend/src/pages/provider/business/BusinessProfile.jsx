import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import EmailSettings from '../../../components/account/EmailSettings';
import api, { getErrorMessage } from '../../../api/client';
import { formatDateTime } from '../../../utils/bookings';
import { formatRating, initials, isQuote, peso, priceSuffix } from '../../../utils/providers';
import { useProviderRequests } from '../../../hooks/useProviderRequests';
import { NameChangeCard } from '../../../components/provider/ProviderRequests';
import '../ProviderPages.css';
import '../../../styles/cards-and-charts.css';

const VERIFICATION = {
  approved: { label: 'Verified by LingkodHub', color: '#166534', bg: '#dcfce7', icon: 'bi-patch-check-fill' },
  pending: { label: 'Waiting for review', color: '#92400e', bg: '#fef3c7', icon: 'bi-hourglass-split' },
  rejected: { label: 'Not approved', color: '#991b1b', bg: '#fee2e2', icon: 'bi-x-circle-fill' },
};

const toForm = (p) => ({
  business_phone: p.businessPhone ?? '',
  experience_years: String(p.experienceYears ?? 0),
  address: p.address ?? '',
  barangay: p.barangay ?? '',
  postal_code: p.postalCode ?? '',
  bio: p.bio ?? '',
  introduction: p.introduction ?? '',
});

/** The provider's business profile. The business name changes through a request LingkodHub approves. */
const BusinessProfile = () => {
  const [profile, setProfile] = useState(null);
  const [barangays, setBarangays] = useState([]);
  const [loadError, setLoadError] = useState('');
  const [form, setForm] = useState(null); // set while editing
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const logoInput = useRef(null);
  const requests = useProviderRequests();

  useEffect(() => {
    let cancelled = false;
    Promise.all([api.get('/provider/profile'), api.get('/barangays')])
      .then(([p, b]) => {
        if (cancelled) return;
        setProfile(p.data.data);
        setBarangays(b.data.data);
      })
      .catch((err) => { if (!cancelled) setLoadError(getErrorMessage(err, 'Could not load your profile.')); });
    return () => { cancelled = true; };
  }, []);

  const startEditing = () => { setForm(toForm(profile)); setErrors({}); setNotice(''); setError(''); };
  const change = (e) => {
    setForm((prev) => ({ ...prev, [e.target.name]: e.target.value }));
    setErrors((prev) => ({ ...prev, [e.target.name]: undefined }));
  };

  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    setError('');
    try {
      const { data } = await api.put('/provider/profile', { ...form, experience_years: Number(form.experience_years) });
      setProfile(data.data);
      setForm(null);
      setNotice(data.message);
    } catch (err) {
      const fieldErrors = err.response?.status === 422 ? err.response.data.errors : null;
      if (fieldErrors) setErrors(Object.fromEntries(Object.entries(fieldErrors).map(([k, v]) => [k, v[0]])));
      else setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const uploadLogo = async (e) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      setError('The logo must be 5 MB or smaller.');
      return;
    }
    const body = new FormData();
    body.append('logo', file);
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post('/provider/profile/logo', body);
      setProfile(data.data);
      setNotice(data.message);
    } catch (err) {
      setError(err.response?.data?.errors?.logo?.[0] ?? getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const removeLogo = async () => {
    if (!window.confirm('Remove your logo?')) return;
    setSaving(true);
    try {
      const { data } = await api.delete('/provider/profile/logo');
      setProfile(data.data);
      setNotice(data.message);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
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

  const status = VERIFICATION[profile?.verificationStatus] ?? VERIFICATION.pending;

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Account</span>
            <i className="bi bi-chevron-right"></i>
            <span>Profile</span>
          </div>
          <h1 className="page-title">Business Profile</h1>
          <p className="page-subtitle">What residents see about you when they choose a provider</p>
        </div>
        {profile && (
          <div className="header-actions-right">
            <Link to={`/resident/provider/${profile.id}`} className="pv-button pv-outline" target="_blank" rel="noreferrer">
              <i className="bi bi-box-arrow-up-right"></i> Public page
            </Link>
          </div>
        )}
      </div>

      {loadError && <div className="pv-alert pv-alert-danger">{loadError}</div>}
      {error && <div className="pv-alert pv-alert-danger">{error}</div>}
      {notice && <div className="pv-alert pv-alert-success"><i className="bi bi-check-circle me-1"></i>{notice}</div>}
      {!profile && !loadError && <div className="pv-loading">Loading…</div>}

      {profile && (
        <>
          <section className="pv-card">
            <div className="pv-profile-head">
              {profile.logo
                ? <img src={profile.logo} alt={`${profile.businessName} logo`} className="pv-logo" />
                : <div className="pv-logo" aria-hidden="true">{initials(profile.businessName)}</div>}
              <div style={{ flex: 1, minWidth: 220 }}>
                <h2 style={{ fontSize: '1.375rem', fontWeight: 700, margin: 0, color: '#0f172a' }}>{profile.businessName}</h2>
                <NameChangeCard
                  payload={requests.payload}
                  formerName={profile.formerName}
                  onChange={(next, message) => { requests.setPayload(next); setNotice(message); setError(''); }}
                />
                <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap', marginTop: '0.5rem' }}>
                  <span className="pv-badge" style={{ color: status.color, background: status.bg }}><i className={`bi ${status.icon} me-1`}></i>{status.label}</span>
                  <span className="pv-badge" style={{ color: '#1e293b', background: '#f1f5f9' }}>★ {formatRating(profile.averageRating)} · {profile.totalReviews} reviews</span>
                </div>
              </div>
              <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
                <input ref={logoInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={uploadLogo} aria-label="Logo file" />
                <button type="button" className="pv-button pv-outline" onClick={() => logoInput.current?.click()} disabled={saving}>
                  <i className="bi bi-image"></i> {profile.logo ? 'Change logo' : 'Add logo'}
                </button>
                {profile.logo && <button type="button" className="pv-button pv-danger" onClick={removeLogo} disabled={saving}>Remove</button>}
              </div>
            </div>
            {profile.application?.remarks && profile.verificationStatus !== 'approved' && (
              <div className="pv-alert pv-alert-info" style={{ marginTop: '1rem', marginBottom: 0 }}>Admin remarks: {profile.application.remarks}</div>
            )}
          </section>

          <section className="pv-card">
            <div className="pv-card-head">
              <h2><i className="bi bi-briefcase"></i> Business details</h2>
              {!form && <button type="button" className="pv-button pv-primary" onClick={startEditing}><i className="bi bi-pencil"></i> Edit</button>}
            </div>

            {!form ? (
              <dl className="pv-dl">
                <dt>Business phone</dt><dd>{profile.businessPhone || '—'}</dd>
                <dt>Experience</dt><dd>{profile.experienceYears} year{profile.experienceYears === 1 ? '' : 's'}</dd>
                <dt>Address</dt><dd>{[profile.address, profile.barangay, 'Davao City', profile.postalCode].filter(Boolean).join(', ')}</dd>
                <dt>Introduction</dt><dd>{profile.introduction || '—'}</dd>
                <dt>About the business</dt><dd style={{ whiteSpace: 'pre-line' }}>{profile.bio || '—'}</dd>
              </dl>
            ) : (
              <form className="pv-form" onSubmit={save} noValidate>
                <div className="pv-form-row">
                  {field('business_phone', 'Business phone', <input id="pv-business_phone" name="business_phone" className="pv-input" value={form.business_phone} onChange={change} disabled={saving} placeholder="09171234567" />, 'Shown to residents after you accept their booking.')}
                  {field('experience_years', 'Years of experience', <input id="pv-experience_years" name="experience_years" type="number" min="0" max="80" className="pv-input" value={form.experience_years} onChange={change} disabled={saving} />)}
                </div>
                {field('address', 'House no. and street', <input id="pv-address" name="address" className="pv-input" maxLength={255} value={form.address} onChange={change} disabled={saving} />)}
                <div className="pv-form-row">
                  {field('barangay', 'Barangay', (
                    <select id="pv-barangay" name="barangay" className="pv-input" value={form.barangay} onChange={change} disabled={saving}>
                      <option value="">Choose a barangay</option>
                      {barangays.map((b) => <option key={b.id} value={b.name}>{b.name}</option>)}
                    </select>
                  ), 'Where your business is. The barangays you serve are set on Working Hours & Areas.')}
                  {field('postal_code', 'Postal code', <input id="pv-postal_code" name="postal_code" className="pv-input" inputMode="numeric" maxLength={4} value={form.postal_code} onChange={change} disabled={saving} />)}
                </div>
                {field('introduction', 'Short introduction', <textarea id="pv-introduction" name="introduction" className="pv-input" rows={2} maxLength={1000} value={form.introduction} onChange={change} disabled={saving} />, 'One or two sentences at the top of your public page.')}
                {field('bio', 'About the business', <textarea id="pv-bio" name="bio" className="pv-input" rows={5} maxLength={2000} value={form.bio} onChange={change} disabled={saving} />)}
                <div className="pv-actions">
                  <button type="button" className="pv-button pv-outline" onClick={() => setForm(null)} disabled={saving}>Cancel</button>
                  <button type="submit" className="pv-button pv-primary" disabled={saving}>{saving ? 'Saving…' : 'Save profile'}</button>
                </div>
              </form>
            )}
          </section>

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <h2><i className="bi bi-tools"></i> Services</h2>
                <Link to="/provider/services" className="pv-link">Manage <i className="bi bi-arrow-right"></i></Link>
              </div>
              <ul className="pv-jobs">
                {profile.services.map((s) => (
                  <li key={s.id} className="pv-job" style={{ padding: '0.5rem 0.75rem' }}>
                    <div className="pv-job-main"><div className="pv-job-title" style={{ fontSize: '0.875rem' }}>{s.name}</div></div>
                    <strong style={{ whiteSpace: 'nowrap' }}>
                      {peso(s.price)}{(s.priceUnit || isQuote(s)) && <span className="pv-service-unit">{priceSuffix(s)}</span>}
                    </strong>
                    {!s.isAvailable && <span className="pv-badge" style={{ color: '#475569', background: '#f1f5f9' }}>Hidden</span>}
                  </li>
                ))}
              </ul>
            </section>

            <section className="pv-card">
              <div className="pv-card-head">
                <h2><i className="bi bi-geo-alt"></i> Service areas</h2>
                <Link to="/provider/schedule" className="pv-link">Manage <i className="bi bi-arrow-right"></i></Link>
              </div>
              <div className="pv-chips">
                {profile.serviceAreas.length
                  ? profile.serviceAreas.map((a) => <span key={a} className="pv-chip">{a}</span>)
                  : <span className="pv-hint">Only your own barangay ({profile.barangay}).</span>}
              </div>
            </section>
          </div>

          <section className="pv-card">
            <div className="pv-card-head"><h2><i className="bi bi-person"></i> Account owner</h2></div>
            <dl className="pv-dl">
              <dt>Name</dt><dd>{profile.owner?.name}</dd>
              <dt>Email</dt><dd>{profile.owner?.email}</dd>
              <dt>Phone</dt><dd>{profile.owner?.phone || '—'}</dd>
              <dt>Member since</dt><dd>{profile.memberSince ? formatDateTime(profile.memberSince) : '—'}</dd>
            </dl>
          </section>

          <EmailSettings className="pv-email-settings" />
        </>
      )}
    </ProviderLayout>
  );
};

export default BusinessProfile;
