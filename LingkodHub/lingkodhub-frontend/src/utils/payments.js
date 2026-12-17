// Helpers for showing payments (see app/Models/Payment.php for the stages).

export const PAYMENT_STAGES = {
  'awaiting-payment': { label: 'Not paid yet', color: '#b45309', bg: '#fef3c7', icon: 'bi-hourglass-split' },
  'for-verification': { label: 'Being checked', color: '#1d4ed8', bg: '#dbeafe', icon: 'bi-search' },
  'cash-due': { label: 'Cash on service', color: '#475569', bg: '#f1f5f9', icon: 'bi-cash-coin' },
  paid: { label: 'Paid', color: '#047857', bg: '#d1fae5', icon: 'bi-check-circle-fill' },
  'refund-due': { label: 'Refund due', color: '#b91c1c', bg: '#fee2e2', icon: 'bi-arrow-counterclockwise' },
  refunded: { label: 'Refunded', color: '#6d28d9', bg: '#ede9fe', icon: 'bi-arrow-counterclockwise' },
  failed: { label: 'No payment', color: '#64748b', bg: '#f1f5f9', icon: 'bi-dash-circle' },
};

export const stageMeta = (stage) => PAYMENT_STAGES[stage] ?? PAYMENT_STAGES.failed;

export const SETTLEMENT_METHODS = [
  { id: 'gcash', label: 'GCash' },
  { id: 'maya', label: 'Maya' },
  { id: 'bank', label: 'Bank transfer' },
  { id: 'cash', label: 'Cash' },
];

export const settlementMethodLabel = (id) => SETTLEMENT_METHODS.find((m) => m.id === id)?.label ?? id;
