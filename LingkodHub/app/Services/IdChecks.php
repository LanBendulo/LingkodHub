<?php

namespace App\Services;

use App\Models\GovernmentId;
use Illuminate\Support\Facades\Storage;

/**
 * Automatic check of an uploaded government ID, to help the admin who reviews the application. It never approves or
 * rejects anyone: it lists what it found and sums it up as a risk (clear, review or high).
 *
 * Always, on LingkodHub's own server:
 *  - the file's hidden data: photo-editing software that saved it, changes after the photo was taken, the camera
 *  - the same ID picture in another provider's application (exact file, or the same picture resized or re-saved)
 *  - front and back being the same picture, and pictures too small to check
 * Also, when an AI key is set and the applicant agreed: Claude looks at the photos (IdCheckAi).
 *
 * The scheduler runs it on new applications every minute (`ids:check`); admins can run it again from the review window.
 */
class IdChecks
{
    /**
     * Apps that can paste in or rebuild parts of a picture, by the name they write into the file. "Adobe Photoshop" in
     * full: many phone photos carry Adobe's "photoshop" metadata fields without Photoshop ever touching them.
     */
    private const EDITORS = [
        'Adobe Photoshop' => 'Adobe Photoshop', 'GIMP' => 'GIMP', 'Photopea' => 'Photopea', 'Canva' => 'Canva',
        'Affinity Photo' => 'Affinity Photo', 'Pixelmator' => 'Pixelmator', 'Paint.NET' => 'Paint.NET',
    ];

    /** Apps mostly used to crop, brighten or filter a photo (still worth a look). */
    private const ADJUSTERS = [
        'Snapseed' => 'Snapseed', 'Lightroom' => 'Adobe Lightroom', 'PicsArt' => 'PicsArt', 'Fotor' => 'Fotor',
        'Meitu' => 'Meitu', 'Pixlr' => 'Pixlr', 'VSCO' => 'VSCO', 'Remini' => 'Remini',
    ];

    /** Stored as front_sha256 when an older ID's file is missing, so it isn't read again. Never matches anything. */
    private const NO_FILE = '0000000000000000000000000000000000000000000000000000000000000000';

    /** A picture smaller than this (pixels on its short side) is too small to read the details of an ID. */
    private const MIN_SHORT_SIDE = 450;

    /** Pictures whose fingerprints differ in at most this many of 64 bits are treated as the same picture. */
    private const SAME_PICTURE_BITS = 5;

    private const ID_TYPE_LABELS = [
        'national-id' => 'Philippine National ID (PhilSys)', 'drivers-license' => "Philippine driver's license",
        'passport' => 'Philippine passport', 'umid' => 'UMID card', 'prc-id' => 'PRC ID', 'postal-id' => 'Philippine postal ID',
        'voters-id' => "Philippine voter's ID",
    ];

    public function __construct(private IdCheckAi $ai)
    {
    }

    public function aiEnabled(): bool
    {
        return $this->ai->enabled();
    }

    /**
     * Runs the free file checks, and the AI check too when $withAi is true. The AI costs money per check, so it runs
     * only when an admin asks for it, never from the scheduled ids:check.
     */
    public function check(GovernmentId $id, bool $withAi = false): GovernmentId
    {
        $id->loadMissing('provider.user');
        $findings = [];
        $photos = [];

        foreach (['front' => $id->front_image, 'back' => $id->back_image] as $side => $path) {
            if (! $path) {
                continue;
            }
            $bytes = Storage::disk('local')->exists($path) ? Storage::disk('local')->get($path) : null;
            $size = $bytes !== null ? @getimagesizefromstring($bytes) : false;
            if (! $size) {
                $findings[] = $this->finding('file-missing', 'review', 'file', $side, "The {$side} picture is missing or can't be opened.");
                $id->{"{$side}_sha256"} = null;
                $id->{"{$side}_dhash"} = null;

                continue;
            }

            $id->{"{$side}_sha256"} = hash('sha256', $bytes);
            $id->{"{$side}_dhash"} = $this->fingerprint($bytes);
            $photos[$side] = ['bytes' => $bytes, 'mime' => $size['mime']];
            array_push($findings, ...$this->fileFindings($side, $bytes, $size, $path));
        }

        array_push($findings, ...$this->sameFrontAndBack($id), ...$this->usedElsewhere($id));
        $ai = $withAi
            ? $this->askAi($id, $photos)
            : ['result' => ['used' => false, 'skipped' => 'not-requested'], 'findings' => []];
        array_push($findings, ...($ai['findings'] ?? []));

        $risk = $this->risk($findings);
        $id->forceFill([
            'check_risk' => $risk,
            'check_result' => [
                'summary' => $this->summary($risk, $findings),
                'findings' => $findings,
                'ai' => $ai['result'],
            ],
            'checked_at' => now(),
        ])->save();

        return $id;
    }

