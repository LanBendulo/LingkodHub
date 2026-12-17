import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import NotificationList from '../../../components/notifications/NotificationList';
import '../ResidentLists.css';

const ResidentNotifications = () => (
  <MarketplaceLayout showSearch={false}>
    <div className="rr-page">
      <div className="marketplace-container" style={{ maxWidth: '860px' }}>
        <div className="rr-header">
          <h1>Notifications</h1>
          <p>Updates on your bookings: when a provider accepts, starts or completes a job.</p>
        </div>
        <NotificationList />
      </div>
    </div>
  </MarketplaceLayout>
);

export default ResidentNotifications;
