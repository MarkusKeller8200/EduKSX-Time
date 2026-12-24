/**
 * WCAG 2.1 AA mit axe-core auf den Hauptseiten der laufenden Demo, hell und dunkel, Handy und Bildschirm.
 * Aufruf: node scripts/barrierefreiheit.mjs http://127.0.0.1:8000
 * `playwright` und `@axe-core/playwright` gehören nicht zu den Abhängigkeiten (npm install --no-save, siehe ci.yml).
 */
import { AxeBuilder } from '@axe-core/playwright';
import { chromium } from 'playwright';

const base = process.argv[2] ?? 'http://127.0.0.1:8000';
// Demo-Konten aus app/Demo/DemoData.php; Lea hat keinen zweiten Faktor
const PASSWORD = 'Muster-Stempeluhr-2027';
const PAGES = {
    '': ['/hilfe', '/datenschutz', '/entwickler', '/versionen', '/anmelden'],
    'lea.muster': [
        '/stempeln',
        '/verlauf',
        '/abwesenheiten',
        '/korrekturen',
        '/monat',
        '/jahr',
        '/konto',
    ],
};
let failures = 0;

const browser = await chromium.launch();
for (const colorScheme of ['light', 'dark']) {
    for (const width of [390, 1280]) {
        for (const [who, paths] of Object.entries(PAGES)) {
            const context = await browser.newContext({
                colorScheme,
                viewport: { width, height: 900 },
                locale: 'de-CH',
            });
            const page = await context.newPage();
            if (who) {
                await page.goto(`${base}/anmelden`);
                await page.getByLabel('E-Mail').fill(`${who}@schule.example`);
                await page.getByLabel('Passwort').first().fill(PASSWORD);
                await page.keyboard.press('Enter');
                await page.waitForURL((url) => url.pathname !== '/anmelden');
            }
            for (const path of paths) {
                await page.goto(base + path, { waitUntil: 'networkidle' });
                const { violations } = await new AxeBuilder({ page })
                    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
                    // Wortmarken sind vom Kontrast ausgenommen (WCAG 1.4.3 «Logotypes»)
                    .exclude('[data-tone]')
                    .analyze();
                const overflow = await page.evaluate(
                    () => document.documentElement.scrollWidth > innerWidth,
                );
                for (const { id, nodes } of violations) {
                    failures++;
                    console.log(
                        `✗ ${path} (${colorScheme}, ${width}): ${id} – ${nodes[0].target}`,
                    );
                }
                if (overflow) {
                    failures++;
                    console.log(
                        `✗ ${path} (${width}): breiter als das Fenster`,
                    );
                }
            }
            await context.close();
        }
    }
}
await browser.close();
console.log(failures ? `${failures} Befunde` : '✓ keine Befunde');
process.exitCode = failures ? 1 : 0;
