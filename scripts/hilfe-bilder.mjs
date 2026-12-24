/**
 * Bildschirmfotos für /hilfe neu aufnehmen, nur aus der Demo (TIME_DEMO=true, frische Datenbank, `php artisan time:demo`).
 * Aufruf: TIME_URL=http://localhost:8000 node scripts/hilfe-bilder.mjs
 * Playwright gehört nicht zu den Abhängigkeiten: vorher `npm install --no-save playwright` und
 * `npx playwright install chromium`.
 */
import { createHmac } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const { chromium } = createRequire(import.meta.url)('playwright');
const URL_BASE = process.env.TIME_URL ?? 'http://localhost:8000';
// Demo-Konten aus app/Demo/DemoData.php, öffentlich bekannt
const PASSWORD = 'Muster-Stempeluhr-2027';
const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
const SHOTS = [
    { name: 'stempeln', who: 'lea.muster', path: '/stempeln', phone: true },
    { name: 'abwesenheiten', who: 'noah.beispiel', path: '/abwesenheiten' },
    { name: 'monat', who: 'lea.muster', path: '/monat' },
    { name: 'team', who: 'sara.leitung', path: '/team' },
    {
        name: 'person',
        who: 'admin',
        path: '/verwaltung/personen',
        open: 'Lea Muster',
    },
];

function code() {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = SECRET.split('')
        .map((c) => alphabet.indexOf(c).toString(2).padStart(5, '0'))
        .join('');
    const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)));
    const hash = createHmac('sha1', key).update(counter).digest();
    const at = hash[19] & 15;

    return String((hash.readUInt32BE(at) & 0x7fffffff) % 1e6).padStart(6, '0');
}

async function shoot(browser, { name, who, path, phone, open }) {
    const page = await browser.newPage({
        viewport: phone
            ? { width: 390, height: 844 }
            : { width: 1200, height: 750 },
        deviceScaleFactor: phone ? 2 : 1.5,
        locale: 'de-CH',
        timezoneId: 'Europe/Zurich',
    });
    await page.goto(`${URL_BASE}/anmelden`);
    // Die Uhr des Servers gilt, damit die Bilder zu den Demodaten passen
    await page.getByLabel('E-Mail').fill(`${who}@schule.example`);
    await page.getByLabel('Passwort').first().fill(PASSWORD);
    await page.keyboard.press('Enter');
    await page.waitForURL((url) => url.pathname !== '/anmelden');
    if (page.url().endsWith('/code')) {
        await page.getByLabel('Code').first().fill(code());
        await page.keyboard.press('Enter');
        await page.waitForURL((url) => !url.pathname.startsWith('/anmelden'));
    }
    await page.goto(URL_BASE + path);
    if (open) {
        await page.getByRole('link', { name: open }).first().click();
        await page.waitForURL((url) => url.pathname !== path);
    }
    await page.waitForLoadState('networkidle');
    const png = (await page.screenshot()).toString('base64');
    const webp = await page.evaluate(async (data) => {
        const image = new Image();
        image.src = `data:image/png;base64,${data}`;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.width;
        canvas.height = image.height;
        canvas.getContext('2d').drawImage(image, 0, 0);

        return canvas.toDataURL('image/webp', 0.85).split(',')[1];
    }, png);
    writeFileSync(
        `public/bilder/hilfe/${name}.webp`,
        Buffer.from(webp, 'base64'),
    );
    await page.context().close();
}

mkdirSync('public/bilder/hilfe', { recursive: true });
const browser = await chromium.launch();
for (const shot of SHOTS) {
    await shoot(browser, shot);
}
await browser.close();
