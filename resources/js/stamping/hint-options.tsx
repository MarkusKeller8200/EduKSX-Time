import { Alert, Button, Checkbox, Field, NativeSelect } from '@eduksx/ui';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { OFFSETS } from './places.ts';
import { isPushSupported } from './push.ts';
import { LUNCH_LENGTHS, LUNCH_TIMES } from './reminders.ts';
import type { Places } from './use-places.ts';
import type { Reminders } from './use-reminders.ts';

function Options({ title, children }: { title: string; children: ReactNode }) {
    const heading = useId();

    return (
        <section aria-labelledby={heading} className="flex flex-col gap-3">
            <h2 id={heading} className="font-semibold">
                {title}
            </h2>
            {children}
        </section>
    );
}

/** Arbeitsorte (TIM-F-19): freiwillig, je Konto auf diesem Gerät. */
export function PlaceOptions({ places }: { places: Places }) {
    const { settings, change, isOn, hasPlaces, toggle, location, here } =
        places;
    if (!hasPlaces && !isOn) {
        return null;
    }

    return (
        <Options title="Hinweise am Arbeitsort">
            <Checkbox
                label="Ankunft und Verlassen des Arbeitsorts erkennen"
                hint="Ihr Standort bleibt auf diesem Gerät. Die Schule sieht ihn nicht. Es geht nur, solange EduKSX-Time offen ist. Startet die App Ihre Zeit selbst, entspricht die Buchung ungefähr Ihrer Ankunft."
                checked={isOn}
                onChange={(e) => toggle(e.target.checked)}
            />
            {isOn ? (
                <>
                    {location === 'denied' ? (
                        <Alert variant="warning">
                            Der Standort ist für EduKSX-Time gesperrt. Erlauben
                            lässt es sich in den Einstellungen des Geräts.
                        </Alert>
                    ) : location === 'unavailable' ? (
                        <Alert variant="info">
                            Das Gerät findet seinen Standort gerade nicht.
                        </Alert>
                    ) : here ? (
                        <p className="text-sm text-muted-foreground">
                            Sie sind am Arbeitsort {here}.
                        </p>
                    ) : null}
                    <Field label="Beim Ankommen">
                        <NativeSelect
                            value={settings.arrival}
                            onChange={(e) =>
                                change({
                                    arrival:
                                        e.target.value === 'auto'
                                            ? 'auto'
                                            : 'hint',
                                })
                            }
                        >
                            <option value="hint">
                                An das Stempeln erinnern
                            </option>
                            <option value="auto">Zeit selbst starten</option>
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Wie lange nach der Ankunft?"
                        hint="z. B. für den Weg vom Parkplatz"
                    >
                        <NativeSelect
                            value={settings.offsetMinutes}
                            onChange={(e) =>
                                change({
                                    offsetMinutes: Number(e.target.value),
                                })
                            }
                        >
                            {OFFSETS.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {minutes === 0
                                        ? 'sofort'
                                        : `nach ${minutes} Minuten`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Checkbox
                        label="Beim Verlassen an «Gehen» erinnern"
                        checked={settings.onLeave}
                        onChange={(e) => change({ onLeave: e.target.checked })}
                    />
                    <Checkbox
                        label="Mit Ton"
                        checked={settings.hasSound}
                        onChange={(e) => change({ hasSound: e.target.checked })}
                    />
                </>
            ) : null}
        </Options>
    );
}

const PUSH_TEXT: Partial<Record<Reminders['push'], string>> = {
    denied: 'Benachrichtigungen sind gesperrt. Erlauben lässt es sich in den Einstellungen des Geräts.',
    unsupported: 'Dieser Browser kann das nicht.',
    no_device: 'Bitte zuerst dieses Gerät verbinden (unten auf dieser Seite).',
    failed: 'Das hat nicht geklappt. Bitte mit dem Internet verbinden und nochmals versuchen. Einige Browser, z. B. Edge, sind nicht dabei.',
};

/** Hinweise zur Mittagspause (TIM-F-18). */
export function ReminderOptions({ reminders }: { reminders: Reminders }) {
    const { settings, change, permission, push, changePush } = reminders;

    return (
        <Options title="Hinweise zur Mittagspause">
            <Checkbox
                label="An Beginn und Ende der Mittagspause erinnern"
                checked={settings.isOn}
                onChange={(e) => change({ isOn: e.target.checked })}
            />
            {settings.isOn ? (
                <>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Beginn">
                            <NativeSelect
                                value={settings.lunchAt}
                                onChange={(e) =>
                                    change({ lunchAt: e.target.value })
                                }
                            >
                                {LUNCH_TIMES.map((time) => (
                                    <option key={time}>{time}</option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label="Dauer">
                            <NativeSelect
                                value={settings.lunchMinutes}
                                onChange={(e) =>
                                    change({
                                        lunchMinutes: Number(e.target.value),
                                    })
                                }
                            >
                                {LUNCH_LENGTHS.map((minutes) => (
                                    <option key={minutes} value={minutes}>
                                        {minutes} Minuten
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                    <Checkbox
                        label="Mit Ton"
                        checked={settings.hasSound}
                        onChange={(e) => change({ hasSound: e.target.checked })}
                    />
                    {reminders.hasPush && isPushSupported() ? (
                        <Checkbox
                            label="Auch bei geschlossener App"
                            hint="Der Hinweis kommt über Apple, Google oder Mozilla, ohne Ihren Namen und ohne Ihre Zeiten. Diese Firmen erfahren die Adresse Ihres Geräts und den Zeitpunkt. Er kommt nur, wenn Sie eingestempelt sind, und lässt darum auf Arbeit schliessen."
                            checked={push === 'active' || push === 'busy'}
                            disabled={push === 'busy'}
                            onChange={(e) => changePush(e.target.checked)}
                        />
                    ) : null}
                    {PUSH_TEXT[push] ? (
                        <Alert variant="warning" announce>
                            {PUSH_TEXT[push]}
                        </Alert>
                    ) : null}
                    <p className="text-sm text-muted-foreground">
                        Das Ende zählt ab Ihrer gestempelten Pause. Die Pause
                        stempeln Sie selbst.
                    </p>
                    {permission === 'denied' && push !== 'denied' ? (
                        <Alert variant="warning">
                            Benachrichtigungen sind für EduKSX-Time gesperrt.
                            Der Hinweis erscheint nur in der App. Erlauben lässt
                            es sich in den Einstellungen des Geräts.
                        </Alert>
                    ) : permission === 'unsupported' ? (
                        <Alert variant="info">
                            Dieser Browser zeigt hier keine Benachrichtigungen.
                            Auf dem iPhone geht es erst, wenn EduKSX-Time auf
                            dem Home-Bildschirm installiert ist.
                        </Alert>
                    ) : null}
                    <div>
                        <Button variant="outline" onClick={reminders.test}>
                            Hinweis testen
                        </Button>
                    </div>
                </>
            ) : null}
        </Options>
    );
}
