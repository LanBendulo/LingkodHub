import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ConversationList from '../../../components/messages/ConversationList';
import '../ResidentLists.css';

const ResidentMessages = () => (
  <MarketplaceLayout>
    <div className="rr-page">
      <div className="marketplace-container">
        <div className="rr-header rx-narrow">
          <h1>Messages</h1>
          <p>Your conversations with providers, one for each booking.</p>
        </div>
        <div className="rx-narrow"><ConversationList side="resident" bookingPath={(id) => `/resident/bookings/${id}`} /></div>
      </div>
    </div>
  </MarketplaceLayout>
);

export default ResidentMessages;
