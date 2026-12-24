import {
    Alert,
    AlertDialog,
    BrandWordmark,
    Button,
    buttonClasses,
    cn,
    Dialog,
    EduksxIcon,
    Field,
    Input,
    Checkbox,
    NativeSelect,
} from '@eduksx/ui';
import {
    CalendarDays,
    CloudOff,
    History,
    Menu,
    RefreshCw,
    Timer,
} from '@eduksx/ui/lucide';
import { useEffect, useId, useState } from 'react';
import type { ReactNode } from 'react';
import {
    BreakIcon,
    ClockInIcon,
    ClockOutIcon,
    ResumeIcon,
} from '../components/stamp-icons.tsx';
import {
    balance,
    clock,
    dateLong,
    dateOf,
    dateShort,
    duration,
    instantOf,
} from '../time/format.ts';
import { BOOKING_KIND } from '../time/labels.ts';
import type { BookingKind } from '../time/types.ts';
import ColorSchemeSwitch from '../components/color-scheme-switch.tsx';
import ClockRing from './clock-ring.tsx';
import { FOCUS_RING, FOOTER_LINKS } from '../lib/links.ts';
import { LUNCH_LENGTHS, LUNCH_TIMES } from './reminders.ts';
import { useInstall } from './use-install.ts';
import type { Install } from './use-install.ts';
import { useReminders } from './use-reminders.ts';
import type { Reminders } from './use-reminders.ts';
import { useStamping } from './use-stamping.ts';
import type { Stamping } from './use-stamping.ts';

const CONNECT = '/geraete/verbinden';
const TYPE_KEY = 'eduksx-time:buchungsart';
/** Ab dieser Abweichung der Geräteuhr weist die App darauf hin (TIM-NF-03) */
const CLOCK_NOTICE_SECONDS = 120;

export type AppInfo = { version: string; stage: string; build: string | null };

/** Schnellaktionen des Startbildschirms (TIM-F-02): `/stempeln?aktion=…`; gebucht wird erst nach einem Tipp. */
const ACTIONS: Record<string, BookingKind[]> = {
    kommen: ['clock_in', 'break_end'],
    pause: ['break_start', 'break_end'],
    gehen: ['clock_out'],
};

export default function StampingApp({ info }: { info: AppInfo }) {
    const stamping = useStamping();
    const install = useInstall();
    const reminders = useReminders(stamping.view, stamping.now);
    const page = useHash() === '#mehr' ? 'mehr' : 'stempeln';
    const [announcement, setAnnouncement] = useState('');

    return (
        <div className="mx-auto flex min-h-dvh max-w-xl flex-col pb-[calc(4.5rem+env(safe-area-inset-bottom))]">
            <a
                href="#inhalt"
                className={cn(
                    'sr-only bg-background text-sm focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:px-3 focus:py-2',
                    FOCUS_RING,
                )}
                onClick={(event) => {
                    event.preventDefault();
                    document.getElementById('inhalt')?.focus();
                }}
            >
                Zum Inhalt springen
            </a>
            <header className="sticky top-0 z-10 flex flex-wrap items-center gap-2 border-b border-border bg-background px-4 pt-[calc(0.6rem+env(safe-area-inset-top))] pb-2.5">
                <a
                    href="/stempeln"
                    className={cn(
                        'inline-flex items-center gap-2 rounded-sm text-lg',
                        FOCUS_RING,
                    )}
                >
                    <EduksxIcon name="time" size={26} />
                    <BrandWordmark brand="education" suffix="Time" />
                </a>
                <ColorSchemeSwitch className="ml-auto shrink-0" />
                <ConnectionBadge stamping={stamping} />
            </header>
            <main
                id="inhalt"
                tabIndex={-1}
                className="flex flex-1 flex-col gap-4 p-4 outline-none"
            >
                <h1 className="sr-only">
                    {page === 'mehr' ? 'Mehr' : 'Stempeln'}
                </h1>
                {reminders.due ? (
                    <Alert
                        variant="warning"
                        announce
                        title={reminders.due.title}
                        onDismiss={reminders.hide}
                        dismissLabel="Hinweis schliessen"
                    >
                        {reminders.due.text}
                    </Alert>
                ) : null}
                {page === 'mehr' ? (
                    <MorePage
                        stamping={stamping}
                        reminders={reminders}
                        install={install}
                        info={info}
                    />
                ) : (
                    <StampPage
                        stamping={stamping}
                        install={install}
                        announce={setAnnouncement}
                    />
                )}
            </main>
            <TabBar page={page} />
            <div className="sr-only" aria-live="polite">
                {announcement}
            </div>
        </div>
    );
}