    // ------------------------------------------------------------ checks on our own server

    private function fileFindings(string $side, string $bytes, array $size, string $path): array
    {
        $findings = [];
        [$width, $height] = $size;
        if (min($width, $height) < self::MIN_SHORT_SIDE) {
            $findings[] = $this->finding('too-small', 'review', 'file', $side,
                "The {$side} picture is small ({$width}×{$height}), so fine details such as edited text are hard to see.");
        }

        // Editing apps leave their name in the file's metadata (EXIF, XMP or a Photoshop block, or a PNG text chunk).
        $metadata = $this->metadata($bytes, $size['mime']);
        foreach ([self::EDITORS, self::ADJUSTERS] as $group => $apps) {
            foreach ($apps as $marker => $name) {
                if (preg_match('/(?<![a-z])'.preg_quote($marker, '/').'(?![a-z])/i', $metadata)) {
                    $findings[] = $group === 0
                        ? $this->finding('editing-software', 'high', 'file', $side,
                            "The {$side} picture was saved by {$name}, an app that can change parts of a picture. Look closely at the photo, name, dates and numbers.")
                        : $this->finding('photo-app', 'review', 'file', $side,
                            "The {$side} picture was saved by {$name}. People use it to crop or brighten photos, but check that nothing else changed.");

                    break 2;
                }
            }
        }

        $exif = $size['mime'] === 'image/jpeg' ? (@exif_read_data(Storage::disk('local')->path($path)) ?: []) : [];
        $taken = $this->exifTime($exif['DateTimeOriginal'] ?? null);
        $changed = $this->exifTime($exif['DateTime'] ?? null);
        if ($taken && $changed && $changed->greaterThan($taken->copy()->addMinutes(2))) {
            $findings[] = $this->finding('changed-after', 'review', 'file', $side, sprintf(
                'The %s picture was taken on %s but saved again on %s, so it may have been changed in between.',
                $side, $taken->format('M j, Y g:i A'), $changed->format('M j, Y g:i A')));
        }
        $camera = trim(($exif['Make'] ?? '').' '.($exif['Model'] ?? ''));
        if ($camera !== '' || $taken) {
            $findings[] = $this->finding('camera', 'info', 'file', $side, trim(sprintf('The %s picture was taken%s%s.', $side,
                $camera !== '' ? ' with a '.mb_substr($camera, 0, 60) : '', $taken ? ' on '.$taken->format('M j, Y') : '')));
        } else {
            $findings[] = $this->finding('no-camera-data', 'info', 'file', $side,
                "The {$side} picture has no camera details. That is normal for screenshots and photos sent through chat apps.");
        }

        return $findings;
    }

    private function sameFrontAndBack(GovernmentId $id): array
    {
        if (! $id->front_dhash || ! $id->back_dhash) {
            return [];
        }
        $same = $id->front_sha256 === $id->back_sha256 || $this->distance($id->front_dhash, $id->back_dhash) <= self::SAME_PICTURE_BITS;

        return $same ? [$this->finding('front-is-back', 'review', 'file', null, 'The front and back pictures are the same picture.')] : [];
    }

    /** The same ID picture in another provider's application: a strong sign of a borrowed or stolen ID. */
    private function usedElsewhere(GovernmentId $id): array
    {
        $mine = array_filter(['front' => $id->front_dhash, 'back' => $id->back_dhash]);
        if (! $mine) {
            return [];
        }
        $hashes = array_filter([$id->front_sha256, $id->back_sha256]);
        $this->fingerprintOlderIds($id);

        $others = GovernmentId::query()
            ->with('provider:id,business_name')
            ->where('provider_id', '!=', $id->provider_id)
            ->where(fn ($q) => $q->whereNotNull('front_dhash')->orWhereNotNull('back_dhash'))
            ->get(['id', 'provider_id', 'front_sha256', 'back_sha256', 'front_dhash', 'back_dhash']);

        $matches = $others->filter(function (GovernmentId $other) use ($mine, $hashes) {
            foreach (array_filter([$other->front_sha256, $other->back_sha256], fn ($h) => $h && $h !== self::NO_FILE) as $hash) {
                if (in_array($hash, $hashes, true)) {
                    return true;
                }
            }
            foreach (array_filter([$other->front_dhash, $other->back_dhash]) as $theirs) {
                foreach ($mine as $ours) {
                    if ($this->distance($ours, $theirs) <= self::SAME_PICTURE_BITS) {
                        return true;
                    }
                }
            }

            return false;
        });

        $matches = $matches->unique('provider_id')->values();
        $findings = $matches->take(5)->map(fn (GovernmentId $other) => $this->finding('used-elsewhere', 'high', 'file', null,
            sprintf('The same ID picture is in the application of %s (provider #%d).', $other->provider?->business_name ?? 'another provider', $other->provider_id),
            ['providerId' => $other->provider_id],
        ))->all();
        if ($matches->count() > 5) {
            $more = $matches->count() - 5;
            $findings[] = $this->finding('used-elsewhere-more', 'high', 'file', null,
                sprintf('It is also in %d more %s.', $more, $more === 1 ? 'application' : 'applications'));
        }

        return $findings;
    }

