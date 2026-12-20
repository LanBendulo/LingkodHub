import PublicLayout from '../../layouts/PublicLayout';
import './Register.css';

/**
 * The frame both sign-up forms share (rg-): a blue panel listing the steps on the left,
 * the form on the right. On phones the panel is replaced by a short progress bar.
 *
 * steps: [{ label, hint }], current: 1-based step number.
 * layout: the page frame (the public one by default; a signed-in user adding a side keeps their own).
 */
const RegisterShell = ({ kicker, title, intro, steps, current, note, layout: Frame = PublicLayout, children }) => {
  const step = steps[current - 1];

  return (
    <Frame>
      <section className="rg">
        <div className="pl-container">
          <div className="rg-card">
            <aside className="rg-side">
              <span className="rg-kicker">{kicker}</span>
              <h2>{title}</h2>
              {intro && <p className="rg-intro">{intro}</p>}

              <ol className="rg-steps">
                {steps.map((s, i) => {
                  const n = i + 1;
                  const state = n < current ? 'is-done' : n === current ? 'is-current' : '';
                  return (
                    <li key={s.label} className={state} aria-current={n === current ? 'step' : undefined}>
                      <span className="rg-step-marker">
                        {n < current ? <i className="bi bi-check-lg" aria-hidden="true"></i> : n}
                      </span>
                      <span className="rg-step-text">
                        <strong>{s.label}</strong>
                        {s.hint && <small>{s.hint}</small>}
                      </span>
                    </li>
                  );
                })}
              </ol>

              {note && <div className="rg-note">{note}</div>}
            </aside>

            <div className="rg-main">
              <div className="rg-progress" aria-hidden="true">
                <div className="rg-progress-text">
                  <span>Step {current} of {steps.length}</span>
                  <strong>{step?.label}</strong>
                </div>
                <div className="rg-progress-bar">
                  {steps.map((s, i) => (
                    <span key={s.label} className={i < current ? 'is-on' : ''}></span>
                  ))}
                </div>
              </div>
              <p className="rg-count">Step {current} of {steps.length}</p>
              {children}
            </div>
          </div>
        </div>
      </section>
    </Frame>
  );
};

export default RegisterShell;
