<?php

namespace App\Push;

use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;

/**
 * Schlüsselpaar dieser Instanz für Web Push. Es entsteht einmal bei der Einrichtung und liegt neben den übrigen
 * Geheimnissen im Volume, nicht in der Datenbank. Geht es verloren, melden sich die Geräte beim nächsten Öffnen neu an.
 */
final class VapidKeys
{
    public static function ensure(): void
    {
        if (self::read() !== null) {
            return;
        }
        $path = self::path();
        File::ensureDirectoryExists(dirname($path));
        $old = umask(0077);
        try {
            File::put($path, json_encode(VAPID::createVapidKeys(), JSON_THROW_ON_ERROR), true);
        } finally {
            umask($old);
        }
    }

    /** @return array{publicKey: string, privateKey: string}|null */
    public static function read(): ?array
    {
        $keys = File::exists(self::path()) ? json_decode(File::get(self::path()), true) : null;

        return is_array($keys) && is_string($keys['publicKey'] ?? null) && is_string($keys['privateKey'] ?? null)
            ? ['publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']] : null;
    }

    private static function path(): string
    {
        return (string) config('time.push.key_file');
    }
}
