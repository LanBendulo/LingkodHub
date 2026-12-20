<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\Booking;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

/**
 * Asks Claude to look at the photos of a government ID for signs of editing or of not being a real card.
 * Its answer is advice for the admin; IdChecks decides how much weight it gets and the admin decides the application.
 *
 * On only when ANTHROPIC_API_KEY is set (config services.anthropic). Only the ID photos, the ID type the applicant
 * chose and their name are sent; the model is asked not to copy ID numbers or other details into its answer.
 */
class IdCheckAi
{
    /** Images larger than this (pixels on the long side or bytes) are scaled down before sending. */
    private const MAX_SIDE = 2000;

    private const MAX_BYTES = 3_500_000;

    private const MEDIA_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const VERDICTS = ['looks_genuine', 'needs_attention', 'likely_edited_or_fake', 'unreadable'];

    /**
     * Models whose declined requests the API can retry on another model in the same call (server-side fallbacks).
     * Claude Haiku 5.5 has none, so the request it gets must not ask for them.
     */
    private const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1'];

    private const SYSTEM = <<<'TXT'
You help the admins of LingkodHub, a home-services marketplace in Davao City, Philippines, review the government ID that a service provider uploaded when applying. Look at the photos for signs that the ID was digitally edited or is not a genuine physical card, for example:
- text whose font, size, alignment, spacing or sharpness differs from the rest of the card
- a portrait photo, name, date or number that looks pasted in: hard or blurred edges, different lighting, noise or resolution
- smudged, cloned or painted-over areas, misaligned security patterns, holograms or background designs
- a layout that does not match the real card of that type
- a photo of a screen, a printout or photocopy, or a digital mock-up instead of a photo of a physical card

Rules:
- You advise; a person decides. Say what you can see, and say when you are unsure. Ordinary phone-photo problems (glare, blur, a tilted card, low light) are not signs of editing on their own; mention them as quality problems.
- Do not identify the person and do not copy the ID number, address, birth date or any other personal detail into your answer.
- Compare the name on the ID with the applicant's name only to say whether they match.
- Keep each finding to one short sentence an admin can check by looking at the photo.
TXT;

    private ?Client $client;

