import { useEffect, useRef, useState } from 'react';
import {
    askPermission,
    LAST_ACCOUNT,
    notify,
    readLocal,
    TRACES,
    unlockSound,
    writeLocal,
} from './notify.ts';
import { duePlace, locate, parsePlaces } from './places.ts';
import type { PlaceEvent, PlaceSettings, Presence } from './places.ts';
import type { Stamping } from './use-stamping.ts';

const SETTINGS_KEY = 'eduksx-time:arbeitsorte';
const PRESENCE_KEY = TRACES.presence;
const DONE_KEY = TRACES.placeDone;
const HIDDEN_KEY = TRACES.placeHidden;

export type LocationState = 'off' | 'waiting' | 'ok' | 'denied' | 'unavailable';

export type Places = {
    settings: PlaceSettings;
    isOn: boolean;
    /** Hat die Schule Arbeitsorte erfasst? */
    hasPlaces: boolean;
    toggle: (isOn: boolean) => void;
    change: (change: Partial<Omit<PlaceSettings, 'account'>>) => void;
    location: LocationState;
    /** Name des Arbeitsorts, an dem das Gerät gerade ist */
    here: string | null;
    due: PlaceEvent | null;
    hide: () => void;
};

/**
 * Arbeitsorte bei offener App (TIM-F-19). Browser geben einer geschlossenen App keinen Standort; beim nächsten Öffnen
 * holt die App den Vergleich nach.
 */
export function usePlaces(
    stamping: Stamping,
    announce: (text: string) => void,
): Places {
    const { status, view, now, connection } = stamping;
    const [settings, setSettings] = useState(() =>
        parsePlaces(readLocal(SETTINGS_KEY)),
    );
    const [presence, setPresence] = useState(readPresence);
    const [location, setLocation] = useState<LocationState>('off');
    const [hidden, setHidden] = useState(() => readLocal(HIDDEN_KEY));
    const places = status?.workplaces;
    const latest = useRef(places);
    useEffect(() => {
        latest.current = places;
    }, [places]);
    const isOn = status !== null && settings.account === status.account_key;
    const hasPlaces = (places?.length ?? 0) > 0;
    const isWatching = isOn && hasPlaces;
    // erst nach dem Abgleich: Vielleicht läuft die Zeit schon, gestartet an einem anderen Gerät
    const isReady = connection.state !== 'loading';

    useEffect(() => {
        if (!isWatching || !('geolocation' in navigator)) {
            return;
        }
        const id = navigator.geolocation.watchPosition(
            ({ coords }) => {
                setLocation('ok');
                setPresence((previous) => {
                    const next = locate(
                        previous,
                        {
                            latitude: coords.latitude,
                            longitude: coords.longitude,
                            accuracy: coords.accuracy,
                            at: Date.now(),
                        },
                        latest.current ?? [],
                    );
                    writeLocal(
                        PRESENCE_KEY,
                        next ? JSON.stringify(next) : null,
                    );

                    return next;
                });
            },
            (error) =>
                setLocation(
                    error.code === error.PERMISSION_DENIED
                        ? 'denied'
                        : 'unavailable',
                ),
            { enableHighAccuracy: true, maximumAge: 30_000, timeout: 60_000 },
        );

        return () => navigator.geolocation.clearWatch(id);
    }, [isWatching]);

    /** Nichts über den Aufenthalt zurücklassen */
    const forget = (): void => {
        setPresence(null);
        [PRESENCE_KEY, DONE_KEY, HIDDEN_KEY].forEach((name) =>
            writeLocal(name, null),
        );
    };
    const account = status?.account_key ?? null;
    const isSignedOut = connection.state === 'signed_out';
    useEffect(() => {
        // abgemeldet oder ein anderes Konto am gleichen Gerät, auch ohne eingeschaltete Arbeitsorte
        const last = readLocal(LAST_ACCOUNT) ?? settings.account;
        if (
            isSignedOut ||
            (account !== null && last !== null && last !== account)
        ) {
            Object.values(TRACES).forEach((name) => writeLocal(name, null));
        }
        if (account !== null && !isSignedOut) {
            writeLocal(LAST_ACCOUNT, account);
        }
    }, [account, isSignedOut, settings.account]);

    const due = view && isOn ? duePlace(view, presence, settings, now) : null;
    const key = due?.key;

    useEffect(() => {
        if (!due || !status || !isReady || readLocal(DONE_KEY) === due.key) {
            return;
        }
        // zuerst merken: Ein zweites Fenster oder ein Neuladen bucht nicht nochmals
        writeLocal(DONE_KEY, due.key);
        if (due.type === 'leave' || settings.arrival === 'hint') {
            notify(due, settings.hasSound);

            return;
        }
        const type = status.booking_types.find((t) => t.symbol === 'work');
        void stamping.book('clock_in', type?.id).then((isBooked) => {
            const text = isBooked
                ? '«Kommen» ist gebucht. Falsch? Kurz danach geht «Rückgängig».'
                : due.text;
            notify(
                {
                    ...due,
                    title: isBooked ? 'Zeit läuft' : due.title,
                    text,
                },
                settings.hasSound,
            );
            announce(text);
        });
        // je Ankunft bzw. Verlassen einmal, nicht bei jeder Sekunde
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key, isReady]);

    const store = (next: PlaceSettings): void => {
        setSettings(next);
        writeLocal(SETTINGS_KEY, JSON.stringify(next));
    };

    return {
        settings,
        isOn,
        hasPlaces,
        change: (change) => store({ ...settings, ...change }),
        toggle: (next) => {
            store({
                ...settings,
                account: next ? (status?.account_key ?? null) : null,
            });
            forget();
            if (next) {
                unlockSound();
                setLocation('waiting');
                void askPermission();
            } else {
                setLocation('off');
            }
        },
        location,
        here: isOn && presence?.placeId ? presence.name : null,
        due: due && due.key !== hidden ? due : null,
        hide: () => {
            if (key) {
                setHidden(key);
                writeLocal(HIDDEN_KEY, key);
            }
        },
    };
}

function readPresence(): Presence | null {
    try {
        return JSON.parse(readLocal(PRESENCE_KEY) ?? 'null') as Presence | null;
    } catch {
        return null;
    }
}
