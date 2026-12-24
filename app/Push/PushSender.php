<?php

namespace App\Push;

use App\Models\PushSubscription;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Ein Hinweis an ein Gerät. Der Push-Dienst des Browsers (Apple, Google, Mozilla) sieht nur Adresse und Zeitpunkt; der
 * Inhalt ist für das Gerät verschlüsselt und nennt weder Namen noch Zeiten.
 */
class PushSender
{
    /** Danach verwirft der Dienst den Hinweis, z. B. wenn das Gerät aus war */
    private const TTL_SECONDS = 600;

    private const TIMEOUT_SECONDS = 10;

    /** Nur diese Dienste: Die Adresse kommt vom Gerät, der Server ruft darum nie eine beliebige auf. */
    public static function isAllowed(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 443) !== 443) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        foreach ((array) config('time.push.hosts') as $allowed) {
            if ($host === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)))) {
                return true;
            }
        }

        return false;
    }

    public function send(PushSubscription $subscription, LunchHint $hint): PushResult
    {
        $keys = VapidKeys::read();
        if ($keys === null || ! self::isAllowed($subscription->endpoint)) {
            return PushResult::Failed;
        }
        try {
            $push = new WebPush(
                ['VAPID' => ['subject' => $this->subject(), ...$keys]],
                ['TTL' => self::TTL_SECONDS, 'urgency' => 'high'],
                new Client(['timeout' => self::TIMEOUT_SECONDS, 'connect_timeout' => 5, 'allow_redirects' => false]),
            );
            $report = $push->sendOneNotification(
                new Subscription($subscription->endpoint, $subscription->public_key, $subscription->auth_token, ContentEncoding::aes128gcm),
                json_encode(['hint' => $hint->value, 'silent' => ! $subscription->has_sound], JSON_THROW_ON_ERROR),
            );
        } catch (\Throwable $error) {
            // Meldung ohne Text des Fehlers: Er kann die Adresse des Geräts enthalten
            Log::warning('time.push.failed', ['error' => $error::class]);

            return PushResult::Failed;
        }
        if ($report->isSuccess()) {
            return PushResult::Sent;
        }
        if ($report->isSubscriptionExpired()) {
            return PushResult::Gone;
        }
        Log::warning('time.push.failed', ['status' => $report->getResponse()?->getStatusCode()]);

        return PushResult::Failed;
    }

    /** Kontakt für den Push-Dienst: die Adresse der Instanz, ohne Person. */
    private function subject(): string
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') ? $url : (string) config('time.footer.repository');
    }
}
