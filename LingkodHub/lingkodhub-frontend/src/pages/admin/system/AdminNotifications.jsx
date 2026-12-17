import AdminLayout from '../../../layouts/AdminLayout';
import NotificationList from '../../../components/notifications/NotificationList';
import '../../../styles/data-tables.css';

const AdminNotifications = () => (
  <AdminLayout>
    <div className="page-header">
      <div>
        <div className="breadcrumb-nav">
          <i className="bi bi-house-door"></i>
          <span>Dashboard</span>
          <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
          <span>Notifications</span>
        </div>
        <h1 className="page-title">Notifications</h1>
        <p className="page-subtitle">New provider applications waiting for review</p>
      </div>
    </div>
    <NotificationList />
  </AdminLayout>
);

export default AdminNotifications;
