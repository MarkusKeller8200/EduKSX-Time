import {
    COLOR_SCHEMES,
    COLOR_SCHEME_STORAGE_KEY,
    resolveDark,
} from '@eduksx/ui';
import type { ColorScheme } from '@eduksx/ui';

/**
 * «Wie System» auch auf Seiten ohne Umschalter dem Betriebssystem folgen lassen. Beim Laden setzt das Inline-Skript in
 * partials/app-head.blade.php die Klasse; Seiten mit Umschalter tun dasselbe über `useColorScheme`.
 */
export function followSystemColorScheme(): void {
    window
        .matchMedia('(prefers-color-scheme: dark)')
        .addEventListener('change', () => {
            let scheme: ColorScheme = 'system';
            try {
                const stored = localStorage.getItem(COLOR_SCHEME_STORAGE_KEY);
                if (COLOR_SCHEMES.includes(stored as ColorScheme)) {
                    scheme = stored as ColorScheme;
                }
            } catch {
                // gesperrter Speicher: «Wie System»
            }
            const dark = resolveDark(scheme);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark
                ? 'dark'
                : 'light';
        });
}