function ConnectionBadge({ stamping }: { stamping: Stamping }) {
    const { connection, waiting, isSyncing } = stamping;
    const count = waiting.length;
    if (
        connection.state === 'loading' ||
        (connection.state === 'ok' && !count)
    ) {
        return null;
    }
    const text =
        count > 0
            ? `${count} nicht übertragen`
            : connection.state === 'signed_out'
              ? 'Nicht verbunden'
              : 'Offline';

    return (
        <button
            type="button"
            onClick={stamping.refresh}
            aria-label={`${text}. Jetzt übertragen`}
            className={cn(
                'inline-flex min-h-9 items-center gap-1.5 rounded-full bg-warning-soft px-3 text-xs font-medium text-warning',
                FOCUS_RING,
            )}
        >
            {connection.state === 'ok' ? (
                <RefreshCw
                    className={cn('size-3.5', isSyncing && 'animate-spin')}
                    aria-hidden
                />
            ) : (
                <CloudOff className="size-3.5" aria-hidden />
            )}
            {text}
        </button>
    );
}

function StampPage({
    stamping,
    install,
    announce,
}: {
    stamping: Stamping;
    install: Install;
    announce: (text: string) => void;
}) {
    const { now, status, view, connection } = stamping;
    const [typeId, setTypeId] = useState(readType);

    if (!status || !view) {
        return connection.state === 'loading' ? (
            <p
                className="py-16 text-center text-muted-foreground"
                role="status"
            >
                EduKSX-Time startet …
            </p>
        ) : (
            <NotConnected stamping={stamping} />
        );
    }

    const types = status.booking_types;
    const type = types.find((t) => t.id === typeId) ?? types[0];
    const typeName = types.find((t) => t.id === view.last?.typeId)?.name;
    const isRunning = view.state === 'in' || view.state === 'break';
    const book = async (kind: BookingKind): Promise<void> => {
        if (await stamping.book(kind, type?.id)) {
            announce(`${BOOKING_KIND[kind]} ${clock(Date.now())} gebucht.`);
        }
    };
    const legalNow = view.legalBreaks.find((s) => s.from <= now / 1000);

    return (
        <>
            <Notices stamping={stamping} install={install} />
            {isRunning ? (
                <ClockRing view={view} now={now} />
            ) : (
                <div className="pt-2 text-center">
                    <p className="text-5xl font-semibold tracking-tight tabular-nums">
                        <span className="sr-only">Aktuelle Zeit </span>
                        {clock(now)}
                    </p>
                    <p className="mt-1 text-muted-foreground">
                        {dateLong(dateOf(now))}
                    </p>
                </div>
            )}
            <StateCard
                state={view.state}
                detail={
                    view.state === 'in'
                        ? `${typeName ?? 'Arbeitszeit'}, ${view.last?.kind === 'break_end' ? 'wieder ' : ''}seit ${clock(view.since ?? now)}`
                        : view.state === 'break'
                          ? `seit ${clock(view.since ?? now)}`
                          : view.today.length > 0 && view.last
                            ? `Zuletzt gegangen um ${clock(view.last.at)}`
                            : 'Bereit zum Stempeln'
                }
            >
                <UndoButton stamping={stamping} announce={announce} />
            </StateCard>
            {view.state === 'forgotten' ? (
                <Forgotten stamping={stamping} />
            ) : null}

            {view.state === 'out' && types.length > 1 ? (
                <fieldset className="flex flex-wrap gap-2">
                    <legend className="mb-1.5 text-sm text-muted-foreground">
                        Buchungsart
                    </legend>
                    {types.map((t) => (
                        <label
                            key={t.id}
                            className="flex min-h-11 min-w-32 flex-1 cursor-pointer items-center justify-center gap-2 rounded-full border border-input bg-card px-4 font-medium has-checked:border-ring has-checked:bg-accent has-checked:text-accent-foreground has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring"
                        >
                            <input
                                type="radio"
                                name="buchungsart"
                                className="sr-only"
                                checked={t.id === type?.id}
                                onChange={() => {
                                    setTypeId(t.id);
                                    writeType(t.id);
                                }}
                            />
                            <span aria-hidden="true">
                                {t.id === type?.id ? '✓' : '○'}
                            </span>
                            {t.name}
                        </label>
                    ))}
                </fieldset>
            ) : null}

            {view.state === 'out' ? (
                <StampButton tone="in" onClick={() => void book('clock_in')}>
                    <ClockInIcon className="size-9" /> Kommen
                </StampButton>
            ) : view.state === 'in' ? (
                <div className="grid grid-cols-2 gap-3">
                    <StampButton
                        tone="break"
                        onClick={() => void book('break_start')}
                    >
                        <BreakIcon /> Pause
                    </StampButton>
                    <StampButton
                        tone="out"
                        onClick={() => void book('clock_out')}
                    >
                        <ClockOutIcon /> Gehen
                    </StampButton>
                </div>
            ) : view.state === 'break' ? (
                <div className="grid gap-3">
                    <StampButton
                        tone="resume"
                        onClick={() => void book('break_end')}
                    >
                        <BreakIcon className="size-9" />
                        <span className="flex flex-col items-start leading-tight">
                            Pause beenden
                            <small className="inline-flex items-center gap-1 text-sm font-medium">
                                <ResumeIcon className="size-3.5" />
                                weiterarbeiten
                            </small>
                        </span>
                    </StampButton>
                    <StampButton
                        tone="out-small"
                        onClick={() => void book('clock_out')}
                    >
                        <ClockOutIcon className="size-5" /> Gehen (Feierabend)
                    </StampButton>
                </div>
            ) : null}

            {view.isLegalBreakNow && legalNow ? (
                <Alert variant="info">
                    <strong>
                        Gesetzliche Pause bis {clock(legalNow.until * 1000)}.
                    </strong>{' '}
                    Diese Minuten zählen nicht als Arbeitszeit. Gestempelte
                    Pausen werden angerechnet, die Uhr läuft weiter.
                </Alert>
            ) : null}

            <dl className="grid grid-cols-3 gap-2">
                {[
                    [
                        'Ist heute',
                        duration(Math.round(view.result.workSeconds / 60)),
                    ],
                    [
                        'Soll heute',
                        view.targetMinutes === null
                            ? 'unbekannt'
                            : duration(view.targetMinutes),
                    ],
                    [
                        'Saldo heute',
                        view.balanceMinutes === null
                            ? 'unbekannt'
                            : balance(view.balanceMinutes),
                    ],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="rounded-lg border border-border bg-card px-2 py-2 text-center"
                    >
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>

            <TodayList stamping={stamping} />
            <QuickAction view={view.state} book={book} />
        </>
    );
}

function StateCard({
    state,
    detail,
    children,
}: {
    state: NonNullable<Stamping['view']>['state'];
    detail: string;
    children?: ReactNode;
}) {
    const look = {
        in: [
            'Eingestempelt',
            'border-l-success',
            'bg-success-soft text-success',
        ],
        break: [
            'In der Pause',
            'border-l-warning',
            'bg-warning-soft text-warning',
        ],
        out: [
            'Nicht eingestempelt',
            'border-l-input',
            'bg-muted text-muted-foreground',
        ],
        forgotten: [
            'Gehen fehlt',
            'border-l-warning',
            'bg-warning-soft text-warning',
        ],
    }[state];

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-3 rounded-lg border border-l-4 border-border bg-card px-4 py-3',
                look[1],
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'grid size-10 shrink-0 place-items-center rounded-full text-lg font-bold',
                    look[2],
                )}
            >
                {state === 'in' ? (
                    '✓'
                ) : state === 'break' ? (
                    <BreakIcon />
                ) : state === 'out' ? (
                    '○'
                ) : (
                    '!'
                )}
            </span>
            <span role="status" className="min-w-32 flex-1">
                <strong className="block">{look[0]}</strong>
                {state === 'forgotten' ? null : (
                    <span className="text-sm text-muted-foreground">
                        {detail}
                    </span>
                )}
            </span>
            {children}
        </div>
    );
}

