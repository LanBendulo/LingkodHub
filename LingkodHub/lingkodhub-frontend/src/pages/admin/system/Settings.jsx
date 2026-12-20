import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import EmailSettings from '../../../components/account/EmailSettings';
import PaymentSettings from '../../../components/admin/PaymentSettings';
import BookingRules from '../../../components/admin/BookingRules';
import '../../../styles/data-tables.css';
import '../../../styles/cards-and-charts.css';

const SECTIONS = [
  { id: 'payments', label: 'Payments & Fees', icon: 'bi-wallet2', note: 'Platform fee, GCash and Maya accounts' },
  { id: 'rules', label: 'Booking rules', icon: 'bi-calendar2-check', note: 'Late cancellations, auto-confirm, provider sign-ups' },
  { id: 'email', label: 'My emails', icon: 'bi-envelope', note: 'Your own email notifications' },
];

const Settings = () => {
  // ?section=email opens a section directly (the "Turn them off" link in notification emails).
  const [params] = useSearchParams();
  const [active, setActive] = useState(() => (SECTIONS.some((s) => s.id === params.get('section')) ? params.get('section') : 'payments'));

  return (
    <AdminLayout>
      <div className="page-header" style={{ marginBottom: '2rem' }}>
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>System</span>
            <i className="bi bi-chevron-right"></i>
            <span>Settings</span>
          </div>
          <h1 className="page-title">Platform Settings</h1>
          <p className="page-subtitle">Fees, payment accounts and the rules every booking follows</p>
        </div>
      </div>

      <div className="row g-4">
        <div className="col-lg-3">
          <nav className="settings-card" aria-label="Settings sections">
            <div style={{ padding: '0.75rem' }}>
              {SECTIONS.map((section) => {
                const on = active === section.id;
                return (
                  <button
                    key={section.id}
                    type="button"
                    onClick={() => setActive(section.id)}
                    aria-current={on ? 'page' : undefined}
                    className={`settings-nav-item ${on ? 'active' : ''}`}
                    style={{
                      width: '100%', padding: '0.75rem 1rem', border: 'none', borderRadius: '0.5rem', marginBottom: '0.375rem',
                      background: on ? 'rgba(37, 99, 235, 0.08)' : 'transparent', display: 'flex', alignItems: 'flex-start',
                      gap: '0.75rem', textAlign: 'left', cursor: 'pointer', color: on ? '#2563eb' : '#475569',
                    }}
                  >
                    <i className={`bi ${section.icon}`} style={{ fontSize: '1.125rem', marginTop: '0.0625rem' }}></i>
                    <span>
                      <span style={{ display: 'block', fontSize: '0.875rem', fontWeight: on ? 700 : 600 }}>{section.label}</span>
                      <span style={{ display: 'block', fontSize: '0.75rem', color: '#64748b', fontWeight: 400 }}>{section.note}</span>
                    </span>
                  </button>
                );
              })}
            </div>
          </nav>
        </div>

        <div className="col-lg-9">
          {active === 'payments' && <PaymentSettings />}
          {active === 'rules' && <BookingRules />}
          {active === 'email' && <EmailSettings />}
        </div>
      </div>
    </AdminLayout>
  );
};

export default Settings;
