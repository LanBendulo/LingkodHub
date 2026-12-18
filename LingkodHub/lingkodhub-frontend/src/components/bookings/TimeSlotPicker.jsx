import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatBookingTime, formatMinutes } from '../../utils/bookings';
import './TimeSlotPicker.css';

const REASONS = {
  past: 'Already passed',
  booked: 'The provider has another job around this time',
  'too-long': 'The job would run past the provider\'s working hours',
};

/**
 * The provider's start times on `date` (from their working hours), with past times and times the job
 * doesn't fit greyed out: it would overlap an accepted job (counting travel time) or end after hours.
 * The job's length comes from `serviceId` (the provider's service) and `quantity`, or from `bookingId`,
 * whose own time is also kept free when rescheduling it.
 */
const TimeSlotPicker = ({
  providerId, date, value, onChange, bookingId = null, serviceId = null, quantity = 1, disabled = false, invalid = false,
}) => {
  const key = date ? `${providerId}|${date}|${bookingId ?? ''}|${serviceId ?? ''}|${quantity}` : null;
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    if (!key) return undefined;
    let cancelled = false;
    const params = { date, booking: bookingId ?? undefined, service: serviceId ?? undefined, quantity: serviceId ? quantity : undefined };
    api.get(`/providers/${providerId}/slots`, { params })
      .then(({ data }) => { if (!cancelled) setResult({ key, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key, data: null, error: getErrorMessage(err, 'Could not load the times.') }); });
    return () => { cancelled = true; };
  }, [key, providerId, date, bookingId, serviceId, quantity]);

  if (!date) return <p className="ts-hint">Choose a date first to see the available times.</p>;
  if (result.key !== key) return <p className="ts-hint">Loading times…</p>;
  if (result.error) return <p className="ts-error">{result.error}</p>;

  const { slots, dayOff, closed, minutes, gapMinutes } = result.data;
  if (dayOff || slots.length === 0) {
    return (
      <p className="ts-hint ts-closed">
        <i className="bi bi-calendar-x"></i>{' '}
        {closed === 'day-off' ? 'The provider is taking this day off.' : 'The provider doesn\'t work on this day.'} Please choose another date.
      </p>
    );
  }
  const open = slots.filter((slot) => slot.available).length;
  // Nothing is free and the job's length is part of why: it doesn't fit the provider's free time that day.
  const tooLong = open === 0 && slots.some((slot) => slot.reason === 'too-long');

  return (
    <div>
      <div className={`ts-grid ${invalid ? 'ts-invalid' : ''}`} role="radiogroup" aria-label="Available times">
        {slots.map((slot) => (
          <button
            key={slot.time}
            type="button"
            role="radio"
            aria-checked={value === slot.time}
            className={`ts-slot ${value === slot.time ? 'ts-selected' : ''}`}
            disabled={disabled || !slot.available}
            title={slot.available ? undefined : REASONS[slot.reason]}
            onClick={() => onChange(slot.time)}
          >
            {formatBookingTime(slot.time)}
          </button>
        ))}
      </div>
      {(serviceId || bookingId) && open > 0 && (
        <p className="ts-hint ts-length">
          <i className="bi bi-hourglass-split"></i> This job can take up to {formatMinutes(minutes)}. Greyed-out times would overlap
          another job (counting {gapMinutes} min of travel) or end after the provider&apos;s working hours.
        </p>
      )}
      {tooLong && (
        <p className="ts-hint ts-closed">
          This job can take up to {formatMinutes(minutes)}, which doesn&apos;t fit in the provider&apos;s free time on this day.
          {serviceId && quantity > 1
            ? ' Please choose another date, or book fewer per visit and make another booking for the rest.'
            : ' Please choose another date.'}
        </p>
      )}
      {open === 0 && !tooLong && <p className="ts-hint ts-closed">No times left on this day. Please choose another date.</p>}
    </div>
  );
};

export default TimeSlotPicker;
