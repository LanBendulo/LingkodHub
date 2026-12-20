import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ConversationList from '../../../components/messages/ConversationList';
import '../ResidentLists.css';

const ResidentMessages = () => (
  <MarketplaceLayout showSearch={false}>
    <div className="rr-page">
      <div className="marketplace-container" style={{ maxWidth: '860px' }}>
        <div className="rr-header">
          <h1>Messages</h1>
          <p>Your conversations with providers, one for each booking.</p>
        </div>
        <ConversationList side="resident" bookingPath={(id) => `/resident/bookings/${id}`} />
      </div>
    </div>
  </MarketplaceLayout>
);

export default ResidentMessages;