    public function __construct(?Client $client = null)
    {
        $key = (string) config('services.anthropic.key');
        $this->client = $client ?? ($key !== '' ? new Client(
            apiKey: $key,
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 60]), 'maxRetries' => 1],
        ) : null);
    }

    public function enabled(): bool
    {
        return $this->client !== null;
    }

    public function model(): string
    {
        return (string) config('services.anthropic.id_check_model', 'claude-haiku-5-5');
    }

    /**
     * @param  array<string, array{bytes: string, mime: string}>  $photos  'front' and/or 'back'
     * @return array{verdict: string, summary: string, idTypeSeen: string, matchesSelectedType: string, nameMatches: string,
     *               expired: string, capture: string, findings: list<array{side: string, severity: string, issue: string}>,
     *               model: string}|array{error: string, model: string}
     */
    public function analyse(array $photos, string $idTypeLabel, string $applicantName): array
    {
        if (! $this->client) {
            return ['error' => 'not-configured', 'model' => $this->model()];
        }

        $content = [];
        foreach ($photos as $side => $photo) {
            $image = $this->prepare($photo['bytes'], $photo['mime']);
            if (! $image) {
                continue;
            }
            $content[] = ['type' => 'text', 'text' => ucfirst($side).' of the ID:'];
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $image['mime'], 'data' => base64_encode($image['bytes'])]];
        }
        if (! $content) {
            return ['error' => 'no-usable-image', 'model' => $this->model()];
        }
        $content[] = ['type' => 'text', 'text' => sprintf(
            "The applicant says this is their %s. The applicant's name is %s. Today is %s.\nCheck the ID and answer in the requested format.",
            $idTypeLabel, $applicantName, now(Booking::TIMEZONE)->format('F j, Y'),
        )];

        $fallbacks = in_array($this->model(), self::FALLBACK_MODELS, true);
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: 16000,
                messages: [['role' => 'user', 'content' => $content]],
                model: $this->model(),
                system: self::SYSTEM,
                thinking: ['type' => 'adaptive'],
                outputConfig: ['effort' => 'high', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
                // On models that have them: if the model declines, the API retries on another model in the same call.
                fallbacks: $fallbacks ? 'default' : null,
                betas: $fallbacks ? ['server-side-fallback-2026-07-01'] : null,
            );
        } catch (AuthenticationException) {
            return ['error' => 'bad-key', 'model' => $this->model()];
        } catch (RateLimitException) {
            return ['error' => 'busy', 'model' => $this->model()];
        } catch (BadRequestException $e) {
            Log::warning('ID check: the AI service rejected the request.', ['message' => $e->getMessage()]);

            return ['error' => 'rejected', 'model' => $this->model()];
        } catch (APIStatusException $e) {
            Log::warning('ID check: the AI service returned an error.', ['status' => $e->getCode(), 'message' => $e->getMessage()]);

            return ['error' => 'service-error', 'model' => $this->model()];
        } catch (APIConnectionException) {
            return ['error' => 'unreachable', 'model' => $this->model()];
        }

        if ($message->stopReason === 'refusal') {
            return ['error' => 'declined', 'model' => $message->model];
        }
        if ($message->stopReason === 'max_tokens') {
            return ['error' => 'incomplete', 'model' => $message->model];
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $answer = json_decode($text, true);

        return $this->valid($answer)
            ? [...$this->camel($answer), 'model' => $message->model]
            : ['error' => 'unreadable-answer', 'model' => $message->model];
    }

    /** What the model must answer with (structured output). */
    private static function schema(): array
    {
        $enum = fn (array $values, string $description) => ['type' => 'string', 'enum' => $values, 'description' => $description];

        return [
            'type' => 'object',
            'properties' => [
                'verdict' => $enum(self::VERDICTS, 'Overall: looks_genuine, needs_attention (something an admin should look at closely), likely_edited_or_fake, or unreadable (too blurry, dark or cropped to judge).'),
                'summary' => ['type' => 'string', 'description' => 'One or two sentences for the admin, without personal details.'],
                'id_type_seen' => ['type' => 'string', 'description' => 'What kind of ID it looks like, e.g. "Philippine driver\'s license".'],
                'matches_selected_type' => $enum(['yes', 'no', 'unsure'], 'Whether it is the type of ID the applicant said it is.'),
                'name_matches' => $enum(['yes', 'no', 'unreadable'], "Whether the name on the ID matches the applicant's name (small differences such as a middle name are fine)."),
                'expired' => $enum(['yes', 'no', 'no_expiry_shown', 'unreadable'], 'Whether the ID has expired as of today.'),
                'capture' => $enum(['photo_of_card', 'photo_of_screen', 'photocopy_or_printout', 'digital_image', 'unsure'], 'How the picture seems to have been made.'),
                'findings' => [
                    'type' => 'array',
                    'description' => 'Each sign of editing or problem seen. Empty when nothing is wrong.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'side' => $enum(['front', 'back', 'both'], 'Which photo it is in.'),
                            'severity' => $enum(['high', 'medium', 'low'], 'high: likely editing or fake; medium: worth a close look; low: photo quality only.'),
                            'issue' => ['type' => 'string', 'description' => 'One short sentence.'],
                        ],
                        'required' => ['side', 'severity', 'issue'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['verdict', 'summary', 'id_type_seen', 'matches_selected_type', 'name_matches', 'expired', 'capture', 'findings'],
            'additionalProperties' => false,
        ];
    }

    private function valid(mixed $answer): bool
    {
        return is_array($answer)
            && in_array($answer['verdict'] ?? null, self::VERDICTS, true)
            && is_string($answer['summary'] ?? null)
            && is_array($answer['findings'] ?? null);
    }

    private function camel(array $answer): array
    {
        return [
            'verdict' => $answer['verdict'],
            'summary' => mb_substr($answer['summary'], 0, 500),
            'idTypeSeen' => mb_substr((string) ($answer['id_type_seen'] ?? ''), 0, 120),
            'matchesSelectedType' => (string) ($answer['matches_selected_type'] ?? 'unsure'),
            'nameMatches' => (string) ($answer['name_matches'] ?? 'unreadable'),
            'expired' => (string) ($answer['expired'] ?? 'unreadable'),
            'capture' => (string) ($answer['capture'] ?? 'unsure'),
            'findings' => collect($answer['findings'])
                ->filter(fn ($f) => is_array($f) && is_string($f['issue'] ?? null))
                ->take(12)
                ->map(fn ($f) => [
                    'side' => in_array($f['side'] ?? null, ['front', 'back', 'both'], true) ? $f['side'] : 'both',
                    'severity' => in_array($f['severity'] ?? null, ['high', 'medium', 'low'], true) ? $f['severity'] : 'medium',
                    'issue' => mb_substr($f['issue'], 0, 300),
                ])->values()->all(),
        ];
    }

    /** A JPEG, PNG or WebP small enough to send; bigger pictures are scaled down. Null when it can't be read. */
    private function prepare(string $bytes, string $mime): ?array
    {
        if (! in_array($mime, self::MEDIA_TYPES, true)) {
            return null;
        }
        $size = @getimagesizefromstring($bytes);
        if (! $size) {
            return null;
        }
        [$width, $height] = $size;
        if (max($width, $height) <= self::MAX_SIDE && strlen($bytes) <= self::MAX_BYTES) {
            return ['bytes' => $bytes, 'mime' => $mime];
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $small = imagescale($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
        ob_start();
        imagejpeg($small, null, 90);

        return ['bytes' => ob_get_clean(), 'mime' => 'image/jpeg'];
    }
}
