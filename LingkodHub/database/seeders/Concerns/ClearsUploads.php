<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\Storage;

/**
 * Empties the upload folders, for a database that was just wiped (migrate:fresh): no row points at those files
 * any more, so they would only take space and could hold real people's IDs and photos.
 * Never runs during the tests, which seed an in-memory database while the real files stay on disk.
 */
trait ClearsUploads
{
    /** Folders the app stores uploads in, per disk (local = private files, public = photos shown on pages). */
    private const UPLOAD_FOLDERS = [
        'local' => ['provider-ids', 'provider-selfies', 'booking-images', 'message-images'],
        'public' => ['profile-photos', 'provider-logos'],
    ];

    /** Returns how many files were removed. */
    protected function clearUploads(): int
    {
        if (app()->runningUnitTests()) {
            return 0;
        }

        $removed = 0;
        foreach (self::UPLOAD_FOLDERS as $disk => $folders) {
            foreach ($folders as $folder) {
                $removed += count(Storage::disk($disk)->allFiles($folder));
                Storage::disk($disk)->deleteDirectory($folder);
            }
        }

        return $removed;
    }
}
