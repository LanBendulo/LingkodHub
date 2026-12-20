import { useCallback, useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import './ProviderReviewModal.css';
import { STATUS_LABELS } from './providerStatus';
import { peso, priceRange, priceSuffix } from '../../utils/providers';
import IdCheckPanel from './IdCheck';

const ID_TYPE_LABELS = {
  'national-id': 'National ID (PhilSys)',
  'drivers-license': "Driver's License",
  passport: 'Passport',
  umid: 'UMID',
  'prc-id': 'PRC ID',
  'postal-id': 'Postal ID',
  'voters-id': "Voter's ID",
};



const formatDate = (iso) =>
  iso ? new Date(iso).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' }) : '—';

/** A private document image. The link is only valid for a few minutes, so offer a reload if it fails. */
const DocumentImage = ({ label, url, onExpired }) => {
  const [failed, setFailed] = useState(false);

  return (
    <figure className="prm-doc">
      <figcaption>{label}</figcaption>
      {!url ? (
        <div className="prm-doc-missing">Not provided</div>
      ) : failed ? (
        <div className="prm-doc-missing">
          Could not load the image (links expire after 10 minutes).
          <button type="button" className="prm-link-button" onClick={onExpired}>Reload documents</button>
        </div>
      ) : (
        <a href={url} target="_blank" rel="noreferrer" title="Open full size">
          <img src={url} alt={label} onError={() => setFailed(true)} />
        </a>
      )}
    </figure>
  );
};

const ProviderReviewModal = ({ providerId, onClose, onDecided }) => {
  const [provider, setProvider] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [remarks, setRemarks] = useState('');
  const [actionError, setActionError] = useState('');
  const [submitting, setSubmitting] = useState(null); // 'approve' | 'reject' | null
  const [reloadKey, setReloadKey] = useState(0);
  const [aiCheckEnabled, setAiCheckEnabled] = useState(false);
  const [checking, setChecking] = useState(false);
  const [checkError, setCheckError] = useState('');

  const load = useCallback(() => setReloadKey((key) => key + 1), []);

  useEffect(() => {
    let cancelled = false;
    api.get(`/admin/providers/${providerId}`)
      .then(({ data }) => {
        if (cancelled) return;
        setProvider(data.data);
        setAiCheckEnabled(!!data.meta?.aiCheckEnabled);
        setLoadError('');
      })
      .catch((error) => { if (!cancelled) setLoadError(getErrorMessage(error, 'Could not load this provider.')); });
    return () => { cancelled = true; };
  }, [providerId, reloadKey]);

  useEffect(() => {
    const onKey = (event) => { if (event.key === 'Escape' && !submitting) onClose(); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose, submitting]);

  const decide = async (decision) => {
    if (decision === 'reject' && !remarks.trim()) {
      setActionError('Please tell the provider why their application was rejected.');
      return;
    }
    setSubmitting(decision);
    setActionError('');
    try {
      const { data } = await api.post(`/admin/providers/${providerId}/${decision}`, { remarks: remarks.trim() || null });
      setProvider((current) => ({ ...current, ...data.data }));
      onDecided(data.message);
    } catch (error) {
      setActionError(getErrorMessage(error));
      if (error.response?.status === 409) load(); // someone else already decided; show the current state
    } finally {
      setSubmitting(null);
    }
  };

  // Runs the automatic ID check again; with the AI check on it can take up to a minute.
  const recheck = async () => {
    setChecking(true);
    setCheckError('');
    try {
      const { data } = await api.post(`/admin/providers/${providerId}/id-check`);
      setProvider(data.data);
      setAiCheckEnabled(!!data.meta?.aiCheckEnabled);
      setReloadKey((key) => key + 1); // new links to the pictures came with it
    } catch (error) {
      setCheckError(getErrorMessage(error, 'Could not check the ID. Please try again.'));
    } finally {
      setChecking(false);
    }
  };

  const isPending = provider?.verificationStatus === 'pending';
  // The API refuses to approve someone whose email isn't confirmed (they must be reachable).
  const emailUnconfirmed = provider?.owner?.emailVerified === false;

  return (
    <div className="prm-backdrop" onMouseDown={(e) => { if (e.target === e.currentTarget && !submitting) onClose(); }}>
      <div className="prm-modal" role="dialog" aria-modal="true" aria-labelledby="prm-title">
        <header className="prm-header">
          <div>
            <h2 id="prm-title">{provider?.businessName ?? 'Provider application'}</h2>
            {provider && (
              <span className={`status-badge status-${provider.verificationStatus}`}>
                {STATUS_LABELS[provider.verificationStatus] ?? provider.verificationStatus}
              </span>
            )}
          </div>
          <button type="button" className="prm-close" onClick={onClose} disabled={!!submitting} aria-label="Close">
            <i className="bi bi-x-lg"></i>
          </button>
        </header>

        <div className="prm-body">
          {loadError && <div className="prm-alert prm-alert-error">{loadError}</div>}
          {!provider && !loadError && <div className="prm-loading">Loading application…</div>}

          {provider && (
            <>
              <section className="prm-section prm-grid">
                <div>
                  <h3>Owner</h3>
                  <dl>
                    <dt>Name</dt><dd>{provider.owner.name}</dd>
                    <dt>Email</dt>
                    <dd>
                      {provider.owner.email}
                      {emailUnconfirmed && <span className="prm-tag prm-tag-warn">Not confirmed yet</span>}
                    </dd>
                    <dt>Phone</dt><dd>{provider.owner.phone || '—'}</dd>
                  </dl>
                </div>
                <div>
                  <h3>Business</h3>
                  <dl>
                    <dt>Phone</dt><dd>{provider.businessPhone || '—'}</dd>
                    <dt>Address</dt>
                    <dd>{[provider.address, provider.barangay, 'Davao City', provider.postalCode].filter(Boolean).join(', ')}</dd>
                    <dt>Experience</dt><dd>{provider.experienceYears ?? 0} year(s)</dd>
                    <dt>Service areas</dt><dd>{provider.serviceAreas?.join(', ') || '—'}</dd>
                    <dt>Late cancellations</dt><dd>{provider.lateCancellations ?? 0}</dd>
                  </dl>
                </div>
              </section>

              {(provider.bio || provider.introduction) && (
                <section className="prm-section">
                  <h3>About</h3>
                  {provider.bio && <p>{provider.bio}</p>}
                  {provider.introduction && <p className="prm-muted">“{provider.introduction}”</p>}
                </section>
              )}

              <section className="prm-section">
                <h3>Services and prices</h3>
                <table className="prm-table">
                  <thead>
                    <tr><th>Service</th><th>Category</th><th>Their price</th><th>Usual range</th></tr>
                  </thead>
                  <tbody>
                    {provider.services.map((service) => {
                      const [min, max] = priceRange(service); // the inspection fee range for quoted repairs
                      const outside = service.price < min || service.price > max;
                      return (
                        <tr key={service.id}>
                          <td>{service.name}</td>
                          <td>{service.category}</td>
                          <td className={outside ? 'prm-price-flag' : ''} title={outside ? 'Outside the usual range' : undefined}>
                            {peso(service.price)}{priceSuffix(service)} {outside && <i className="bi bi-exclamation-triangle-fill"></i>}
                          </td>
                          <td className="prm-muted">{peso(min)} – {peso(max)}{priceSuffix(service)}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </section>

              <section className="prm-section">
                <h3>Identity documents</h3>
                {provider.governmentIds.length === 0 && <p className="prm-muted">No ID was uploaded.</p>}
                {provider.governmentIds.map((id) => (
                  <div key={id.id}>
                    <p className="prm-muted">{ID_TYPE_LABELS[id.type] ?? id.type}</p>
                    <div className="prm-docs">
                      <DocumentImage key={`f${reloadKey}`} label="Front" url={id.frontUrl} onExpired={load} />
                      <DocumentImage key={`b${reloadKey}`} label="Back" url={id.backUrl} onExpired={load} />
                      {provider.selfies.slice(0, 1).map((selfie) => (
                        <DocumentImage key={`s${reloadKey}`} label="Selfie" url={selfie.url} onExpired={load} />
                      ))}
                    </div>
                    <IdCheckPanel check={id.check} aiEnabled={aiCheckEnabled} onRecheck={recheck} busy={checking} />
                  </div>
                ))}
                {checkError && <div className="prm-alert prm-alert-error" style={{ marginTop: '0.75rem' }}>{checkError}</div>}
                {provider.selfies.length === 0 && <p className="prm-muted">No selfie was taken.</p>}
              </section>

              <section className="prm-section">
                <h3>Application</h3>
                <dl className="prm-inline">
                  <dt>Submitted</dt><dd>{formatDate(provider.application?.submittedAt)}</dd>
                  {!isPending && (
                    <>
                      <dt>Reviewed</dt>
                      <dd>{formatDate(provider.application?.reviewedAt)} by {provider.application?.reviewedBy ?? '—'}</dd>
                      <dt>Remarks</dt><dd>{provider.application?.remarks || '—'}</dd>
                    </>
                  )}
                </dl>
              </section>

              {isPending && (
                <section className="prm-section">
                  <label htmlFor="prm-remarks"><h3>Remarks to the provider</h3></label>
                  <textarea
                    id="prm-remarks"
                    rows={3}
                    maxLength={1000}
                    placeholder="Required when rejecting, e.g. “The ID photo is blurry, please upload a clearer one.”"
                    value={remarks}
                    onChange={(e) => setRemarks(e.target.value)}
                  />
                </section>
              )}

              {isPending && emailUnconfirmed && (
                <div className="prm-alert prm-alert-warn">
                  <i className="bi bi-envelope-exclamation" aria-hidden="true"></i> This applicant hasn&apos;t confirmed their email yet.
                  You can approve them once they open the link we sent (they can resend it after signing in). You can still reject.
                </div>
              )}
              {actionError && <div className="prm-alert prm-alert-error">{actionError}</div>}
            </>
          )}
        </div>

        <footer className="prm-footer">
          <button type="button" className="prm-button" onClick={onClose} disabled={!!submitting}>Close</button>
          {isPending && (
            <>
              <button type="button" className="prm-button prm-button-reject" onClick={() => decide('reject')} disabled={!!submitting}>
                {submitting === 'reject' ? 'Rejecting…' : 'Reject'}
              </button>
              <button
                type="button"
                className="prm-button prm-button-approve"
                onClick={() => decide('approve')}
                disabled={!!submitting || emailUnconfirmed}
                title={emailUnconfirmed ? 'Waiting for the applicant to confirm their email' : undefined}
              >
                {submitting === 'approve' ? 'Approving…' : 'Approve provider'}
              </button>
            </>
          )}
        </footer>
      </div>
    </div>
  );
};

export default ProviderReviewModal;
