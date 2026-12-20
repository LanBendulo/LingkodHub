import { formatBookingDate, formatBookingTime, formatDateTime, residentTodo } from '../../../utils/bookings';
import { peso } from '../../../utils/providers';

/**
 * The "what happens next" banner at the top of a resident's booking page.
 * Returns { tone, icon, title, text, action } where tone is one of
 * todo | wait | good | info | warn | closed, and action (optional) is
 * { label, icon, target } (scroll to an element id) or { label, icon, kind } (review, rebook, find).
 */
export const residentNextStep = (booking) => {
  const provider = booking.provider.businessName;
  const start = `${formatBookingDate(booking.date, { weekday: 'long', month: 'long', day: 'numeric' })} at ${formatBookingTime(booking.time)}`;
  const todo = residentTodo(booking);

  if (todo?.key === 'confirm') {
    return {
      tone: 'todo',
      icon: 'bi-clipboard-check',
      title: 'Check the work, then confirm the job',
      text: `${provider} marked the job as done. Confirm it if everything is fine, or report a problem.`
        + (booking.autoConfirmAt ? ` If you do nothing, it is confirmed automatically on ${formatDateTime(booking.autoConfirmAt)}.` : ''),
      action: { label: 'Confirm or report', icon: 'bi-arrow-down', target: 'bd-confirm' },
    };
  }
  if (todo?.key === 'price') {
    return {
      tone: 'todo',
      icon: 'bi-cash-coin',
      title: booking.quote && booking.quote.status !== 'approved' ? `${provider} sent a quote for the repair` : `${provider} asked to change the price`,
      text: 'Accept or decline it. Nothing more is charged unless you accept.',
      action: { label: 'See the price', icon: 'bi-arrow-down', target: 'bd-price' },
    };
  }
  if (todo?.key === 'reschedule') {
    return {
      tone: 'todo',
      icon: 'bi-calendar-event',
      title: `${provider} asked to move this booking`,
      text: 'Accept the new time, or keep the current one.',
      action: { label: 'Answer', icon: 'bi-arrow-down', target: 'bd-reschedule' },
    };
  }
  if (todo?.key === 'pay') {
    const due = booking.payment?.stage === 'awaiting-payment' ? booking.payment.amount : null;
    return {
      tone: 'todo',
      icon: 'bi-wallet2',
      title: 'Send your payment',
      text: `Send ${due ? peso(due) : 'the payment'} by ${booking.payment?.methodLabel ?? 'e-wallet'}, then enter the reference number so LingkodHub can check it.`,
      action: { label: 'Pay now', icon: 'bi-arrow-down', target: 'bd-payment' },
    };
  }

  switch (booking.status) {
    case 'pending':
      return {
        tone: 'wait',
        icon: 'bi-hourglass-split',
        title: `Waiting for ${provider} to accept`,
        text: `You'll get a notification when they answer. If they don't answer before ${start}, the request closes and you can book someone else.`
          + (booking.can?.reschedule ? ' Until then, you can still change the date or time.' : ''),
      };
    case 'confirmed':
    case 'scheduled':
      return {
        tone: 'good',
        icon: 'bi-calendar-check',
        title: `Confirmed for ${start}`,
        text: `${provider} will come to your place in ${booking.barangay}. Use the messages below if anything changes.`,
        action: { label: 'Message', icon: 'bi-chat-dots', target: 'messages' },
      };
    case 'in-progress':
      return {
        tone: 'info',
        icon: 'bi-tools',
        title: `${provider} is working on it`,
        text: 'They mark the job as done when they finish. Then you check the work and confirm it.',
      };
    case 'disputed':
      return {
        tone: 'warn',
        icon: 'bi-flag',
        title: 'You reported a problem',
        text: 'LingkodHub is reviewing it with the provider. You\'ll get a notification when it is resolved.',
        action: { label: 'See the report', icon: 'bi-arrow-down', target: 'bd-confirm' },
      };
    case 'completed':
      return booking.can?.review
        ? {
          tone: 'good',
          icon: 'bi-check-circle',
          title: 'Job completed',
          text: `How did ${provider} do? A short review helps other residents choose.`,
          action: { label: 'Leave a review', icon: 'bi-star', kind: 'review' },
        }
        : {
          tone: 'good',
          icon: 'bi-check-circle',
          title: 'Job completed',
          text: 'Thank you for booking with LingkodHub.',
          action: { label: 'Book again', icon: 'bi-arrow-repeat', kind: 'rebook' },
        };
    default:
      return closedStep(booking, provider);
  }
};

const closedStep = (booking, provider) => {
  const reason = booking.cancelReason ? `“${booking.cancelReason}”` : '';
  const late = booking.cancellation?.late
    ? (booking.cancellation.by === 'resident' ? ' This was recorded as a late cancellation by you.' : ` This was recorded as a late cancellation by the ${booking.cancellation.by}.`)
    : '';
  const by = { resident: 'You cancelled', provider: `${provider} cancelled`, admin: 'LingkodHub cancelled' }[booking.cancellation?.by];

  switch (booking.status) {
    case 'declined':
      return {
        tone: 'closed', icon: 'bi-x-circle', title: `${provider} declined this request`,
        text: [reason, 'You can book another provider.'].filter(Boolean).join(' '),
        action: { label: 'Find another provider', icon: 'bi-search', kind: 'find' },
      };
    case 'expired':
      return {
        tone: 'closed', icon: 'bi-hourglass-bottom', title: 'This request expired',
        text: `${provider} didn't answer before the appointment time, so nothing was booked. You can book another provider.`,
        action: { label: 'Find another provider', icon: 'bi-search', kind: 'find' },
      };
    case 'no-show':
      return {
        tone: 'closed', icon: 'bi-calendar-x', title: 'This booking was closed',
        text: [reason || 'The job was never started.', 'You can book again.'].join(' '),
        action: { label: 'Book again', icon: 'bi-arrow-repeat', kind: 'rebook' },
      };
    default:
      return {
        tone: 'closed', icon: 'bi-x-circle', title: by ? `${by} this booking` : 'This booking was cancelled',
        text: `${reason}${late}`.trim() || 'Nothing more is needed from you.',
        action: { label: 'Book again', icon: 'bi-arrow-repeat', kind: 'rebook' },
      };
  }
};