const TONES = {
    in: 'min-h-22 border-success bg-success text-2xl text-background',
    break: 'min-h-18 border-warning bg-warning-soft text-xl text-warning',
    resume: 'min-h-22 border-warning bg-warning text-xl text-background',
    out: 'min-h-18 border-destructive bg-destructive text-xl text-destructive-contrast',
    'out-small':
        'min-h-12 border-destructive bg-card text-base text-destructive',
};

/** Jeder Zustand hat eine eigene Farbe und ein eigenes Zeichen (Entscheid aus dem Prototyp). */
function StampButton({
    tone,
    onClick,
    children,
}: {
    tone: keyof typeof TONES;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                'flex w-full touch-manipulation items-center justify-center gap-3 rounded-2xl border px-4 font-semibold active:scale-[0.985]',
                TONES[tone],
                FOCUS_RING,
            )}
        >
            {children}
        </button>
    );
}

/** Vergessenes Gehen nachtragen (TIM-F-06): Vorschlag Feierabend, höchstens so lange zurück, wie die Regel erlaubt. */
function Forgotten({ stamping }: { stamping: Stamping }) {
    const { view, now, status } = stamping;
    const [isOpen, setIsOpen] = useState(false);
    const [time, setTime] = useState('');
    const [isNextDay, setIsNextDay] = useState(false);
    const [error, setError] = useState('');
    const last = view?.last;
    if (!last || !status) {
        return null;
    }
    const age = Math.round(
        (Date.parse(`${dateOf(now)}T12:00:00Z`) -
            Date.parse(`${last.workOn}T12:00:00Z`)) /
            86_400_000,
    );
    const link = (
        <a
            href={`/korrekturen?tag=${last.workOn}`}
            className={buttonClasses({ variant: 'outline' })}
        >
            Korrektur beantragen
        </a>
    );
    const text = (
        <>
            Am {dateShort(last.workOn)} fehlt das Gehen. Letzte Buchung:{' '}
            {BOOKING_KIND[last.kind]} um {clock(last.at)}.
        </>
    );
    if (age > status.rule.max_backdate_days) {
        return (
            <Alert variant="warning" title="Gehen fehlt" action={link}>
                {text} Der Tag liegt zu weit zurück zum Nachtragen.
            </Alert>
        );
    }
    const save = async (): Promise<void> => {
        const day = new Date(`${last.workOn}T12:00:00Z`);
        day.setUTCDate(day.getUTCDate() + (isNextDay ? 1 : 0));
        const at = time ? instantOf(day.toISOString().slice(0, 10), time) : NaN;
        if (!(at > last.at) || at > Date.now()) {
            setError(
                `Bitte eine Zeit nach ${clock(last.at)} eingeben, die nicht in der Zukunft liegt.`,
            );

            return;
        }
        if (await stamping.backdate(at)) {
            setIsOpen(false);
        }
    };

    return (
        <>
            <Alert
                variant="warning"
                title="Bitte zuerst nachtragen"
                action={
                    <Button
                        onClick={() => {
                            const evening = instantOf(last.workOn, '17:00');
                            setTime(clock(Math.max(evening, last.at + 60_000)));
                            setIsNextDay(false);
                            setError('');
                            setIsOpen(true);
                        }}
                    >
                        Gehen nachtragen
                    </Button>
                }
            >
                {text}
            </Alert>
            <Dialog
                open={isOpen}
                onOpenChange={setIsOpen}
                title="Gehen nachtragen"
                description={`${dateLong(last.workOn)}, letzte Buchung ${BOOKING_KIND[last.kind]} um ${clock(last.at)}`}
                size="sm"
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setIsOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button onClick={() => void save()}>Nachtragen</Button>
                    </>
                }
            >
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void save();
                    }}
                >
                    <Field
                        label="Gegangen um"
                        error={error || undefined}
                        hint="Nachgetragene Buchungen sind als solche gekennzeichnet."
                    >
                        <Input
                            type="time"
                            value={time}
                            onChange={(e) => setTime(e.target.value)}
                        />
                    </Field>
                    <Checkbox
                        label="nach Mitternacht gegangen"
                        checked={isNextDay}
                        onChange={(e) => setIsNextDay(e.target.checked)}
                    />
                </form>
            </Dialog>
        </>
    );
}

