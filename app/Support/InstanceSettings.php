<?php

namespace App\Support;

use EduKSX\Core\Settings\Settings;

/** Angaben der Betreiberin für das Impressum (KONZEPT-MODULVORLAGE W8), gepflegt unter Administration › System. */
final class InstanceSettings
{
    public const FIELDS = ['imprint.operator' => 'Betreiberin', 'imprint.address' => 'Anschrift', 'imprint.contact' => 'Kontakt', 'imprint.privacy_contact' => 'Kontakt für den Datenschutz'];

    public static function define(Settings $settings): void
    {
        foreach (self::FIELDS as $key => $label) {
            $settings->define($key, ['type' => 'text', 'label' => $label, 'default' => '', 'group' => 'Impressum', 'max' => 300]);
        }
    }

    /** @return array{operator: string, address: string, contact: string, privacy_contact: string} */
    public static function imprint(): array
    {
        $settings = app(Settings::class);

        return [
            'operator' => $settings->string('imprint.operator'),
            'address' => $settings->string('imprint.address'),
            'contact' => $settings->string('imprint.contact'),
            'privacy_contact' => $settings->string('imprint.privacy_contact'),
        ];
    }

    /** @return list<array{key: string, label: string, value: string}> */
    public static function forForm(): array
    {
        $settings = app(Settings::class);

        return array_map(fn (string $key): array => ['key' => $key, 'label' => self::FIELDS[$key], 'value' => $settings->string($key)], array_keys(self::FIELDS));
    }
}
