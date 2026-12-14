import { initials } from '../../utils/providers';

/** The provider's logo or photo, or their initials when they have neither. */
const ProviderAvatar = ({ provider, className, style }) =>
  provider.photo ? (
    <img src={provider.photo} alt={provider.businessName} className={className} style={style} />
  ) : (
    <div
      className={className}
      role="img"
      aria-label={provider.businessName}
      style={{
        display: 'flex', alignItems: 'center', justifyContent: 'center',
        background: 'linear-gradient(135deg, #dbeafe 0%, #e0e7ff 100%)',
        color: '#1e40af', fontWeight: 700, fontSize: '1.5rem', ...style,
      }}
    >
      {initials(provider.businessName)}
    </div>
  );

export default ProviderAvatar;
