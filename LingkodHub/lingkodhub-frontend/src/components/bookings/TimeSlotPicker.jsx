import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatBookingTime } from '../../utils/bookings';
import './TimeSlotPicker.css';

const REASONS = { past: 'Already passed', booked: 'Already booked' };

/**
 * The provider's start times on `date` (from their working hours), with taken and past
 * times greyed out. `bookingId` keeps that booking's own time free when rescheduling it.
 */
const TimeSlotPicker = ({ providerId, date, value, onChange, bookingId = null, disabled = false, invalid = false }) => {
  const key = date ? `${providerId}|${date}|${bookingId ?? ''}` : null;
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    if (!key) return undefined;
    let cancelled = false;
    api.get(`/providers/${providerId}/slots`, { params: { date, booking: bookingId ?? undefined } })
      .then(({ data }) => { if (!cancelled) setResult({ key, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key, data: null, error: getErrorMessage(err, 'Could not load the times.') }); });
    return () => { cancelled = true; };
  }, [key, providerId, date, bookingId]);

  if (!date) return <p className="ts-hint">Choose a date first to see the available times.</p>;
  if (result.key !== key) return <p className="ts-hint">Loading times…</p>;
  if (result.error) return <p className="ts-error">{result.error}</p>;

  const { slots, dayOff } = result.data;
  if (dayOff || slots.length === 0) {
    return <p className="ts-hint ts-closed"><i className="bi bi-calendar-x"></i> The provider doesn&apos;t work on this day. Please choose another date.</p>;
  }
  const open = slots.filter((slot) => slot.available).length;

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
      {open === 0 && <p className="ts-hint ts-closed">No times left on this day. Please choose another date.</p>}
    </div>
  );
};

export default TimeSlotPicker;
