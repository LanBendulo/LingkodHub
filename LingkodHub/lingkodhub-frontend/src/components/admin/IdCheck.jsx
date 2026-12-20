import './IdCheck.css';

/**
 * Results of the automatic ID check (App\Services\IdChecks on the API): advice for the admin, never a decision.
 * IdCheckChip is the short badge on the providers list; IdCheckPanel is the full result in the review window.
 */

const RISKS = {
  high: { label: 'Strong warning signs', icon: 'bi-exclamation-octagon-fill' },
  review: { label: 'Look closely', icon: 'bi-exclamation-triangle-fill' },
  clear: { label: 'No problems found', icon: 'bi-check-circle-fill' },
  none: { label: 'Not checked yet', icon: 'bi-hourglass-split' },
};

const AI_ERRORS = {
  'bad-key': 'The AI key on the server was rejected. Check ANTHROPIC_API_KEY in .env.',
  busy: 'The AI service was busy. Try again in a minute.',
  unreachable: "Couldn't reach the AI service. Check the server's internet connection and try again.",
  declined: 'The AI declined to look at these photos.',
  'no-usable-image': "The AI couldn't use these pictures (unsupported or damaged files).",
};

const SIDES = { front: 'Front', back: 'Back' };

const formatDate = (iso) => new Date(iso).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });

export function IdCheckChip({ check }) {
  const risk = RISKS[check?.risk ?? 'none'];
  return (
    <span className={`idc-chip idc-${check?.risk ?? 'none'}`} title="Automatic ID check">
      <i className={`bi ${risk.icon}`} aria-hidden="true"></i> ID check: {risk.label}
    </span>
  );
}

function AiLine({ ai, aiEnabled }) {
  if (ai?.used) {
    return (
      <p className="idc-ai">
        <i className="bi bi-stars" aria-hidden="true"></i>
        <span><strong>AI:</strong> {ai.summary} <span className="idc-muted">({ai.model})</span></span>
      </p>
    );
  }
  let text;
  if (ai?.error) text = AI_ERRORS[ai.error] ?? "The AI check didn't work this time. Try again later.";
  else if (ai?.skipped === 'no-consent') text = 'AI check skipped: this applicant never agreed to it (they applied before it was part of sign-up). The checks on our own server still ran.';
  else if (!aiEnabled) text = "AI check is off. To turn it on, add an ANTHROPIC_API_KEY to the server's .env file (see the README).";
  else if (ai?.skipped === 'off') text = 'The AI check was off when this ran. Check again to include it.';
  else if (ai?.skipped === 'not-requested') text = "The AI hasn't looked at this ID yet. It only runs when you ask, because each check costs a little. Press Check with AI to ask it.";
  if (!text) return null;
  return (
    <p className="idc-ai idc-ai-off">
      <i className="bi bi-info-circle" aria-hidden="true"></i>
      <span>{text}</span>
    </p>
  );
}

function buttonLabel(check, aiEnabled, busy) {
  if (busy) return 'Checking…';
  if (aiEnabled) return check?.ai?.used ? 'Check again' : 'Check with AI';
  return check ? 'Check again' : 'Run check';
}

export default function IdCheckPanel({ check, aiEnabled, onRecheck, busy }) {
  const riskKey = check?.risk ?? 'none';
  const risk = RISKS[riskKey];
  const findings = check?.findings ?? [];
  const warnings = [...findings.filter((f) => f.risk === 'high'), ...findings.filter((f) => f.risk === 'review')];
  const details = findings.filter((f) => f.risk === 'info');

  return (
    <div className={`idc-panel idc-${riskKey}`}>
      <div className="idc-head">
        <div className="idc-title">
          <i className={`bi ${risk.icon}`} aria-hidden="true"></i>
          <div>
            <strong>Automatic ID check: {risk.label}</strong>
            <span className="idc-muted">
              {check
                ? check.summary
                : aiEnabled
                  ? 'New applications get the file checks within a minute. The AI looks only when you press Check with AI.'
                  : 'New applications are checked within a minute. You can also run it now.'}
            </span>
          </div>
        </div>
        <button type="button" className="idc-button" onClick={onRecheck} disabled={busy}>
          <i className={`bi ${busy ? 'bi-arrow-repeat idc-spin' : aiEnabled && !check?.ai?.used ? 'bi-stars' : 'bi-arrow-clockwise'}`} aria-hidden="true"></i>
          {buttonLabel(check, aiEnabled, busy)}
        </button>
      </div>

      {warnings.length > 0 && (
        <ul className="idc-list">
          {warnings.map((f, i) => (
            <li key={i} className={`idc-item idc-item-${f.risk}`}>
              <i className={`bi ${f.risk === 'high' ? 'bi-exclamation-octagon-fill' : 'bi-exclamation-triangle-fill'}`} aria-hidden="true"></i>
              <span>
                {f.message}
                <span className="idc-tags">
                  <span className="idc-tag">{f.source === 'ai' ? 'AI' : 'File check'}</span>
                  {SIDES[f.side] && <span className="idc-tag">{SIDES[f.side]}</span>}
                </span>
              </span>
            </li>
          ))}
        </ul>
      )}

      {check && <AiLine ai={check.ai} aiEnabled={aiEnabled} />}
      {!check && !aiEnabled && <AiLine ai={null} aiEnabled={false} />}

      {details.length > 0 && (
        <details className="idc-details">
          <summary>File details</summary>
          <ul>{details.map((f, i) => <li key={i}>{f.message}</li>)}</ul>
        </details>
      )}

      <p className="idc-note">
        This check only advises. It can miss a good fake or flag a real ID, so compare the ID and selfie yourself before deciding.
        {check && <> Checked {formatDate(check.checkedAt)}.</>}
      </p>
    </div>
  );
}
