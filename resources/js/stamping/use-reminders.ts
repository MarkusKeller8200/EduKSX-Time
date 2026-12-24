import { useEffect, useState } from 'react';
import { dueReminder, parseSettings } from './reminders.ts';
import type { Reminder, ReminderSettings } from './reminders.ts';
import type { View } from './model.ts';

const SETTINGS_KEY = 'eduksx-time:hinweise';
const SHOWN_KEY = 'eduksx-time:hinweis-gezeigt';
const HIDDEN_KEY = 'eduksx-time:hinweis-weg';

type Permission = NotificationPermission | 'unsupported';

export type Reminders = {
    settings: ReminderSettings;
    change: (change: Partial<ReminderSettings>) => void;
    permission: Permission;
    /** Fällig und noch nicht geschlossen */
    due: Reminder | null;
    hide: () => void;
    test: () => void;
};

/** Hinweise zur Mittagspause, solange die App offen ist (auch im Hintergrund, soweit das Gerät sie laufen lässt). */
export function useReminders(view: View | null, now: number): Reminders {
    const [settings, setSettings] = useState(() =>
        parseSettings(read(SETTINGS_KEY)),
    );
    const [permission, setPermission] = useState<Permission>(readPermission);
    const [hidden, setHidden] = useState(() => read(HIDDEN_KEY));
    const due = view ? dueReminder(view, settings, now) : null;
    const key = due?.key;

    useEffect(() => {
        // Browser spielen Ton erst nach einem Tipp; der erste gibt ihn frei
        window.addEventListener('pointerdown', unlockSound);
        window.addEventListener('keydown', unlockSound);

        return () => {
            window.removeEventListener('pointerdown', unlockSound);
            window.removeEventListener('keydown', unlockSound);
        };
    }, []);

    useEffect(() => {
        if (!due || read(SHOWN_KEY) === due.key) {
            return;
        }
        write(SHOWN_KEY, due.key);
        notify(due, settings.hasSound);
        // meldet sich je Hinweis einmal, nicht bei jeder Sekunde
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    const ask = async (): Promise<void> => {
        if (readPermission() === 'default') {
            await Notification.requestPermission();
        }
        setPermission(readPermission());
    };

    return {
        settings,
        change: (change) => {
            const next = { ...settings, ...change };
            setSettings(next);
            write(SETTINGS_KEY, JSON.stringify(next));
            if (change.isOn) {
                void ask();
            }
        },
        permission,
        due: due && due.key !== hidden ? due : null,
        hide: () => {
            if (key) {
                setHidden(key);
                write(HIDDEN_KEY, key);
            }
        },
        test: () => {
            unlockSound();
            void ask().then(() =>
                notify(
                    {
                        key: 'test',
                        title: 'Hinweis von EduKSX-Time',
                        text: 'So meldet sich die Mittagspause.',
                    },
                    settings.hasSound,
                ),
            );
        },
    };
}

function notify(reminder: Reminder, hasSound: boolean): void {
    if (hasSound) {
        playSound();
        navigator.vibrate?.([200, 100, 200]);
    }
    if (readPermission() !== 'granted') {
        return;
    }
    const options = {
        body: reminder.text,
        tag: reminder.key,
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

function unlockSound(): void {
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

function readPermission(): Permission {
    return 'Notification' in window ? Notification.permission : 'unsupported';
}

function read(key: string): string | null {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key: string, value: string): void {
    try {
        localStorage.setItem(key, value);
    } catch {
        // gesperrter Speicher: gilt nur bis zum Schliessen
    }
}
