<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Laufende Version nach dem Schema von EduKSX-Core (GITHUB-ABLAUF › «Stufe in der Anwendung anzeigen»): Stufe je
 * Umgebung aus `APP_STUFE`; auf «dev» die künftige Version aus dem Build, sonst die Datei VERSION. Eine Vorabversion
 * läuft nie als «stabil».
 */
final class AppVersion
{
    public const STAGES = ['dev', 'beta', 'rc', 'stabil'];

    /** @return array{version: string, stage: string, build: string|null} */
    public static function current(): array
    {
        $release = self::release();
        $stage = strtolower(trim((string) config('time.version.stage')));
        $stage = in_array($stage, self::STAGES, true) ? $stage : 'dev';
        $version = $release;
        if ($stage === 'dev') {
            $dev = explode('+', trim((string) config('time.version.dev')), 2)[0];
            $version = preg_match('/^\d+\.\d+\.\d+-dev\.\d+$/', $dev) === 1 ? $dev : $release;
        } elseif (str_contains(explode('+', $release, 2)[0], '-')) {
            $stage = preg_match('/-(beta|rc)\b/', $release, $match) === 1 ? $match[1] : 'dev';
        }

        return ['version' => $version, 'stage' => $stage, 'build' => ($build = self::build()) !== null ? substr($build, 0, 7) : null];
    }

    public static function release(): string
    {
        return trim((string) File::get(base_path('VERSION')));
    }

    /** Commit des Images oder null. */
    public static function build(): ?string
    {
        $build = strtolower(trim((string) config('time.footer.build')));

        return preg_match('/^[0-9a-f]{7,40}$/', $build) === 1 ? $build : null;
    }
}