function TodayList({ stamping }: { stamping: Stamping }) {
    const { view, status } = stamping;
    const heading = useId();
    if (!view || !status) {
        return null;
    }
    const legal = Math.round(view.result.legalBreakSeconds / 60);
    const pause = Math.round(view.result.stampedBreakSeconds / 60) + legal;

    return (
        <section aria-labelledby={heading}>
            <div className="mb-1.5 flex items-baseline justify-between gap-2">
                <h2 id={heading} className="font-semibold">
                    Buchungen heute
                </h2>
                {pause > 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Pause {duration(pause)}
                        {legal > 0
                            ? `, davon gesetzlich ${duration(legal)}`
                            : ''}
                    </p>
                ) : null}
            </div>
            <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                {view.today.length === 0 ? (
                    <li className="px-4 py-3 text-center text-muted-foreground">
                        Heute noch keine Buchung.
                    </li>
                ) : (
                    view.today.toReversed().map((booking) => (
                        <li
                            key={booking.id}
                            className="flex items-center gap-3 px-4 py-2.5"
                        >
                            <span className="min-w-12 font-semibold tabular-nums">
                                {clock(booking.at)}
                            </span>
                            <span className="min-w-0 flex-1">
                                {BOOKING_KIND[booking.kind]}
                                <small className="block text-xs text-muted-foreground">
                                    {status.booking_types.find(
                                        (t) => t.id === booking.typeId,
                                    )?.name ?? 'Arbeitszeit'}
                                    {booking.isBackdated
                                        ? ', nachgetragen'
                                        : ''}
                                </small>
                            </span>
                            <span
                                className={cn(
                                    'rounded-full px-2 py-0.5 text-xs whitespace-nowrap',
                                    booking.isSent
                                        ? 'bg-success-soft text-success'
                                        : 'bg-warning-soft text-warning',
                                )}
                            >
                                {booking.isSent
                                    ? '✓ übertragen'
                                    : '↻ nicht übertragen'}
                            </span>
                        </li>
                    ))
                )}
            </ul>
        </section>
    );
}

