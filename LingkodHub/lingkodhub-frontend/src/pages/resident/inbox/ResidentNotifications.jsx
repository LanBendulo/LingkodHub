import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import NotificationList from '../../../components/notifications/NotificationList';
import '../ResidentLists.css';

const ResidentNotifications = () => (
  <MarketplaceLayout>
    <div className="rr-page">
      <div className="marketplace-container">
        <div className="rr-header rx-narrow">
          <h1>Notifications</h1>
          <p>Updates on your bookings: when a provider accepts, starts or completes a job.</p>
        </div>
        <div className="rx-narrow"><NotificationList /></div>
      </div>
    </div>
  </MarketplaceLayout>
);

export default ResidentNotifications;