    /**
     * IDs uploaded before these checks existed (or never checked) have no fingerprints yet: work them out once, so a
     * new application can be compared with every ID on file. Their check results are left alone.
     */
    private function fingerprintOlderIds(GovernmentId $current): void
    {
        GovernmentId::query()->whereKeyNot($current->id)->whereNull('front_sha256')
            ->each(function (GovernmentId $old) {
                $values = [];
                foreach (['front' => $old->front_image, 'back' => $old->back_image] as $side => $path) {
                    $bytes = $path && Storage::disk('local')->exists($path) ? Storage::disk('local')->get($path) : null;
                    $values["{$side}_sha256"] = $bytes !== null ? hash('sha256', $bytes) : null;
                    $values["{$side}_dhash"] = $bytes !== null ? $this->fingerprint($bytes) : null;
                }
                // An empty mark for a missing file, so it isn't read again every time.
                $values['front_sha256'] ??= self::NO_FILE;
                $old->forceFill($values)->saveQuietly();
            });
    }

    // ------------------------------------------------------------ AI

    /** @return array{result: array, findings: list<array>} */
    private function askAi(GovernmentId $id, array $photos): array
    {
        $model = $this->ai->model();
        if (! $this->ai->enabled()) {
            return ['result' => ['used' => false, 'skipped' => 'off'], 'findings' => []];
        }
        if (! $id->provider?->id_check_consent_at) {
            return ['result' => ['used' => false, 'skipped' => 'no-consent'], 'findings' => []];
        }
        if (! $photos) {
            return ['result' => ['used' => false, 'skipped' => 'no-photos'], 'findings' => []];
        }

        $owner = $id->provider->user;
        $answer = $this->ai->analyse($photos, self::ID_TYPE_LABELS[$id->id_type] ?? $id->id_type, trim("{$owner?->first_name} {$owner?->last_name}"));
        if (isset($answer['error'])) {
            return ['result' => ['used' => false, 'error' => $answer['error'], 'model' => $answer['model'] ?? $model], 'findings' => []];
        }

        $findings = [];
        foreach ($answer['findings'] as $f) {
            $findings[] = $this->finding('ai', ['high' => 'high', 'medium' => 'review', 'low' => 'info'][$f['severity']], 'ai',
                $f['side'] === 'both' ? null : $f['side'], $f['issue']);
        }
        $extra = [
            ['verdict', 'likely_edited_or_fake', 'high', 'The AI thinks this ID was likely edited or is not a real card.'],
            ['verdict', 'needs_attention', 'review', 'The AI found something on this ID worth a close look.'],
            ['verdict', 'unreadable', 'review', 'The AI could not judge the ID: the photos are too blurry, dark or cropped.'],
            ['matchesSelectedType', 'no', 'review', 'The AI thinks this is not the type of ID the applicant chose ('.($answer['idTypeSeen'] ?: 'another ID').').'],
            ['nameMatches', 'no', 'high', "The name on the ID doesn't seem to match the applicant's name."],
            ['expired', 'yes', 'review', 'The ID seems to have expired.'],
            ['capture', 'photo_of_screen', 'review', 'This looks like a photo of a screen, not of the card itself.'],
            ['capture', 'photocopy_or_printout', 'review', 'This looks like a photocopy or printout, not the card itself.'],
            ['capture', 'digital_image', 'review', 'This looks like a digital image of an ID, not a photo of a real card.'],
        ];
        foreach ($extra as [$field, $value, $risk, $message]) {
            if (($answer[$field] ?? null) === $value) {
                $findings[] = $this->finding("ai-{$field}", $risk, 'ai', null, $message);
            }
        }

        return ['result' => ['used' => true, ...$answer], 'findings' => $findings];
    }

