import { Routes, Route, Navigate, useLocation } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { NotificationsProvider } from './context/NotificationsContext';
import ProtectedRoute from './components/common/ProtectedRoute';

// Public Pages
import LandingPage from './pages/public/LandingPage';
import LoginPage from './pages/public/LoginPage';
import RegisterResident from './pages/public/RegisterResident';
import RegisterProvider from './pages/public/RegisterProvider';
import ForgotPassword from './pages/public/ForgotPassword';
import ResetPassword from './pages/public/ResetPassword';
import VerifyEmail from './pages/public/VerifyEmail';

// Resident Pages
import ResidentHome from './pages/resident/ResidentHome';
import FindServices from './pages/resident/providers/FindServices';
import ProviderProfile from './pages/resident/providers/ProviderProfile';
import BookService from './pages/resident/bookings/BookService';
import MyBookings from './pages/resident/bookings/MyBookings';
import BookingDetails from './pages/resident/bookings/BookingDetails';
import ResidentReviews from './pages/resident/account/ResidentReviews';
import ResidentNotifications from './pages/resident/inbox/ResidentNotifications';
import ResidentMessages from './pages/resident/inbox/ResidentMessages';
import ResidentProfile from './pages/resident/account/ResidentProfile';
import BecomeProvider from './pages/resident/account/BecomeProvider';

// Provider Pages
import ProviderDashboard from './pages/provider/ProviderDashboard';
import BookingRequests from './pages/provider/jobs/BookingRequests';
import JobDetails from './pages/provider/jobs/JobDetails';
import TodaysSchedule from './pages/provider/jobs/TodaysSchedule';
import ServiceInProgress from './pages/provider/jobs/ServiceInProgress';
import WorkingHours from './pages/provider/business/WorkingHours';
import ServicesManagement from './pages/provider/business/ServicesManagement';
import ProviderNotifications from './pages/provider/inbox/ProviderNotifications';
import ProviderMessages from './pages/provider/inbox/ProviderMessages';
import AddResidentSide from './pages/provider/account/AddResidentSide';
import ProviderReviews from './pages/provider/insights/ProviderReviews';
import ProviderAnalytics from './pages/provider/insights/ProviderAnalytics';
import BusinessProfile from './pages/provider/business/BusinessProfile';
import ProviderEarnings from './pages/provider/insights/ProviderEarnings';

// Admin Pages
import AdminDashboard from './pages/admin/AdminDashboard';
import DemandAnalytics from './pages/admin/analytics/DemandAnalytics';
import UserManagement from './pages/admin/operations/UserManagement';
import ProviderManagement from './pages/admin/operations/ProviderManagement';
import BookingMonitoring from './pages/admin/operations/BookingMonitoring';
import Reports from './pages/admin/analytics/Reports';
import ReportPrint from './pages/admin/analytics/ReportPrint';
import AdminNotifications from './pages/admin/system/AdminNotifications';
import Settings from './pages/admin/system/Settings';
import AdminPayments from './pages/admin/operations/AdminPayments';
import AdminDisputes from './pages/admin/operations/AdminDisputes';
import AdminRequests from './pages/admin/operations/AdminRequests';
import PaymentReceipt from './pages/common/PaymentReceipt';

function App() {
  const location = useLocation();
  return (
    <AuthProvider>
      <NotificationsProvider>
      {/* A search from the portal top bar (CommandPalette) remounts the page so it starts from the new ?q= */}
      <Routes key={location.state?.paletteSearch ?? 'routes'}>
        {/* Public Routes */}
        <Route path="/" element={<LandingPage />} />
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register/resident" element={<RegisterResident />} />
        <Route path="/register/provider" element={<RegisterProvider />} />
        <Route path="/forgot-password" element={<ForgotPassword />} />
        <Route path="/reset-password" element={<ResetPassword />} />
        <Route path="/verify-email" element={<VerifyEmail />} />

        {/* Resident Routes */}
        <Route element={<ProtectedRoute role="resident" />}>
          <Route path="/resident/dashboard" element={<ResidentHome />} />
          <Route path="/resident/find-services" element={<FindServices />} />
          <Route path="/resident/providers" element={<Navigate to="/resident/find-services" replace />} />
          <Route path="/resident/provider/:id" element={<ProviderProfile />} />
          <Route path="/resident/book-service" element={<BookService />} />
          <Route path="/resident/bookings" element={<MyBookings />} />
          <Route path="/resident/bookings/:bookingId" element={<BookingDetails />} />
          <Route path="/resident/bookings/:bookingId/receipt" element={<PaymentReceipt viewer="resident" />} />
          <Route path="/resident/reviews" element={<ResidentReviews />} />
          <Route path="/resident/notifications" element={<ResidentNotifications />} />
          <Route path="/resident/messages" element={<ResidentMessages />} />
          <Route path="/resident/profile" element={<ResidentProfile />} />
          <Route path="/resident/become-provider" element={<BecomeProvider />} />
        </Route>

        {/* Provider Routes */}
        <Route element={<ProtectedRoute role="provider" />}>
          <Route path="/provider/dashboard" element={<ProviderDashboard />} />
          <Route path="/provider/requests" element={<BookingRequests />} />
          <Route path="/provider/booking/:bookingId" element={<JobDetails />} />
          <Route path="/provider/booking/:bookingId/receipt" element={<PaymentReceipt viewer="provider" />} />
          <Route path="/provider/earnings" element={<ProviderEarnings />} />
          <Route path="/provider/todays-schedule" element={<TodaysSchedule />} />
          <Route path="/provider/service-in-progress/:bookingId" element={<ServiceInProgress />} />
          <Route path="/provider/schedule" element={<WorkingHours />} />
          <Route path="/provider/calendar" element={<Navigate to="/provider/schedule" replace />} />
          <Route path="/provider/services" element={<ServicesManagement />} />
          <Route path="/provider/reviews" element={<ProviderReviews />} />
          <Route path="/provider/analytics" element={<ProviderAnalytics />} />
          <Route path="/provider/profile" element={<BusinessProfile />} />
          <Route path="/provider/notifications" element={<ProviderNotifications />} />
          <Route path="/provider/messages" element={<ProviderMessages />} />
          <Route path="/provider/book-services" element={<AddResidentSide />} />
        </Route>

        {/* Admin Routes */}
        <Route element={<ProtectedRoute role="admin" />}>
          <Route path="/admin/dashboard" element={<AdminDashboard />} />
          <Route path="/admin/analytics" element={<DemandAnalytics />} />
          <Route path="/admin/users" element={<UserManagement />} />
          <Route path="/admin/providers" element={<ProviderManagement />} />
          <Route path="/admin/bookings" element={<BookingMonitoring />} />
          <Route path="/admin/payments" element={<AdminPayments />} />
          <Route path="/admin/disputes" element={<AdminDisputes />} />
          <Route path="/admin/requests" element={<AdminRequests />} />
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
