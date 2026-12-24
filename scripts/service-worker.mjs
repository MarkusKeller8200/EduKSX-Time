// Service Worker der Stempel-App nach dem Bauen schreiben: Liste der Dateien aus dem Vite-Manifest, Version aus deren
// Inhalt. Aufruf: node scripts/service-worker.mjs (läuft am Ende von «npm run build»).
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');
const manifest = JSON.parse(read('public/build/manifest.json'));

const files = new Set();
const collect = (key) => {
    const chunk = manifest[key];
    if (!chunk) {
        throw new Error(`Einstieg ${key} fehlt im Vite-Manifest.`);
    }
    if (files.has(`/build/${chunk.file}`)) {
        return;
    }
    for (const file of [
        chunk.file,
        ...(chunk.css ?? []),
        ...(chunk.assets ?? []),
    ]) {
        files.add(`/build/${file}`);
    }
    (chunk.imports ?? []).forEach(collect);
};
collect('resources/js/stempeln.tsx');
collect('resources/css/app.css');
for (const file of ['/manifest.webmanifest', '/favicon.svg', '/icon-192.png']) {
    files.add(file);
}

const list = [...files].sort((a, b) => a.localeCompare(b));
const source = read('resources/js/service-worker.js');
// die Hülle selbst ändert mit ihrer Vorlage
const version = createHash('sha256')
    .update(list.join('\n'))
    .update(source)
    .update(read('resources/views/stempeln.blade.php'))
    .update(read('resources/views/partials/app-head.blade.php'))
    .digest('hex')
    .slice(0, 12);
writeFileSync(
    resolve(root, 'public/service-worker.js'),
    source
        .replace('/*FILES*/ []', JSON.stringify(list))
        .replace('/*VERSION*/', version),
);
console.log(
    `Service Worker ${version}: ${list.length} Dateien der Stempel-App`,
);
