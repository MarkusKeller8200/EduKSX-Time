import { api } from '../lib/api.ts';
import type { ReminderSettings } from './reminders.ts';

/** Mittagshinweise bei geschlossener App: Der Server sendet, der Push-Dienst des Browsers stellt zu (TIM-F-18). */
export type PushState =
    | 'off'
    | 'active'
    | 'unsupported'
    | 'denied'
    | 'no_device'
    | 'failed';

const PATH = 'me/push-subscription';

export const isPushSupported = (): boolean =>
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window;

export async function enablePush(
    settings: ReminderSettings,
): Promise<PushState> {
    if (!isPushSupported()) {
        return 'unsupported';
    }
    if (Notification.permission !== 'granted') {
        return 'denied';
    }
    const status = await api<{ public_key: string | null }>('GET', PATH);
    if (!status.ok || !status.data?.public_key) {
        return 'failed';
    }
    try {
        const worker = await navigator.serviceWorker.ready;
        const key = bytes(status.data.public_key);
        let subscription = await worker.pushManager.getSubscription();
        if (subscription && !isSame(subscription, key)) {
            // Schlüssel der Instanz hat gewechselt
            await subscription.unsubscribe();
            subscription = null;
        }
        subscription ??= await worker.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: key,
        });
        const { endpoint, keys } = subscription.toJSON();
        const saved = await api('PUT', PATH, {
            endpoint,
            public_key: plain(keys?.p256dh),
            auth_token: plain(keys?.auth),
            lunch_at: settings.lunchAt,
            lunch_minutes: settings.lunchMinutes,
            has_sound: settings.hasSound,
        });
        if (saved.ok) {
            return 'active';
        }
        await subscription.unsubscribe();

        return saved.code === 'device_required' ? 'no_device' : 'failed';
    } catch {
        return 'failed';
    }
}

/** Zuerst beim Browser abmelden: Auch ohne Verbindung zum Server kommt danach nichts mehr an. */
export async function disablePush(): Promise<void> {
    try {
        const worker = await navigator.serviceWorker?.getRegistration();
        await (await worker?.pushManager?.getSubscription())?.unsubscribe();
    } catch {
        // nichts angemeldet
    }
    await api('DELETE', PATH);
}

const plain = (value = ''): string =>
    value.replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');

function bytes(base64url: string): Uint8Array<ArrayBuffer> {
    const text = atob(base64url.replaceAll('-', '+').replaceAll('_', '/'));

    return Uint8Array.from(text, (c) => c.charCodeAt(0));
}

function isSame(subscription: PushSubscription, key: Uint8Array): boolean {
    const current = subscription.options.applicationServerKey;

    return (
        current !== null &&
        new Uint8Array(current).every((byte, i) => byte === key[i])
    );
}
