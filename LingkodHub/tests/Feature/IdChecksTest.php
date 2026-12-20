<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\GovernmentId;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Services\IdCheckAi;
use App\Services\IdChecks;
use Database\Seeders\DatabaseSeeder;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IdChecksTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{request: \Psr\Http\Message\RequestInterface}> requests sent to the fake AI service */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
    }

    public function test_a_plain_photo_is_clear_and_fingerprinted(): void
    {
        $id = $this->idWith($this->photo(1), $this->photo(2));

        app(IdChecks::class)->check($id);

        $id->refresh();
        $this->assertSame(GovernmentId::RISK_CLEAR, $id->check_risk);
        $this->assertNotNull($id->checked_at);
        $this->assertSame(64, strlen($id->front_sha256));
        $this->assertSame(16, strlen($id->front_dhash));
        $this->assertSame('not-requested', $id->check_result['ai']['skipped']);
        $this->assertContains('no-camera-data', array_column($id->check_result['findings'], 'code'));
    }

    public function test_a_picture_saved_by_photoshop_is_high_risk(): void
    {
        $id = $this->idWith($this->withMetadata($this->photo(1), 'Adobe Photoshop 25.0 (Windows)'), $this->photo(2));

        app(IdChecks::class)->check($id);

        $this->assertSame(GovernmentId::RISK_HIGH, $id->refresh()->check_risk);
        $finding = collect($id->check_result['findings'])->firstWhere('code', 'editing-software');
        $this->assertSame('front', $finding['side']);
        $this->assertStringContainsString('Adobe Photoshop', $finding['message']);
    }

    public function test_a_photo_app_only_needs_a_closer_look(): void
    {
        $id = $this->idWith($this->photo(1), $this->withMetadata($this->photo(2), '<xmp:CreatorTool>Snapseed 2.0</xmp:CreatorTool>'));

        app(IdChecks::class)->check($id);

        $this->assertSame(GovernmentId::RISK_REVIEW, $id->refresh()->check_risk);
        $this->assertSame('back', collect($id->check_result['findings'])->firstWhere('code', 'photo-app')['side']);
    }

    public function test_the_adobe_photoshop_namespace_alone_is_not_flagged(): void
    {
        // Phone photos often carry Adobe's "photoshop" XMP fields without ever being opened in Photoshop.
        $xmp = '<x:xmpmeta xmlns:x="adobe:ns:meta/" x:xmptk="Adobe XMP Core 6.0"><rdf:Description xmlns:photoshop="http://ns.adobe.com/photoshop/1.0/"/></x:xmpmeta>';
        $id = $this->idWith($this->withMetadata($this->photo(1), $xmp), $this->photo(2));

        app(IdChecks::class)->check($id);

        $this->assertSame(GovernmentId::RISK_CLEAR, $id->refresh()->check_risk);
    }

    public function test_the_same_id_picture_in_another_application_is_high_risk(): void
    {
        // An ID already on file, uploaded before these checks existed (no fingerprints yet).
        $santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
        $this->idWith($this->photo(7), $this->photo(8), $santos);

        // Someone else uploads the same picture, scaled down and saved again at another quality.
        $copy = imagescale(imagecreatefromstring($this->photo(7)), 500);
        ob_start();
        imagejpeg($copy, null, 60);
        $second = $this->idWith(ob_get_clean(), $this->photo(9));

        app(IdChecks::class)->check($second);

        $this->assertSame(GovernmentId::RISK_HIGH, $second->refresh()->check_risk);
        $finding = collect($second->check_result['findings'])->firstWhere('code', 'used-elsewhere');
        $this->assertSame($santos->id, $finding['providerId']);
        $this->assertStringContainsString('Santos Home Services', $finding['message']);
    }

    public function test_the_same_front_and_back_and_tiny_pictures_need_a_closer_look(): void
    {
        $same = $this->photo(3);
        $id = $this->idWith($same, $same);
        app(IdChecks::class)->check($id);
        $this->assertContains('front-is-back', array_column($id->refresh()->check_result['findings'], 'code'));
        $this->assertSame(GovernmentId::RISK_REVIEW, $id->check_risk);

        $tiny = $this->idWith($this->photo(4, 300, 200), $this->photo(5));
        app(IdChecks::class)->check($tiny);
        $this->assertContains('too-small', array_column($tiny->refresh()->check_result['findings'], 'code'));
    }

    public function test_the_ai_answer_is_added_when_the_applicant_agreed(): void
    {
        $this->fakeAi([new Response(200, ['Content-Type' => 'application/json'], json_encode($this->aiMessage([
            'verdict' => 'likely_edited_or_fake',
            'summary' => 'The birth date looks pasted in.',
            'id_type_seen' => 'Philippine National ID (PhilSys)',
            'matches_selected_type' => 'yes',
            'name_matches' => 'yes',
            'expired' => 'no',
            'capture' => 'photo_of_card',
            'findings' => [['side' => 'front', 'severity' => 'high', 'issue' => 'The birth date uses a different font.']],
        ])))]);
        $id = $this->idWith($this->photo(1), $this->photo(2), consent: true);

        app(IdChecks::class)->check($id, withAi: true);

        $id->refresh();
        $this->assertSame(GovernmentId::RISK_HIGH, $id->check_risk);
        $this->assertTrue($id->check_result['ai']['used']);
        $this->assertSame('likely_edited_or_fake', $id->check_result['ai']['verdict']);
        $ai = collect($id->check_result['findings'])->where('source', 'ai');
        $this->assertContains('The birth date uses a different font.', $ai->pluck('message'));
        $this->assertContains('ai-verdict', $ai->pluck('code'));

        // The request: Claude Haiku 5.5 (no server-side fallbacks there), both photos, the chosen ID type and name, structured output.
        $this->assertCount(1, $this->sent);
        $request = $this->sent[0]['request'];
        $this->assertStringNotContainsString('server-side-fallback', $request->getHeaderLine('anthropic-beta'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('claude-haiku-5-5', $body['model']);
        $this->assertArrayNotHasKey('fallbacks', $body);
        $this->assertSame(['type' => 'adaptive'], $body['thinking']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $images = collect($body['messages'][0]['content'])->where('type', 'image');
        $this->assertCount(2, $images);
        $this->assertSame('image/jpeg', $images->first()['source']['media_type']);
        $this->assertStringContainsString('Maria Santos', collect($body['messages'][0]['content'])->last()['text']);
    }

    public function test_a_model_with_server_side_fallbacks_asks_for_them(): void
    {
        config(['services.anthropic.id_check_model' => 'claude-opus-5-5']);
        $this->fakeAi([new Response(200, ['Content-Type' => 'application/json'], json_encode($this->aiMessage($this->genuineAnswer())))]);
        $id = $this->idWith($this->photo(1), $this->photo(2), consent: true);

        app(IdChecks::class)->check($id, withAi: true);

        $request = $this->sent[0]['request'];
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertTrue($id->refresh()->check_result['ai']['used']);
    }

    public function test_no_photo_is_sent_without_the_applicants_agreement(): void
    {
        $this->fakeAi([]);
        $id = $this->idWith($this->photo(1), $this->photo(2), consent: false);

        app(IdChecks::class)->check($id, withAi: true);

        $this->assertSame([], $this->sent);
        $this->assertSame('no-consent', $id->refresh()->check_result['ai']['skipped']);
    }

    public function test_a_declined_ai_check_keeps_the_file_checks(): void
    {
        $this->fakeAi([new Response(200, ['Content-Type' => 'application/json'], json_encode([
            ...$this->aiMessage([]), 'content' => [], 'stop_reason' => 'refusal',
        ]))]);
        $id = $this->idWith($this->withMetadata($this->photo(1), 'Adobe Photoshop 25.0'), $this->photo(2), consent: true);

        app(IdChecks::class)->check($id, withAi: true);

        $id->refresh();
        $this->assertSame('declined', $id->check_result['ai']['error']);
        $this->assertFalse($id->check_result['ai']['used']);
        $this->assertSame(GovernmentId::RISK_HIGH, $id->check_risk);
    }

    public function test_the_scheduled_command_checks_new_applications_only_and_never_asks_the_ai(): void
    {
        $this->fakeAi([]); // the AI is set up and the applicant agreed, but each AI check costs money: only an admin starts one
        $new = $this->idWith($this->photo(1), $this->photo(2), consent: true);
        $santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services')->governmentIds()->first();

        $this->artisan('ids:check')->expectsOutputToContain('Checked 1 new ID(s) (file checks only)')->assertSuccessful();

        $this->assertSame([], $this->sent);
        $this->assertSame('not-requested', $new->refresh()->check_result['ai']['skipped']);
        $this->assertNotNull($new->checked_at);
        $this->assertNull($santos->refresh()->checked_at); // approved before checks existed: left for an admin to run
        $this->artisan('ids:check')->expectsOutputToContain('Checked 0 new ID(s)')->assertSuccessful();
    }

    public function test_admins_can_run_the_check_again_and_see_the_result(): void
    {
        $id = $this->idWith($this->withMetadata($this->photo(1), 'Adobe Photoshop 25.0'), $this->photo(2));
        $provider = $id->provider;
        $admin = User::firstWhere('email', 'admin@demo.com');

        $this->actingAs($admin)->getJson("/api/admin/providers/{$provider->id}")
            ->assertOk()->assertJsonPath('data.governmentIds.0.check', null)->assertJsonPath('meta.aiCheckEnabled', false);

        $this->actingAs($admin)->postJson("/api/admin/providers/{$provider->id}/id-check")
            ->assertOk()
            ->assertJsonPath('message', 'ID checked again.')
            ->assertJsonPath('meta.aiCheckEnabled', false)
            ->assertJsonPath('data.governmentIds.0.check.risk', 'high')
            ->assertJsonPath('data.governmentIds.0.check.ai.skipped', 'off')
            ->assertJsonPath('data.idCheck.risk', 'high');

        $this->actingAs($admin)->getJson('/api/admin/providers?status=pending')
            ->assertOk()->assertJsonPath('data.0.idCheck.risk', 'high');

        $this->actingAs(User::firstWhere('email', 'resident@demo.com'))
            ->postJson("/api/admin/providers/{$provider->id}/id-check")->assertForbidden();
    }

    public function test_the_admin_button_asks_the_ai_when_it_is_set_up(): void
    {
        $this->fakeAi([new Response(200, ['Content-Type' => 'application/json'], json_encode($this->aiMessage($this->genuineAnswer())))]);
        $id = $this->idWith($this->photo(1), $this->photo(2), consent: true);
        $this->artisan('ids:check')->assertSuccessful();
        $this->assertSame([], $this->sent);

        $this->actingAs(User::firstWhere('email', 'admin@demo.com'))
            ->postJson("/api/admin/providers/{$id->provider_id}/id-check")
            ->assertOk()
            ->assertJsonPath('meta.aiCheckEnabled', true)
            ->assertJsonPath('data.governmentIds.0.check.ai.used', true)
            ->assertJsonPath('data.governmentIds.0.check.ai.verdict', 'looks_genuine')
            ->assertJsonPath('data.governmentIds.0.check.risk', 'clear');
        $this->assertCount(1, $this->sent);
    }

    // ---------------------------------------------------------------- helpers

    /** A pending application whose ID pictures are $front and $back (Maria Santos's account unless $provider is given). */
    private function idWith(string $front, string $back, ?ProviderProfile $provider = null, bool $consent = false): GovernmentId
    {
        static $n = 0;
        $n++;
        if (! $provider) {
            $owner = User::create(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => "applicant{$n}@example.com",
                'phone' => '09170000000', 'password' => 'secret123', 'role' => 'provider', 'status' => 'active']);
            $provider = $owner->providerProfile()->create([
                'business_name' => "Applicant {$n}", 'business_phone' => '09170000000', 'address' => '1 St', 'postal_code' => '8000',
                'verification_status' => 'pending', 'is_verified' => false, 'id_check_consent_at' => $consent ? now() : null,
            ]);
        }
        Storage::disk('local')->put("provider-ids/test-{$n}-front.jpg", $front);
        Storage::disk('local')->put("provider-ids/test-{$n}-back.jpg", $back);

        return $provider->governmentIds()->create([
            'id_type' => 'national-id', 'front_image' => "provider-ids/test-{$n}-front.jpg",
            'back_image' => "provider-ids/test-{$n}-back.jpg", 'review_status' => 'pending',
        ]);
    }

    /** A JPEG that looks different for every $seed (so their fingerprints differ). */
    private function photo(int $seed, int $width = 800, int $height = 500): string
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        for ($i = 0; $i < 12; $i++) {
            $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), $color);
        }
        ob_start();
        imagejpeg($image, null, 90);

        return ob_get_clean();
    }

    /** The JPEG with a comment segment holding $text, as editing apps write their name into the file. */
    private function withMetadata(string $jpeg, string $text): string
    {
        return substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($text) + 2).$text.substr($jpeg, 2);
    }

    /** @param list<Response> $responses */
    private function fakeAi(array $responses): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);
        $this->app->instance(IdCheckAi::class, new IdCheckAi($client));
    }

    private function genuineAnswer(): array
    {
        return [
            'verdict' => 'looks_genuine', 'summary' => 'Nothing looks edited.', 'id_type_seen' => 'Philippine National ID (PhilSys)',
            'matches_selected_type' => 'yes', 'name_matches' => 'yes', 'expired' => 'no', 'capture' => 'photo_of_card', 'findings' => [],
        ];
    }

    private function aiMessage(array $answer): array
    {
        return [
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($answer)]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 200],
        ];
    }
}
