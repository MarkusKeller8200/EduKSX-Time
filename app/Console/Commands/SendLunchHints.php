<?php

namespace App\Console\Commands;

use App\Models\PushSubscription;
use App\Push\LunchHint;
use App\Push\PushResult;
use App\Push\PushSender;
use App\Time\BookingService;
use App\Time\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Fällige Mittagshinweise an verbundene Geräte senden (TIM-F-18); läuft jede Minute, je Hinweis und Gerät einmal. */
class SendLunchHints extends Command
{
    protected $signature = 'time:mittagshinweise';

    protected $description = 'Fällige Mittagshinweise als Push senden';

    public function handle(BookingService $bookings, PushSender $sender): int
    {
        if (! config('time.push.enabled')) {
            PushSubscription::query()->withoutGlobalScope('organization')->delete();   // ausgeschaltet: keine Adresse aufbewahren
            $this->components->info('Hinweise sind ausgeschaltet.');

            return self::SUCCESS;
        }
        $now = CarbonImmutable::now();
        $today = LocalTime::today();
        $sent = 0;
        foreach (PushSubscription::query()->with(['user', 'deviceSession'])->get() as $subscription) {
            $device = $subscription->deviceSession;
            if ($device->revoked_at !== null || $device->expires_at <= $now || ! $subscription->user->isActive()) {
                $subscription->delete();

                continue;
            }
            $day = $bookings->dayBookings($subscription->user, $today);
            $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', sprintf('%s %02d:%02d', $today, intdiv($subscription->lunch_minute, 60), $subscription->lunch_minute % 60), LocalTime::zone())->utc();
            $hint = LunchHint::due($day, $start, $subscription->lunch_length_minutes, $now);
            if ($hint === null) {
                continue;
            }
            $last = $day[count($day) - 1];
            $mark = $hint === LunchHint::Start ? ['start_sent_on' => $today] : ['end_sent_booking_id' => $last->id];
            if ($hint === LunchHint::Start ? $subscription->start_sent_on === $today : $subscription->end_sent_booking_id === $last->id) {
                continue;
            }
            $result = $sender->send($subscription, $hint);
            if ($result === PushResult::Gone) {
                $subscription->delete();
            } elseif ($result === PushResult::Sent) {
                $subscription->forceFill($mark)->saveQuietly();
                $sent++;
            }
        }
        $this->components->info("{$sent} Hinweise gesendet.");

        return self::SUCCESS;
    }
}
