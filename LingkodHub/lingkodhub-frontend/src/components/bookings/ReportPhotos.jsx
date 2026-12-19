import { useEffect, useMemo, useRef } from 'react';
import { MAX_REPORT_PHOTOS, MAX_REPORT_PHOTO_BYTES as MAX_BYTES, REPORT_PHOTO_TYPES as TYPES } from '../../utils/reportPhotos';
import './ReportPhotos.css';

/**
 * Pick up to 5 photos (JPG, PNG or WebP, 5 MB each) with previews and a remove button on each.
 * `files` / `onChange(files)` hold the chosen File objects; `onError(message)` reports a rejected pick.
 */
export const PhotoPicker = ({ id, files, onChange, onError, disabled = false }) => {
  const input = useRef(null);
  const previews = useMemo(() => files.map((file) => URL.createObjectURL(file)), [files]);
  useEffect(() => () => previews.forEach((url) => URL.revokeObjectURL(url)), [previews]);

  const add = (e) => {
    const picked = Array.from(e.target.files ?? []);
    e.target.value = '';
    if (picked.some((file) => !TYPES.includes(file.type))) {
      onError('Photos must be images (JPG, PNG or WebP).');
      return;
    }
    if (picked.some((file) => file.size > MAX_BYTES)) {
      onError('Each photo must be 5 MB or smaller.');
      return;
    }
    if (files.length + picked.length > MAX_REPORT_PHOTOS) {
      onError(`You can add up to ${MAX_REPORT_PHOTOS} photos.`);
      return;
    }
    onError('');
    onChange([...files, ...picked]);
  };

  return (
    <div className="dp-picker">
      {previews.length > 0 && (
        <div className="dp-grid">
          {previews.map((url, index) => (
            <div key={url} className="dp-thumb">
              <img src={url} alt={`Photo ${index + 1} to send`} />
              <button
                type="button"
                className="dp-remove"
                onClick={() => onChange(files.filter((_, i) => i !== index))}
                disabled={disabled}
                aria-label={`Remove photo ${index + 1}`}
              >
                <i className="bi bi-x-lg"></i>
              </button>
            </div>
          ))}
        </div>
      )}
      {files.length < MAX_REPORT_PHOTOS && (
        <>
          <input ref={input} id={id} type="file" accept={TYPES.join(',')} multiple onChange={add} disabled={disabled} className="dp-file" />
          <button type="button" className="dp-add" onClick={() => input.current?.click()} disabled={disabled}>
            <i className="bi bi-camera"></i>
            {files.length ? 'Add more photos' : 'Add photos'}
            <span>{files.length}/{MAX_REPORT_PHOTOS} · JPG, PNG or WebP, up to 5 MB each</span>
          </button>
        </>
      )}
    </div>
  );
};

/** Thumbnails of photos already sent; each opens full size in a new tab. */
export const PhotoStrip = ({ photos, label }) => {
  if (!photos?.length) return null;

  return (
    <div className="dp-grid dp-strip">
      {photos.map((photo, index) => (
        <a key={photo.id} href={photo.url} target="_blank" rel="noreferrer" className="dp-thumb" aria-label={`${label} ${index + 1} (opens full size)`}>
          <img src={photo.url} alt={`${label} ${index + 1}`} />
        </a>
      ))}
    </div>
  );
};
