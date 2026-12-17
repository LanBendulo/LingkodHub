import { stageMeta } from '../../utils/payments';

const PaymentStageBadge = ({ stage }) => {
  const meta = stageMeta(stage);
  return (
    <span className="pc-badge" style={{ color: meta.color, background: meta.bg }}>
      <i className={`bi ${meta.icon}`}></i>
      {meta.label}
    </span>
  );
};

export default PaymentStageBadge;
