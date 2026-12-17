import { Routes, Route, Navigate } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { NotificationsProvider } from './context/NotificationsContext';
import ProtectedRoute from './components/common/ProtectedRoute';

// Public Pages
import LandingPage from './pages/public/LandingPage';
import LoginPage from './pages/public/LoginPage';
import RegisterResident from './pages/public/RegisterResident';
import RegisterProvider from './pages/public/RegisterProvider';
import ForgotPassword from './pages/public/ForgotPassword';

// Resident Pages
import ResidentHome from './pages/resident/ResidentHome';
import FindServices from './pages/resident/FindServices';
import ProviderDirectory from './pages/resident/ProviderDirectory';
import ProviderProfile from './pages/resident/ProviderProfile';
import BookingWizard from './pages/resident/BookingWizard';
import BookService from './pages/resident/BookService';
import MyBookings from './pages/resident/MyBookings';
import BookingDetails from './pages/resident/BookingDetails';
import ResidentReviews from './pages/resident/ResidentReviews';
import ResidentNotifications from './pages/resident/ResidentNotifications';
import ResidentMessages from './pages/resident/ResidentMessages';
import ResidentProfile from './pages/resident/ResidentProfile';

// Provider Pages
import ProviderDashboard from './pages/provider/ProviderDashboard';
import BookingRequests from './pages/provider/BookingRequests';
import BookingDetailsProvider from './pages/provider/BookingDetailsProvider';
import TodaysSchedule from './pages/provider/TodaysSchedule';
import ServiceInProgress from './pages/provider/ServiceInProgress';
import WorkingHours from './pages/provider/WorkingHours';
import ServicesManagement from './pages/provider/ServicesManagement';
import ProviderNotifications from './pages/provider/ProviderNotifications';
import ProviderMessages from './pages/provider/ProviderMessages';
import ProviderReviews from './pages/provider/ProviderReviews';
import ProviderAnalytics from './pages/provider/ProviderAnalytics';
import ProviderProfilePage from './pages/provider/ProviderProfilePage';
import ProviderEarnings from './pages/provider/ProviderEarnings';

// Admin Pages
import AdminDashboard from './pages/admin/AdminDashboard';
import DemandTrendAnalytics from './pages/admin/DemandTrendAnalytics';
import UserManagement from './pages/admin/UserManagement';
import ProviderManagement from './pages/admin/ProviderManagement';
import BookingMonitoring from './pages/admin/BookingMonitoring';
import Reports from './pages/admin/Reports';
import ReportPrint from './pages/admin/ReportPrint';
import AdminNotifications from './pages/admin/AdminNotifications';
import Settings from './pages/admin/Settings';
import AdminPayments from './pages/admin/AdminPayments';
import AdminDisputes from './pages/admin/AdminDisputes';
import PaymentReceipt from './pages/common/PaymentReceipt';

function App() {
  return (
    <AuthProvider>
      <NotificationsProvider>
      <Routes>
        {/* Public Routes */}
        <Route path="/" element={<LandingPage />} />
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register/resident" element={<RegisterResident />} />
        <Route path="/register/provider" element={<RegisterProvider />} />
        <Route path="/forgot-password" element={<ForgotPassword />} />

        {/* Resident Routes */}
        <Route element={<ProtectedRoute role="resident" />}>
          <Route path="/resident/dashboard" element={<ResidentHome />} />
          <Route path="/resident/find-services" element={<FindServices />} />
          <Route path="/resident/providers" element={<ProviderDirectory />} />
          <Route path="/resident/provider/:id" element={<ProviderProfile />} />
          <Route path="/resident/booking/:step?" element={<BookingWizard />} />
          <Route path="/resident/book-service" element={<BookService />} />
          <Route path="/resident/bookings" element={<MyBookings />} />
          <Route path="/resident/bookings/:bookingId" element={<BookingDetails />} />
          <Route path="/resident/bookings/:bookingId/receipt" element={<PaymentReceipt viewer="resident" />} />
          <Route path="/resident/reviews" element={<ResidentReviews />} />
          <Route path="/resident/notifications" element={<ResidentNotifications />} />
          <Route path="/resident/messages" element={<ResidentMessages />} />
          <Route path="/resident/profile" element={<ResidentProfile />} />
        </Route>

        {/* Provider Routes */}
        <Route element={<ProtectedRoute role="provider" />}>
          <Route path="/provider/dashboard" element={<ProviderDashboard />} />
          <Route path="/provider/requests" element={<BookingRequests />} />
          <Route path="/provider/booking/:bookingId" element={<BookingDetailsProvider />} />
          <Route path="/provider/booking/:bookingId/receipt" element={<PaymentReceipt viewer="provider" />} />
          <Route path="/provider/earnings" element={<ProviderEarnings />} />
          <Route path="/provider/todays-schedule" element={<TodaysSchedule />} />
          <Route path="/provider/service-in-progress/:bookingId" element={<ServiceInProgress />} />
          <Route path="/provider/schedule" element={<WorkingHours />} />
          <Route path="/provider/calendar" element={<Navigate to="/provider/schedule" replace />} />
          <Route path="/provider/services" element={<ServicesManagement />} />
          <Route path="/provider/reviews" element={<ProviderReviews />} />
          <Route path="/provider/analytics" element={<ProviderAnalytics />} />
          <Route path="/provider/profile" element={<ProviderProfilePage />} />
          <Route path="/provider/notifications" element={<ProviderNotifications />} />
          <Route path="/provider/messages" element={<ProviderMessages />} />
        </Route>

        {/* Admin Routes */}
        <Route element={<ProtectedRoute role="admin" />}>
          <Route path="/admin/dashboard" element={<AdminDashboard />} />
          <Route path="/admin/analytics" element={<DemandTrendAnalytics />} />
          <Route path="/admin/users" element={<UserManagement />} />
          <Route path="/admin/providers" element={<ProviderManagement />} />
          <Route path="/admin/bookings" element={<BookingMonitoring />} />
          <Route path="/admin/payments" element={<AdminPayments />} />
          <Route path="/admin/disputes" element={<AdminDisputes />} />
          <Route path="/admin/reports" element={<Reports />} />
          <Route path="/admin/reports/print" element={<ReportPrint />} />
          <Route path="/admin/notifications" element={<AdminNotifications />} />
          <Route path="/admin/settings" element={<Settings />} />
        </Route>

        {/* Catch all - redirect to home */}
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
      </NotificationsProvider>
    </AuthProvider>
  );
}

export default App;