/** Steht in der Statuskarte, damit weder etwas verdeckt wird noch die Tasten verrutschen. */
function UndoButton({
    stamping,
    announce,
}: {
    stamping: Stamping;
    announce: (text: string) => void;
}) {
    const { undo } = stamping;
    if (!undo) {
        return null;
    }

    return (
        <button
            type="button"
            aria-label={`Rückgängig: ${BOOKING_KIND[undo.booking.kind]} ${clock(undo.booking.at)}`}
            onClick={() => {
                void stamping.undoLast();
                announce('Letzte Buchung zurückgenommen.');
                document.getElementById('inhalt')?.focus();
            }}
            className="ml-auto min-h-11 shrink-0 rounded-full border border-input px-4 text-sm font-semibold hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
            Rückgängig
        </button>
    );
}

/** Schnellaktion vom Startbildschirm: ein Tipp zum Bestätigen, damit ein Neuladen nie doppelt bucht. */
function QuickAction({
    view,
    book,
}: {
    view: NonNullable<Stamping['view']>['state'];
    book: (kind: BookingKind) => Promise<void>;
}) {
    const [action, setAction] = useState(() =>
        new URLSearchParams(location.search).get('aktion'),
    );
    const allowed: BookingKind[] =
        view === 'out'
            ? ['clock_in']
            : view === 'in'
              ? ['break_start', 'clock_out']
              : view === 'break'
                ? ['break_end', 'clock_out']
                : [];
    const kind = (ACTIONS[action ?? ''] ?? []).find((k) => allowed.includes(k));
    const close = (): void => {
        setAction(null);
        history.replaceState(null, '', '/stempeln');
    };

    return (
        <AlertDialog
            open={kind !== undefined}
            onOpenChange={(open) => (open ? undefined : close())}
            title={kind ? `${BOOKING_KIND[kind]} jetzt buchen?` : ''}
            confirmLabel={kind ? BOOKING_KIND[kind] : ''}
            tone="default"
            onConfirm={async () => {
                if (kind) {
                    await book(kind);
                }
                close();
            }}
        />
    );
}

