import PublicLayout from '../../layouts/PublicLayout';
import './Register.css';

/** A centred result card after signing up (or when sign-ups are closed). tone: success | muted */
const RegisterResult = ({ icon, tone = 'success', title, lead, children }) => (
  <PublicLayout>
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
  </PublicLayout>
);

export default RegisterResult;
