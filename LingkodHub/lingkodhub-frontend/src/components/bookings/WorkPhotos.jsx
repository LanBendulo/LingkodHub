import { useRef, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import './WorkPhotos.css';

const STAGES = [
  { id: 'before', label: 'Problem photos', hint: 'From the resident, when booking' },
  { id: 'during', label: 'During the work', hint: 'From the provider' },
  { id: 'after', label: 'Finished work', hint: 'From the provider' },
];

/**
 * The booking's photos, grouped by stage. While the job is in progress the provider can add
 * "during" and "after" photos (an "after" photo is needed to mark the job done) and remove their own.
 * `onUpdated(booking, message)` gets the refreshed booking after a change.
 */
const WorkPhotos = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  // Photos sent with a problem report or the provider's answer are shown with the report instead.
  const images = (booking.images ?? []).filter((image) => STAGES.some((stage) => stage.id === image.stage));
  const canAdd = viewer === 'provider' && booking.can?.addPhotos;
  // An inspection with no accepted quote ends without a repair: a photo of what was found is enough.
  const inspectionOnly = !!booking.quote?.inspectionOnly;
  const [stage, setStage] = useState(inspectionOnly ? 'during' : 'after');
  const [files, setFiles] = useState([]);
  const [caption, setCaption] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const fileInput = useRef(null);

  if (images.length === 0 && !canAdd) return null;

  const run = async (request) => {
    setSaving(true);
    setError('');
    try {
      const { data } = await request();
      onUpdated(data.data, data.message);
      return true;
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
      return false;
    } finally {
      setSaving(false);
    }
  };

  const upload = async (e) => {
    e.preventDefault();
    if (files.length === 0) {
      setError('Choose at least one photo.');
      return;
    }
    const form = new FormData();
    form.append('stage', stage);
    if (caption.trim()) form.append('caption', caption.trim());
    files.forEach((file) => form.append('images[]', file));
    const ok = await run(() => api.post(`/provider/bookings/${booking.id}/photos`, form));
    if (ok) {
      setFiles([]);
      setCaption('');
      if (fileInput.current) fileInput.current.value = '';
    }
  };

  const remove = (image) => {
    if (!window.confirm('Remove this photo?')) return;
    run(() => api.delete(`/provider/bookings/${booking.id}/photos/${image.id}`));
  };

  const hasAfter = images.some((image) => image.stage === 'after');
  const hasAny = images.some((image) => image.stage === 'during' || image.stage === 'after');

  return (
    <div className={cardClassName}>
      <h3 className={titleClassName}>
        <i className="bi bi-images"></i>
        Photos ({images.length})
      </h3>

      {STAGES.map(({ id, label, hint }) => {
        const group = images.filter((image) => image.stage === id);
        if (group.length === 0) return null;
        return (
          <div key={id} className="wp-group">
            <div className="wp-group-title">{label} <span>· {hint}</span></div>
            <div className="wp-grid">
              {group.map((image, index) => (
                <figure key={image.id} className="wp-item">
                  <a href={image.url} target="_blank" rel="noreferrer">
                    <img src={image.url} alt={image.caption || `${label} ${index + 1}`} />
                  </a>
                  {image.caption && <figcaption>{image.caption}</figcaption>}
                  {image.canDelete && (
                    <button type="button" className="wp-remove" onClick={() => remove(image)} disabled={saving} aria-label="Remove photo">
                      <i className="bi bi-trash"></i>
                    </button>
                  )}
                </figure>
              ))}
            </div>
          </div>
        );
      })}

      {canAdd && (
        <form className="wp-upload" onSubmit={upload}>
          <div className="wp-upload-title">Add proof of work</div>
          {inspectionOnly && !hasAny && (
            <p className="wp-note">
              <i className="bi bi-info-circle"></i> Add a photo of what you found. It backs up your quote, and is needed to
              finish the visit as inspection only.
            </p>
          )}
          {!inspectionOnly && !hasAfter && (
            <p className="wp-note">
              <i className="bi bi-info-circle"></i> Add at least one photo of the finished work before marking the job as done.
            </p>
          )}
          <div className="wp-row">
            <label htmlFor="wp-stage">Stage</label>
            <select id="wp-stage" value={stage} onChange={(e) => setStage(e.target.value)} disabled={saving}>
              <option value="during">During the work</option>
              <option value="after">Finished work</option>
            </select>
          </div>
          <div className="wp-row">
            <label htmlFor="wp-files">Photos (up to 5, JPG/PNG/WebP, 5 MB each)</label>
            <input
              id="wp-files"
              ref={fileInput}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              multiple
              onChange={(e) => { setFiles(Array.from(e.target.files ?? []).slice(0, 5)); setError(''); }}
              disabled={saving}
            />
          </div>
          <div className="wp-row">
            <label htmlFor="wp-caption">Caption (optional)</label>
            <input id="wp-caption" type="text" maxLength={200} value={caption} onChange={(e) => setCaption(e.target.value)}
              placeholder="e.g. Replaced the cracked pipe" disabled={saving} />
          </div>
          {error && <p className="wp-error">{error}</p>}
          <button type="submit" className="wp-button" disabled={saving}>
            <i className="bi bi-cloud-arrow-up"></i>
            {saving ? 'Uploading…' : files.length > 1 ? `Upload ${files.length} photos` : 'Upload photo'}
          </button>
        </form>
      )}
      {!canAdd && error && <p className="wp-error">{error}</p>}
    </div>
  );
};

export default WorkPhotos;