function Notices({
    stamping,
    install,
}: {
    stamping: Stamping;
    install: Install;
}) {
    const { connection, rejected, foreign, status, clockOffsetSeconds } =
        stamping;
    const [confirmForeign, setConfirmForeign] = useState(false);

    return (
        <>
            {stamping.storageError ? (
                <Alert variant="destructive" announce>
                    Der Browser kann nicht auf diesem Gerät speichern, darum
                    wurde nicht gebucht. Bitte den privaten Modus beenden oder
                    Speicherplatz freigeben.
                </Alert>
            ) : null}
            {connection.state === 'offline' ? (
                <Alert variant="info">
                    Keine Verbindung. Buchungen bleiben auf diesem Gerät und
                    gehen später von selbst an EduKSX-Time.
                </Alert>
            ) : connection.state === 'error' ? (
                <Alert variant="warning">{connection.detail}</Alert>
            ) : status && !status.is_device_connected ? (
                <Alert
                    variant="info"
                    action={
                        <a
                            href={CONNECT}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Gerät verbinden
                        </a>
                    }
                >
                    Mit einem verbundenen Gerät stempeln Sie ohne erneute
                    Anmeldung.
                </Alert>
            ) : null}
            {Math.abs(clockOffsetSeconds) > CLOCK_NOTICE_SECONDS ? (
                <Alert variant="warning">
                    Die Uhr dieses Geräts geht{' '}
                    {Math.round(Math.abs(clockOffsetSeconds) / 60)} Minuten{' '}
                    {clockOffsetSeconds > 0 ? 'nach' : 'vor'}. Bitte die Zeit in
                    den Einstellungen automatisch stellen lassen.
                </Alert>
            ) : null}
            {rejected.map((entry) => (
                <Alert
                    key={entry.id}
                    variant="destructive"
                    title={`${entry.type === 'cancellation' ? 'Storno von ' : ''}${BOOKING_KIND[entry.booking_kind]} ${dateShort(dateOf(entry.booked_at))} ${clock(entry.booked_at)} wurde nicht übernommen`}
                    onDismiss={() => void stamping.dismiss([entry])}
                    dismissLabel="Hinweis schliessen"
                    action={
                        <a
                            href={`/korrekturen?tag=${dateOf(entry.booked_at)}`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Korrektur beantragen
                        </a>
                    }
                >
                    {entry.rejected}
                </Alert>
            ))}
            {foreign.length > 0 ? (
                <Alert
                    variant="warning"
                    action={
                        <Button
                            variant="outline"
                            onClick={() => setConfirmForeign(true)}
                        >
                            Verwerfen
                        </Button>
                    }
                >
                    Auf diesem Gerät warten {foreign.length} Buchungen eines
                    anderen Kontos. Sie gehen erst weg, wenn sich diese Person
                    hier wieder anmeldet.
                </Alert>
            ) : null}
            <AlertDialog
                open={confirmForeign}
                onOpenChange={setConfirmForeign}
                title="Buchungen des anderen Kontos verwerfen?"
                description="Sie sind noch nicht übertragen und lassen sich nicht wiederherstellen."
                confirmLabel="Verwerfen"
                onConfirm={() => stamping.dismiss(foreign)}
            />
            {install.hint ? (
                <Alert
                    variant="info"
                    onDismiss={install.hide}
                    dismissLabel="Hinweis schliessen"
                    action={
                        install.prompt ? (
                            <Button onClick={install.prompt}>
                                App installieren
                            </Button>
                        ) : undefined
                    }
                >
                    {install.prompt ? (
                        'EduKSX-Time als App auf dem Startbildschirm: ein Tipp zum Stempeln, auch ohne Verbindung.'
                    ) : (
                        <>
                            Als App installieren: in Safari auf{' '}
                            <strong>Teilen</strong> tippen, dann{' '}
                            <strong>«Zum Home-Bildschirm»</strong>.
                        </>
                    )}
                </Alert>
            ) : null}
        </>
    );
}

function NotConnected({ stamping }: { stamping: Stamping }) {
    const isOffline = stamping.connection.state === 'offline';

    return (
        <div className="flex flex-col items-center gap-4 py-10 text-center">
            <EduksxIcon name="time" size={64} />
            <h2 className="text-xl font-semibold">
                Willkommen bei EduKSX-Time
            </h2>
            <p className="max-w-sm text-muted-foreground">
                {isOffline
                    ? 'Zum ersten Mal braucht EduKSX-Time eine Verbindung. Bitte mit dem Internet verbinden und nochmals versuchen.'
                    : stamping.connection.state === 'error'
                      ? stamping.connection.detail
                      : 'Melden Sie sich einmal an und verbinden Sie dieses Gerät. Danach stempeln Sie mit einem Tipp, auch ohne Verbindung.'}
            </p>
            {stamping.waiting.length > 0 ? (
                <Alert variant="warning" className="text-left">
                    {stamping.waiting.length === 1
                        ? 'Eine Buchung wartet'
                        : `${stamping.waiting.length} Buchungen warten`}{' '}
                    auf diesem Gerät. Übertragen wird, sobald Sie sich anmelden.
                </Alert>
            ) : null}
            {stamping.connection.state === 'signed_out' ? (
                <a href={CONNECT} className={buttonClasses({ size: 'lg' })}>
                    Anmelden und verbinden
                </a>
            ) : (
                <Button size="lg" onClick={stamping.refresh}>
                    Nochmals versuchen
                </Button>
            )}
            <p className="text-sm">
                <a href="/hilfe" className="underline underline-offset-4">
                    Hilfe
                </a>
            </p>
        </div>
    );
}

function MorePage({
    stamping,
    reminders,
    install,
    info,
}: {
    stamping: Stamping;
    reminders: Reminders;
    install: Install;
    info: AppInfo;
}) {
    return (
        <>
            <LinkList
                title="Meine Arbeitszeit"
                links={[
                    ['/monat', 'Monat und Zeitsaldo'],
                    ['/korrekturen', 'Buchungen korrigieren'],
                    ['/jahr', 'Jahresarbeitszeit (Lehrpersonen)'],
                    ['/konto', 'Konto und verbundene Geräte'],
                ]}
            />
            <ReminderSettings reminders={reminders} />
            <section className="flex flex-col gap-2">
                <h2 className="font-semibold">App</h2>
                <p className="text-sm text-muted-foreground">
                    {stamping.status?.is_device_connected
                        ? 'Dieses Gerät ist verbunden. Trennen lässt es sich unter «Konto».'
                        : 'Dieses Gerät ist nicht verbunden.'}{' '}
                    {install.isInstalled
                        ? 'EduKSX-Time läuft als installierte App.'
                        : 'Installieren: im Menü des Browsers «App installieren» oder «Zum Startbildschirm» wählen (iPhone: Teilen, dann «Zum Home-Bildschirm»).'}
                </p>
                <div className="flex flex-wrap gap-2">
                    {!stamping.status?.is_device_connected ? (
                        <a
                            href={CONNECT}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Gerät verbinden
                        </a>
                    ) : null}
                    {install.prompt && !install.isInstalled ? (
                        <Button variant="outline" onClick={install.prompt}>
                            App installieren
                        </Button>
                    ) : null}
                </div>
            </section>
            <LinkList title="Informationen" links={FOOTER_LINKS} />
            <p className="text-sm text-muted-foreground">
                Version {info.version}
                {info.stage !== 'stabil'
                    ? ` (${info.stage}${info.build ? `, ${info.build}` : ''})`
                    : ''}
            </p>
        </>
    );
}

/** Hinweise zur Mittagspause (TIM-F-18): Einstellung bleibt auf dem Gerät. */
function ReminderSettings({ reminders }: { reminders: Reminders }) {
    const { settings, change, permission } = reminders;
    const heading = useId();

    return (
        <section aria-labelledby={heading} className="flex flex-col gap-3">
            <h2 id={heading} className="font-semibold">
                Hinweise zur Mittagspause
            </h2>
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
                    <p className="text-sm text-muted-foreground">
                        Das Ende zählt ab Ihrer gestempelten Pause. Hinweise
                        kommen, solange EduKSX-Time offen ist. Gebucht wird
                        nichts von selbst.
                    </p>
                    {permission === 'denied' ? (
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
        </section>
    );
}

function LinkList({
    title,
    links,
}: {
    title: string;
    links: readonly (readonly [string, string])[];
}) {
    const id = useId();

    return (
        <nav aria-labelledby={id}>
            <h2 id={id} className="mb-1.5 font-semibold">
                {title}
            </h2>
            <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                {links.map(([href, label]) => (
                    <li key={href}>
                        <a
                            href={href}
                            className={cn(
                                'flex min-h-11 items-center justify-between px-4 py-2 hover:bg-muted',
                                FOCUS_RING,
                            )}
                        >
                            {label}
                            <span aria-hidden="true">›</span>
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

function TabBar({ page }: { page: string }) {
    const tabs = [
        ['/stempeln#stempeln', 'Stempeln', Timer, page === 'stempeln'],
        ['/verlauf', 'Verlauf', History, false],
        ['/abwesenheiten', 'Abwesenheit', CalendarDays, false],
        ['/stempeln#mehr', 'Mehr', Menu, page === 'mehr'],
    ] as const;

    return (
        <nav
            aria-label="Hauptnavigation"
            className="fixed inset-x-0 bottom-0 z-20 flex justify-center border-t border-border bg-background pb-[env(safe-area-inset-bottom)]"
        >
            {tabs.map(([href, label, Icon, isCurrent]) => (
                <a
                    key={href}
                    href={href}
                    aria-current={isCurrent ? 'page' : undefined}
                    className={cn(
                        'flex max-w-36 flex-1 flex-col items-center gap-0.5 border-t-3 border-transparent pt-1.5 pb-2 text-xs font-medium text-muted-foreground aria-[current=page]:border-brand-orange aria-[current=page]:font-semibold aria-[current=page]:text-foreground',
                        FOCUS_RING,
                    )}
                >
                    <Icon className="size-6" aria-hidden />
                    {label}
                </a>
            ))}
        </nav>
    );
}

function useHash(): string {
    const [hash, setHash] = useState(() => location.hash);
    useEffect(() => {
        const update = (): void => {
            setHash(location.hash);
            window.scrollTo(0, 0);
            document.getElementById('inhalt')?.focus();
        };
        window.addEventListener('hashchange', update);

        return () => window.removeEventListener('hashchange', update);
    }, []);

    return hash;
}

function readType(): string | null {
    try {
        return localStorage.getItem(TYPE_KEY);
    } catch {
        return null;
    }
}

function writeType(id: string): void {
    try {
        localStorage.setItem(TYPE_KEY, id);
    } catch {
        // gesperrter Speicher: Die Wahl gilt nur bis zum Schliessen
    }
}
