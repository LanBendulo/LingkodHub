import { formatReviewDate } from '../../utils/reviews';
import './Reviews.css';

/** "Edited" label for a review or reply; the date is in the tooltip. */
export const EditedTag = ({ at }) => (at
  ? <span className="rv-edited" title={`Edited ${formatReviewDate(at)}`}>Edited</span>
  : null);

/** The provider's public reply under a review (read-only). */
const ReviewReply = ({ reply, businessName }) => {
  if (!reply) return null;

  return (
    <div className="rv-reply">
      <div className="rv-reply-head">
        <i className="bi bi-reply-fill" aria-hidden="true"></i>
        <strong>Reply from {businessName}</strong>
        <span className="rv-muted">· {formatReviewDate(reply.repliedAt)}</span>
        <EditedTag at={reply.editedAt} />
      </div>
      <p className="rv-reply-text">{reply.text}</p>
    </div>
  );
};

export default ReviewReply;