    // ------------------------------------------------------------ helpers

    /**
     * The metadata parts of an image file, joined: JPEG APP and comment segments, PNG text and EXIF chunks, WebP EXIF
     * and XMP chunks. Only these are searched for app names: the picture data itself is random-looking bytes that
     * would match short names by chance.
     */
    private function metadata(string $bytes, string $mime): string
    {
        $parts = [];
        $length = strlen($bytes);
        if ($mime === 'image/jpeg') {
            $i = 2;
            while ($i + 4 <= $length && $bytes[$i] === "\xFF") {
                $marker = ord($bytes[$i + 1]);
                if ($marker === 0xDA || $marker === 0xD9) { // start of the picture data, or end of file
                    break;
                }
                $size = unpack('n', substr($bytes, $i + 2, 2))[1];
                if (($marker >= 0xE0 && $marker <= 0xEF) || $marker === 0xFE) {
                    $parts[] = substr($bytes, $i + 4, $size - 2);
                }
                $i += 2 + $size;
            }
        } elseif ($mime === 'image/png') {
            $i = 8;
            while ($i + 8 <= $length) {
                $size = unpack('N', substr($bytes, $i, 4))[1];
                $type = substr($bytes, $i + 4, 4);
                $data = substr($bytes, $i + 8, $size);
                if (in_array($type, ['tEXt', 'iTXt', 'eXIf'], true)) {
                    $parts[] = $data;
                } elseif ($type === 'zTXt' && ($zero = strpos($data, "\0")) !== false) {
                    $parts[] = substr($data, 0, $zero).' '.(@gzuncompress(substr($data, $zero + 2)) ?: '');
                } elseif ($type === 'IEND') {
                    break;
                }
                $i += 12 + $size;
            }
        } elseif ($mime === 'image/webp') {
            $i = 12;
            while ($i + 8 <= $length) {
                $type = substr($bytes, $i, 4);
                $size = unpack('V', substr($bytes, $i + 4, 4))[1];
                if (in_array($type, ['EXIF', 'XMP '], true)) {
                    $parts[] = substr($bytes, $i + 8, $size);
                }
                $i += 8 + $size + ($size % 2);
            }
        }

        return implode("\n", $parts);
    }

    private function finding(string $code, string $risk, string $source, ?string $side, string $message, array $extra = []): array
    {
        return ['code' => $code, 'risk' => $risk, 'source' => $source, 'side' => $side, 'message' => $message, ...$extra];
    }

    private function risk(array $findings): string
    {
        $risks = array_column($findings, 'risk');

        return match (true) {
            in_array('high', $risks, true) => GovernmentId::RISK_HIGH,
            in_array('review', $risks, true) => GovernmentId::RISK_REVIEW,
            default => GovernmentId::RISK_CLEAR,
        };
    }

    private function summary(string $risk, array $findings): string
    {
        $count = count(array_filter($findings, fn ($f) => $f['risk'] !== 'info'));

        return match ($risk) {
            GovernmentId::RISK_HIGH => 'Strong signs of a reused, edited or fake ID. Compare carefully before approving.',
            GovernmentId::RISK_REVIEW => $count === 1 ? 'One thing to look at closely.' : "{$count} things to look at closely.",
            default => 'No signs of editing found. Still compare the ID with the selfie yourself.',
        };
    }

    /**
     * A 64-bit "difference hash" of the picture: shrink it to 9×8 grey pixels and note, for each pixel, whether it is
     * brighter than the one to its right. A resized or re-saved copy of the same picture gives (almost) the same bits.
     */
    private function fingerprint(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return null;
        }
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            $row = [];
            for ($x = 0; $x < 9; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $row[] = 0.299 * (($rgb >> 16) & 255) + 0.587 * (($rgb >> 8) & 255) + 0.114 * ($rgb & 255);
            }
            for ($x = 0; $x < 8; $x++) {
                $bits .= $row[$x] > $row[$x + 1] ? '1' : '0';
            }
        }

        return implode('', array_map(fn ($nibble) => dechex(bindec($nibble)), str_split($bits, 4)));
    }

    private function distance(string $a, string $b): int
    {
        $bits = 0;
        for ($i = 0; $i < 16; $i++) {
            $bits += substr_count(decbin(hexdec($a[$i]) ^ hexdec($b[$i])), '1');
        }

        return $bits;
    }

    private function exifTime(?string $value): ?\Illuminate\Support\Carbon
    {
        if (! $value || ! preg_match('/^\d{4}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return null;
        }

        return \Illuminate\Support\Carbon::createFromFormat('Y:m:d H:i:s', $value);
    }
}
