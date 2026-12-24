import { useEffect, useState } from 'react';

type InstallEvent = Event & { prompt: () => Promise<unknown> };

export type Install = {
    isInstalled: boolean;
    /** Hinweis zum Installieren zeigen */
    hint: boolean;
    prompt: (() => void) | null;
    hide: () => void;
};

const HIDDEN_KEY = 'eduksx-time:installieren-aus';

/** Installation als App (TIM-F-02): Android und Desktop mit Knopf, iPhone mit Anleitung. */
export function useInstall(): Install {
    const [event, setEvent] = useState<InstallEvent | null>(null);
    const [isInstalled, setIsInstalled] = useState(
        () =>
            matchMedia('(display-mode: standalone)').matches ||
            (navigator as { standalone?: boolean }).standalone === true,
    );
    const [isHidden, setIsHidden] = useState(() => {
        try {
            return localStorage.getItem(HIDDEN_KEY) === '1';
        } catch {
            return false;
        }
    });
    useEffect(() => {
        const offer = (e: Event): void => {
            e.preventDefault();
            setEvent(e as InstallEvent);
        };
        const done = (): void => {
            setEvent(null);
            setIsInstalled(true);
        };
        window.addEventListener('beforeinstallprompt', offer);
        window.addEventListener('appinstalled', done);

        return () => {
            window.removeEventListener('beforeinstallprompt', offer);
            window.removeEventListener('appinstalled', done);
        };
    }, []);
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);

    return {
        isInstalled,
        hint: !isInstalled && !isHidden && (event !== null || isIos),
        prompt: event
            ? () => {
                  void event.prompt();
                  setEvent(null);
              }
            : null,
        hide: () => {
            setIsHidden(true);
            try {
                localStorage.setItem(HIDDEN_KEY, '1');
            } catch {
                // gesperrter Speicher: Hinweis kommt beim nächsten Öffnen wieder
            }
        },
    };
}
