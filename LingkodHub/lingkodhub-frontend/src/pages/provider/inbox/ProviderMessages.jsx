import ProviderLayout from '../../../layouts/ProviderLayout';
import ConversationList from '../../../components/messages/ConversationList';
import '../ProviderPages.css';

const ProviderMessages = () => (
  <ProviderLayout>
    <div className="page-header">
      <div>
        <div className="breadcrumb-nav">
          <i className="bi bi-house-door"></i>
          <span>Operations</span>
          <i className="bi bi-chevron-right"></i>
          <span>Messages</span>
        </div>
        <h1 className="page-title">Messages</h1>
        <p className="page-subtitle">Conversations with residents, one for each booking</p>
      </div>
    </div>
    <ConversationList side="provider" bookingPath={(id) => `/provider/booking/${id}`} />
  </ProviderLayout>
);

export default ProviderMessages;
