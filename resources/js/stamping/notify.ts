import type { Reminder } from './reminders.ts';

/** Benachrichtigung, Ton und Vibration der Stempel-App. Texte stehen auf dem Sperrbildschirm: keine Zeiten, keine Namen. */
export type Permission = NotificationPermission | 'unsupported';

export function readPermission(): Permission {
    return 'Notification' in window ? Notification.permission : 'unsupported';
}

export async function askPermission(): Promise<Permission> {
    if (readPermission() === 'default') {
        await Notification.requestPermission();
    }

    return readPermission();
}

export function notify(reminder: Reminder, hasSound: boolean): void {
    if (hasSound) {
        playSound();
        navigator.vibrate?.([200, 100, 200]);
    }
    if (readPermission() !== 'granted') {
        return;
    }
    const options = {
        body: reminder.text,
        tag: reminder.tag,
        icon: '/icon-192.png',
        lang: 'de-CH',
        silent: !hasSound,
    };
    // Android zeigt Benachrichtigungen nur über den Service Worker
    void navigator.serviceWorker
        ?.getRegistration()
        .then(async (worker) => {
            if (worker) {
                await worker.showNotification(reminder.title, options);
            } else {
                new Notification(reminder.title, options);
            }
        })
        .catch(() => undefined);
}

let audio: AudioContext | null = null;

/** Browser spielen Ton erst nach einem Tipp; der erste gibt ihn frei. */
export function unlockSound(): void {
    try {
        audio ??= new AudioContext();
        void audio.resume();
    } catch {
        // kein Ton auf diesem Gerät: Hinweis und Benachrichtigung bleiben
    }
}

/** Zwei kurze, weiche Töne; erzeugt statt geladen, darum auch offline. */
function playSound(): void {
    if (audio?.state !== 'running') {
        return;
    }
    for (const [delay, frequency] of [
        [0, 660],
        [0.25, 880],
    ]) {
        const at = audio.currentTime + delay;
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(0, at);
        volume.gain.linearRampToValueAtTime(0.3, at + 0.02);
        volume.gain.exponentialRampToValueAtTime(0.001, at + 0.5);
        tone.connect(volume).connect(audio.destination);
        tone.start(at);
        tone.stop(at + 0.5);
    }
}

/** Was die Hinweise über den Tag verraten; Einstellungen gehören nicht dazu. */
export const TRACES = {
    presence: 'eduksx-time:am-arbeitsort',
    placeDone: 'eduksx-time:arbeitsort-erledigt',
    placeHidden: 'eduksx-time:arbeitsort-weg',
    lunchShown: 'eduksx-time:hinweis-gezeigt',
    lunchHidden: 'eduksx-time:hinweis-weg',
};

/** Zuletzt benutztes Konto, nur als Kennung: Bei einem anderen Konto verschwinden die Spuren der Person davor. */
export const LAST_ACCOUNT = 'eduksx-time:letztes-konto';

export function readLocal(key: string): string | null {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

export function writeLocal(key: string, value: string | null): void {
    try {
        if (value === null) {
            localStorage.removeItem(key);
        } else {
            localStorage.setItem(key, value);
        }
    } catch {
        // gesperrter Speicher: gilt nur bis zum Schliessen
    }
}
