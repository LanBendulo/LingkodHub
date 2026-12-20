import PublicLayout from '../../layouts/PublicLayout';
import './Register.css';

/**
 * A centred result card after signing up (or when sign-ups are closed). tone: success | muted.
 * layout: the page frame (the public one by default).
 */
const RegisterResult = ({ icon, tone = 'success', title, lead, layout: Frame = PublicLayout, children }) => (
  <Frame>
    <section className="rg">
      <div className="pl-container">
        <div className="rg-done">
          <span className={`rg-done-icon is-${tone}`}><i className={`bi ${icon}`} aria-hidden="true"></i></span>
          <h1>{title}</h1>
          {lead && <p className="rg-done-lead">{lead}</p>}
          {children}
        </div>
      </div>
    </section>
  </Frame>
);

export default RegisterResult;
