import { useEffect, useRef, useState } from 'react';
import {
    askPermission,
    notify,
    readLocal,
    readPermission,
    TRACES,
    unlockSound,
    writeLocal,
} from './notify.ts';
import type { Permission } from './notify.ts';
import { disablePush, enablePush } from './push.ts';
import type { PushState } from './push.ts';
import { dueReminder, parseSettings } from './reminders.ts';
import type { Reminder, ReminderSettings } from './reminders.ts';
import type { Stamping } from './use-stamping.ts';

const SETTINGS_KEY = 'eduksx-time:hinweise';
const SHOWN_KEY = TRACES.lunchShown;
const HIDDEN_KEY = TRACES.lunchHidden;

export type Reminders = {
    settings: ReminderSettings;
    change: (change: Partial<Omit<ReminderSettings, 'pushAccount'>>) => void;
    permission: Permission;
    push: PushState | 'busy';
    /** Lässt die Schule Hinweise bei geschlossener App zu? */
    hasPush: boolean;
    changePush: (isOn: boolean) => void;
    /** Fällig und noch nicht geschlossen */
    due: Reminder | null;
    hide: () => void;
    test: () => void;
};

/** Hinweise zur Mittagspause: bei offener App vom Gerät, bei geschlossener auf Wunsch vom Server. */
export function useReminders(stamping: Stamping): Reminders {
    const { view, now, status, connection } = stamping;
    const account = status?.account_key ?? null;
    const [settings, setSettings] = useState(() =>
        parseSettings(readLocal(SETTINGS_KEY)),
    );
    const [permission, setPermission] = useState<Permission>(readPermission);
    const [push, setPush] = useState<PushState | 'busy'>('off');
    const [hidden, setHidden] = useState(() => readLocal(HIDDEN_KEY));
    const refreshed = useRef<string | null>(null);
    const due = view ? dueReminder(view, settings, now) : null;
    const key = due?.key;
    const hasPush = status?.is_push_available === true;
    const wantsPush =
        hasPush &&
        settings.isOn &&
        account !== null &&
        settings.pushAccount === account;

    useEffect(() => {
        window.addEventListener('pointerdown', unlockSound);
        window.addEventListener('keydown', unlockSound);

        return () => {
            window.removeEventListener('pointerdown', unlockSound);
            window.removeEventListener('keydown', unlockSound);
        };
    }, []);

    useEffect(() => {
        if (!due || readLocal(SHOWN_KEY) === due.key) {
            return;
        }
        writeLocal(SHOWN_KEY, due.key);
        notify(due, settings.hasSound);
        // meldet sich je Hinweis einmal, nicht bei jeder Sekunde
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    useEffect(() => {
        // einmal je Öffnen erneuern: Browser wechseln die Adresse gelegentlich
        if (
            !wantsPush ||
            connection.state !== 'ok' ||
            refreshed.current === account
        ) {
            return;
        }
        refreshed.current = account;
        void enablePush(settings).then(setPush);
    }, [wantsPush, connection.state, account, settings]);

    const isOtherAccount =
        account !== null &&
        settings.pushAccount !== null &&
        settings.pushAccount !== account;
    useEffect(() => {
        // geteiltes Gerät: Hinweise der Person davor kommen hier nicht mehr an
        if (isOtherAccount) {
            void disablePush();
        }
    }, [isOtherAccount]);

    const store = (next: ReminderSettings): void => {
        setSettings(next);
        writeLocal(SETTINGS_KEY, JSON.stringify(next));
    };

    return {
        settings,
        change: (change) => {
            const next = { ...settings, ...change };
            if (!next.isOn) {
                next.pushAccount = null;
            }
            store(next);
            if (change.isOn) {
                void askPermission().then(setPermission);
            }
            if (wantsPush) {
                if (next.isOn) {
                    void enablePush(next).then(setPush);
                } else {
                    setPush('off');
                    void disablePush();
                }
            }
        },
        permission,
        push,
        hasPush,
        changePush: (isOn) => {
            if (!isOn || !account) {
                store({ ...settings, pushAccount: null });
                setPush('off');
                void disablePush();

                return;
            }
            setPush('busy');
            refreshed.current = account;
            void askPermission().then(async (answer) => {
                setPermission(answer);
                const state = await enablePush(settings);
                setPush(state);
                store({
                    ...settings,
                    pushAccount: state === 'active' ? account : null,
                });
            });
        },
        due: due && due.key !== hidden ? due : null,
        hide: () => {
            if (key) {
                setHidden(key);
                writeLocal(HIDDEN_KEY, key);
            }
        },
        test: () => {
            unlockSound();
            void askPermission().then((answer) => {
                setPermission(answer);
                notify(
                    {
                        key: 'test',
                        tag: 'test',
                        title: 'Hinweis von EduKSX-Time',
                        text: 'So melden sich die Hinweise.',
                    },
                    settings.hasSound,
                );
            });
        },
    };
}
