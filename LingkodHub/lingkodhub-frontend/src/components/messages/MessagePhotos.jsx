/** A chat message's photos as thumbnails; each opens full size in a new tab. Used in the chat and the admin transcript. */
const MessagePhotos = ({ images }) => (images?.length ? (
  <div className={`bc-photos bc-photos-${Math.min(images.length, 3)}`}>
    {images.map((image, index) => (
      <a key={image.id} href={image.url} target="_blank" rel="noreferrer" className="bc-photo" aria-label={`Open photo ${index + 1}`}>
        <img src={image.url} alt={`Photo ${index + 1}`} loading="lazy" />
      </a>
    ))}
  </div>
) : null);

export default MessagePhotos;
