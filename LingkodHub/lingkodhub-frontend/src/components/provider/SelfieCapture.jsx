import { useCallback, useEffect, useRef, useState } from 'react';
import './SelfieCapture.css';

// Same limits as the server (RegisterProviderRequest IMAGE rule).
const MAX_BYTES = 5 * 1024 * 1024;
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const cameraProblem = (err) => {
  switch (err?.name) {
    case 'NotAllowedError':
    case 'SecurityError':
      return 'Camera access was blocked. Allow the camera in your browser\'s address bar and try again, or upload a photo instead.';
    case 'NotFoundError':
    case 'OverconstrainedError':
      return 'No camera was found on this device. Upload a photo instead.';
    case 'NotReadableError':
      return 'The camera is being used by another app. Close that app and try again, or upload a photo instead.';
    default:
      return 'The camera could not be opened. Try again, or upload a photo instead.';
  }
};

const readAsDataUrl = (file) => new Promise((resolve, reject) => {
  const reader = new FileReader();
  reader.onloadend = () => resolve(reader.result);
  reader.onerror = reject;
  reader.readAsDataURL(file);
});

/**
 * Takes a real selfie of the provider holding their ID: with the device camera, or as an uploaded photo.
 * Nothing is checked automatically; the photo goes with the application and an admin compares it with the ID.
 *
 * value: the chosen File (or null); preview: its data URL; onChange(file, preview); error: text to show.
 */
const SelfieCapture = ({ value, preview, onChange, error }) => {
  // idle | starting | live
  const [mode, setMode] = useState('idle');
  const [ready, setReady] = useState(false);
  const [problem, setProblem] = useState('');
  const streamRef = useRef(null);
  const videoRef = useRef(null);
  const requestRef = useRef(0); // ignores a camera that opens after the step was left or cancelled

  const stopCamera = useCallback(() => {
    requestRef.current += 1;
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    setReady(false);
    setMode('idle');
  }, []);

  // Turn the camera off when the provider leaves this step.
  useEffect(() => () => {
    requestRef.current += 1;
    streamRef.current?.getTracks().forEach((track) => track.stop());
  }, []);

  const showStream = (video) => {
    if (!video || !streamRef.current || video.srcObject === streamRef.current) return;
    video.srcObject = streamRef.current;
    video.play().catch(() => {});
  };

  // The video element appears while waiting for permission, before the stream exists.
  const attachVideo = useCallback((node) => {
    videoRef.current = node;
    showStream(node);
  }, []);

  const startCamera = async () => {
    setProblem('');
    if (!navigator.mediaDevices?.getUserMedia) {
      setProblem('This browser cannot open the camera on this page. Upload a photo instead.');
      return;
    }
    const request = ++requestRef.current;
    setMode('starting');
    try {
      const stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } },
        audio: false,
      });
      if (request !== requestRef.current) {
        stream.getTracks().forEach((track) => track.stop());
        return;
      }
      streamRef.current = stream;
      showStream(videoRef.current);
      setMode('live');
    } catch (err) {
      if (request !== requestRef.current) return;
      setMode('idle');
      setProblem(cameraProblem(err));
    }
  };

  const takePhoto = () => {
    const video = videoRef.current;
    if (!video?.videoWidth) return;
    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    // Saved the right way round (the live view is mirrored), so the ID text reads normally.
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    canvas.toBlob(async (blob) => {
      if (!blob) {
        setProblem('The photo could not be saved. Please try again.');
        return;
      }
      const file = new File([blob], 'selfie.jpg', { type: 'image/jpeg' });
      stopCamera();
      onChange(file, await readAsDataUrl(file));
    }, 'image/jpeg', 0.9);
  };

  const uploadPhoto = async (e) => {
    const file = e.target.files?.[0];
    e.target.value = ''; // lets the same file be chosen again
    if (!file) return;
    if (!TYPES.includes(file.type)) {
      setProblem('Please choose a JPG, PNG or WEBP photo.');
      return;
    }
    if (file.size > MAX_BYTES) {
      setProblem('The photo must be smaller than 5 MB.');
      return;
    }
    setProblem('');
    stopCamera();
    onChange(file, await readAsDataUrl(file));
  };

  const uploadButton = (label) => (
    <label className="sc-upload">
      <input type="file" accept={TYPES.join(',')} onChange={uploadPhoto} />
      <i className="bi bi-upload"></i> {label}
    </label>
  );

  const message = problem || error;

  if (value && preview) {
    return (
      <div className="sc">
        <div className="sc-result">
          <img src={preview} alt="Your selfie holding your ID" />
        </div>
        <p className="sc-note">
          <i className="bi bi-check-circle-fill"></i>
          Selfie added. Make sure your face and your ID are both clear; if not, take it again.
        </p>
        <div className="sc-actions">
          <button type="button" className="btn-retake" onClick={() => { onChange(null, null); startCamera(); }}>
            <i className="bi bi-camera"></i> Retake with camera
          </button>
          {uploadButton('Upload a different photo')}
        </div>
      </div>
    );
  }

  return (
    <div className="sc">
      {mode === 'idle' ? (
        <div className="camera-placeholder">
          <i className="bi bi-person-vcard"></i>
          <h4>Take a selfie holding your ID</h4>
          <p>Use the same ID you uploaded in the previous step.</p>
        </div>
      ) : (
        <div className="sc-live">
          <video ref={attachVideo} autoPlay playsInline muted onLoadedMetadata={() => setReady(true)} />
          <div className="sc-guide" aria-hidden="true">
            <span className="sc-guide-face"></span>
            <span className="sc-guide-id">ID</span>
          </div>
          {!ready && (
            <div className="sc-starting">
              <span className="spinner-border spinner-border-sm me-2"></span>
              {mode === 'starting' ? 'Waiting for camera permission...' : 'Starting camera...'}
            </div>
          )}
        </div>
      )}

      <div className="verification-instructions">
        <h5>For a clear photo:</h5>
        <ul>
          <li><i className="bi bi-check-circle"></i> Hold the front of your ID next to your face</li>
          <li><i className="bi bi-check-circle"></i> Your face and the ID photo should both be easy to see</li>
          <li><i className="bi bi-check-circle"></i> Use good lighting and remove sunglasses or masks</li>
        </ul>
      </div>

      <div className="sc-actions">
        {mode === 'live' ? (
          <>
            <button type="button" className="btn-start-verification" onClick={takePhoto} disabled={!ready}>
              <i className="bi bi-camera"></i> Take photo
            </button>
            <button type="button" className="btn-retake" onClick={stopCamera}>Cancel</button>
          </>
        ) : (
          <>
            <button type="button" className="btn-start-verification" onClick={startCamera} disabled={mode === 'starting'}>
              <i className="bi bi-camera-video"></i> Open camera
            </button>
            {uploadButton('Upload a photo instead')}
          </>
        )}
      </div>

      {message && (
        <div className="alert alert-danger mb-0 sc-message" role="alert">
          <i className="bi bi-exclamation-triangle me-2"></i>{message}
        </div>
      )}
    </div>
  );
};

export default SelfieCapture;
