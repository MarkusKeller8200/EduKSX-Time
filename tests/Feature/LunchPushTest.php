<?php

namespace Tests\Feature;

use App\Auth\DeviceSessions;
use App\Models\Booking;
use App\Models\DeviceSession;
use App\Models\PushSubscription;
use App\Models\User;
use App\Push\LunchHint;
use App\Push\PushResult;
use App\Push\PushSender;
use App\Push\VapidKeys;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LunchPushTest extends TimeTestCase
{
    /** @var list<array{string, LunchHint}> */
    private array $sent = [];

    private PushResult $result = PushResult::Sent;

    private function fakeSender(): void
    {
        $this->app->instance(PushSender::class, new class(function (PushSubscription $subscription, LunchHint $hint): PushResult {
            $this->sent[] = [$subscription->endpoint, $hint];

            return $this->result;
        }) extends PushSender
        {

            public function __construct(private readonly \Closure $callback) {}

            public function send(PushSubscription $subscription, LunchHint $hint): PushResult
            {
                return ($this->callback)($subscription, $hint);
            }
        });
    }

    /** @return array<string, mixed> */
    private function input(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): array
    {
        return ['endpoint' => $endpoint, 'public_key' => str_repeat('A', 87), 'auth_token' => str_repeat('B', 22), 'lunch_at' => '12:00', 'lunch_minutes' => 45, 'has_sound' => true];
    }

    private function connected(): User
    {
        $user = $this->person();
        $token = Str::random(64);
        DeviceSession::query()->create(['user_id' => $user->id, 'installation_id' => (string) Str::uuid7(), 'label' => 'Handy', 'token_hash' => hash('sha256', $token), 'last_used_on' => '2027-01-12', 'expires_at' => now()->addDays(90)]);
        $this->withCredentials()->withUnencryptedCookie('eduksx_time_device', $token);

        return $user;
    }

    public function test_gemeinsame_beispiele(): void
    {
        $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse("2027-01-12 {$time}", 'Europe/Zurich')->utc();
        foreach (json_decode((string) file_get_contents(base_path('tests/fixtures/lunch-hints.json')), true)['cases'] as $case) {
            $bookings = array_map(fn (array $entry): Booking => new Booking(['booking_kind' => $entry[0], 'booked_at' => $at($entry[1])]), $case['bookings']);
            $this->assertSame($case['expected'], LunchHint::due($bookings, $at($case['lunch_at']), $case['minutes'], $at($case['now']))?->value, $case['name']);
        }
    }

    public function test_hinweise_kommen_je_einmal(): void
    {
        $this->fakeSender();
        $this->connected();
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $this->getJson('/api/v1/me/push-subscription')->assertOk()->assertJsonPath('is_active', true)->assertJsonPath('public_key', VapidKeys::read()['publicKey'] ?? '');
        $this->stamp('clock_in', '2027-01-12 07:30')->assertCreated();
        foreach (['11:59', '12:00', '12:01'] as $time) {
            $this->at("2027-01-12 {$time}");
            $this->artisan('time:mittagshinweise')->assertSuccessful();
        }
        $this->assertSame([['https://fcm.googleapis.com/fcm/send/abc', LunchHint::Start]], $this->sent);
        $this->stamp('break_start', '2027-01-12 12:05')->assertCreated();
        foreach (['12:49', '12:50', '12:51'] as $time) {
            $this->at("2027-01-12 {$time}");
            $this->artisan('time:mittagshinweise')->assertSuccessful();
        }
        $this->assertSame(LunchHint::End, $this->sent[1][1]);
        $this->assertCount(2, $this->sent);
    }

    public function test_nur_mit_verbundenem_geraet(): void
    {
        $this->signIn($this->person());
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertConflict()->assertJsonPath('code', 'device_required');
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_ausgeschaltet_nimmt_und_behaelt_keine_adresse(): void
    {
        $this->connected();
        $this->getJson('/api/v1/me/status')->assertJsonPath('is_push_available', true);
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        config(['time.push.enabled' => false]);
        $this->getJson('/api/v1/me/status')->assertJsonPath('is_push_available', false);
        $this->getJson('/api/v1/me/push-subscription')->assertOk()->assertJsonPath('public_key', null);
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertConflict()->assertJsonPath('code', 'push_disabled');
        $this->artisan('time:mittagshinweise')->assertSuccessful();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_nur_zugelassene_push_dienste(): void
    {
        $this->connected();
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://push.apple.com.boese.example/x', 'https://boesepush.apple.com/x', 'https://fcm.googleapis.com:8443/x', 'https://a@fcm.googleapis.com/x'] as $endpoint) {
            $this->putJson('/api/v1/me/push-subscription', $this->input($endpoint))->assertUnprocessable();
        }
        foreach (['https://web.push.apple.com/x', 'https://updates.push.services.mozilla.com/wpush/v2/x'] as $endpoint) {
            $this->putJson('/api/v1/me/push-subscription', $this->input($endpoint))->assertNoContent();
        }
        $this->putJson('/api/v1/me/push-subscription', [...$this->input(), 'lunch_at' => '12:35'])->assertUnprocessable();
        $this->putJson('/api/v1/me/push-subscription', [...$this->input(), 'lunch_minutes' => 65])->assertUnprocessable();
    }

    public function test_adresse_liegt_verschluesselt_und_endet_mit_dem_geraet(): void
    {
        $this->fakeSender();
        $user = $this->connected();
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $this->assertStringNotContainsString('googleapis', (string) DB::table('push_subscriptions')->value('endpoint'));
        $this->assertStringNotContainsString('googleapis', (string) json_encode(DB::table('data_changes')->get()));
        $this->signIn($user);
        $this->deleteJson('/api/v1/me/devices/'.DeviceSession::query()->value('id'))->assertNoContent();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_loeschlauf_entfernt_die_adresse_abgelaufener_geraete(): void
    {
        $this->connected();
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertSame(1, PushSubscription::query()->count());
        DeviceSession::query()->update(['expires_at' => now()->subMinute()]);
        $this->artisan('time:loeschfristen', ['--ausfuehren' => true])->assertSuccessful();
        $this->assertSame(0, PushSubscription::query()->count());
        $this->assertSame(1, DeviceSession::query()->count());
    }

    public function test_ausschalten_und_aufgegebene_adresse(): void
    {
        $this->fakeSender();
        $this->connected();
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $this->deleteJson('/api/v1/me/push-subscription')->assertNoContent();
        $this->assertSame(0, PushSubscription::query()->count());
        $this->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $this->stamp('clock_in', '2027-01-12 07:30')->assertCreated();
        $this->result = PushResult::Gone;
        $this->at('2027-01-12 12:00');
        $this->artisan('time:mittagshinweise')->assertSuccessful();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_geteiltes_geraet_gehoert_nur_dem_letzten_konto(): void
    {
        $first = $this->connected();
        $this->actingAs($first)->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $installation = DeviceSession::query()->where('user_id', $first->id)->firstOrFail()->installation_id;

        // gleiche Push-Adresse, aber andere Installation (Speicher des Browsers gelöscht)
        $second = $this->connected();
        $this->actingAs($second)->putJson('/api/v1/me/push-subscription', $this->input())->assertNoContent();
        $this->assertSame([$second->id], PushSubscription::query()->pluck('user_id')->all());

        // gleiche Installation neu verbunden: Die Sitzung der Person davor endet
        DeviceSessions::connect($second, $installation, 'Handy');
        $this->assertFalse(DeviceSession::query()->where('user_id', $first->id)->whereNull('revoked_at')->exists());
    }
}
