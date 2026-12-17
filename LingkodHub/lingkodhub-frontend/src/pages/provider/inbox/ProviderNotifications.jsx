import ProviderLayout from '../../../layouts/ProviderLayout';
import NotificationList from '../../../components/notifications/NotificationList';
import '../ProviderPages.css';

const ProviderNotifications = () => (
  <ProviderLayout>
    <div className="page-header">
      <div>
        <div className="breadcrumb-nav">
          <i className="bi bi-house-door"></i>
          <span>Account</span>
          <i className="bi bi-chevron-right"></i>
          <span>Notifications</span>
        </div>
        <h1 className="page-title">Notifications</h1>
        <p className="page-subtitle">New booking requests, cancellations, reviews and updates on your application</p>
      </div>
    </div>
    <NotificationList />
  </ProviderLayout>
);

export default ProviderNotifications;
