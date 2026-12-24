import {
    AlertDialog,
    Badge,
    Button,
    cn,
    Dialog,
    Field,
    Input,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import type { BadgeVariant, ButtonVariant } from '@eduksx/ui';
import { useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { ActionError, useAction } from '@/components/action-provider';
import type { Action } from '@/components/action-provider';
import { duration, parseDuration } from '@/time/format';

/** Abschnitt einer Seite mit Titel, Erklärung und Knopf rechts. */
export function Section({
    title,
    description,
    action,
    children,
}: {
    title: ReactNode;
    description?: ReactNode;
    action?: ReactNode;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col gap-3">
            <div className="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id={id} className="text-lg font-semibold">
                        {title}
                    </h2>
                    {description ? (
                        <p className="max-w-prose text-sm text-muted-foreground">
                            {description}
                        </p>
                    ) : null}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

export function StatusBadge({
    status,
}: {
    status: { text: string; variant: BadgeVariant };
}) {
    return <Badge variant={status.variant}>{status.text}</Badge>;
}

/** Kennzahlen nebeneinander, als Liste von Begriff und Wert lesbar. */
export function Figures({
    items,
}: {
    items: { label: string; value: ReactNode; hint?: ReactNode }[];
}) {
    return (
        <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
            {items.map(({ label, value, hint }) => (
                <div
                    key={label}
                    className="rounded-lg border border-border bg-card p-3"
                >
                    <dt className="text-sm text-muted-foreground">{label}</dt>
                    <dd className="text-xl font-semibold tabular-nums">
                        {value}
                        {hint ? (
                            <span className="block text-xs font-normal text-muted-foreground">
                                {hint}
                            </span>
                        ) : null}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

export function Panel({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'min-w-0 rounded-lg border border-border bg-card',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function EmptyRow({
    columns,
    children,
}: {
    columns: number;
    children: ReactNode;
}) {
    return (
        <TableRow>
            <TableCell
                colSpan={columns}
                className="py-6 text-center text-muted-foreground"
            >
                {children}
            </TableCell>
        </TableRow>
    );
}

/**
 * Knopf, der ein Formular im Dialog öffnet. `save` liefert true, wenn gespeichert ist; dann schliesst der Dialog.
 */
export function FormDialog({
    label,
    title,
    description,
    variant = 'default',
    size = 'sm',
    submitLabel = 'Speichern',
    onOpen,
    save,
    children,
    ariaLabel,
}: {
    label: ReactNode;
    title: string;
    description?: ReactNode;
    variant?: ButtonVariant;
    size?: 'sm' | 'default';
    submitLabel?: string;
    /** Felder auf den Ausgangsstand setzen */
    onOpen?: () => void;
    save: (action: Action) => Promise<unknown>;
    children: (action: Action) => ReactNode;
    ariaLabel?: string;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const action = useAction();
    const formId = useId();
    const submit = async (event: FormEvent): Promise<void> => {
        event.preventDefault();
        if (!action.isBusy && (await save(action))) {
            setIsOpen(false);
        }
    };

    return (
        <>
            <Button
                variant={variant}
                size={size}
                aria-label={ariaLabel}
                onClick={() => {
                    onOpen?.();
                    action.reset();
                    setIsOpen(true);
                }}
            >
                {label}
            </Button>
            <Dialog
                open={isOpen}
                onOpenChange={setIsOpen}
                title={title}
                description={description}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setIsOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            type="submit"
                            form={formId}
                            loading={action.isBusy}
                        >
                            {submitLabel}
                        </Button>
                    </>
                }
            >
                <form
                    id={formId}
                    noValidate
                    onSubmit={(event) => void submit(event)}
                    className="flex flex-col gap-4"
                >
                    <ActionError action={action} />
                    {children(action)}
                </form>
            </Dialog>
        </>
    );
}

/** Knopf mit Rückfrage für Schritte, die etwas wegnehmen oder abschliessen. */
export function ConfirmButton({
    label,
    title,
    description,
    confirmLabel,
    tone = 'destructive',
    variant = 'outline',
    size = 'sm',
    run,
    ariaLabel,
}: {
    label: ReactNode;
    title: string;
    description?: ReactNode;
    confirmLabel: string;
    tone?: 'destructive' | 'default';
    variant?: ButtonVariant;
    size?: 'sm' | 'default';
    run: (action: Action) => Promise<unknown>;
    ariaLabel?: string;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const action = useAction();

    return (
        <>
            <Button
                variant={variant}
                size={size}
                aria-label={ariaLabel}
                onClick={() => {
                    action.reset();
                    setIsOpen(true);
                }}
            >
                {label}
            </Button>
            <AlertDialog
                open={isOpen}
                onOpenChange={setIsOpen}
                title={title}
                description={description}
                confirmLabel={confirmLabel}
                tone={tone}
                onConfirm={async () => {
                    // Bei einem Fehler bleibt der Dialog offen und nennt den Grund
                    if (!(await run(action))) {
                        throw new Error('nicht gespeichert');
                    }
                    setIsOpen(false);
                }}
            >
                <ActionError action={action} />
            </AlertDialog>
        </>
    );
}

/** Eingabe einer Dauer als «8:24» oder «8.4»; meldet Minuten oder null. */
export function DurationField({
    label,
    hint,
    error,
    value,
    onChange,
    required,
}: {
    label: ReactNode;
    hint?: ReactNode;
    error?: string;
    value: number | null;
    onChange: (minutes: number | null) => void;
    required?: boolean;
}) {
    const [text, setText] = useState(value === null ? '' : duration(value));
    const isUnreadable = text.trim() !== '' && parseDuration(text) === null;

    return (
        <Field
            label={label}
            hint={hint ?? 'Stunden und Minuten, z. B. 8:24'}
            error={isUnreadable ? 'Bitte als 8:24 oder 8.4 eingeben.' : error}
            required={required}
        >
            <Input
                value={text}
                inputMode="text"
                autoComplete="off"
                onChange={(e) => {
                    setText(e.target.value);
                    onChange(parseDuration(e.target.value));
                }}
                onBlur={() => {
                    const minutes = parseDuration(text);
                    if (minutes !== null) {
                        setText(duration(minutes));
                    }
                }}
            />
        </Field>
    );
}
