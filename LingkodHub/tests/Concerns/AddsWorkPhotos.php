<?php

namespace Tests\Concerns;

use App\Models\BookingImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Providers need an "after" photo before marking a job done. Photos go to the real private disk
 * (fake disks can't make signed links), so the files are removed when the test ends.
 */
trait AddsWorkPhotos
{
    /** @var array<int, string> files written by addAfterPhoto */
    private array $workPhotoPaths = [];

    /** Uploads an "after" photo as the demo provider. */
    protected function addAfterPhoto(int $bookingId, string $provider = 'provider@demo.com'): void
    {
        $this->app['auth']->forgetGuards();
        $token = User::firstWhere('email', $provider)->createToken('t')->plainTextToken;
        $this->withToken($token)->post("/api/provider/bookings/{$bookingId}/photos", [
            'stage' => 'after',
            'images' => [UploadedFile::fake()->image('done.jpg')],
        ], ['Accept' => 'application/json'])->assertOk();

        if ($this->workPhotoPaths === []) {
            // The test database is gone by then, so remember the paths now.
            $this->beforeApplicationDestroyed(fn () => Storage::disk('local')->delete($this->workPhotoPaths));
        }
        $this->workPhotoPaths[] = BookingImage::query()->latest('id')->first()->getRawOriginal('image_path');
    }
}
