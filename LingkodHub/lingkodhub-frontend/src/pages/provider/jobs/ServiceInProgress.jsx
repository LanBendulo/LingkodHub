import { Navigate, useParams } from 'react-router-dom';

/**
 * Old address for working on a job. Everything for a job in progress (photos, price changes,
 * marking it done) is on the booking page, so this just sends you there.
 */
const ServiceInProgress = () => {
  const { bookingId } = useParams();

  return <Navigate to={`/provider/booking/${bookingId}`} replace />;
};

export default ServiceInProgress;
