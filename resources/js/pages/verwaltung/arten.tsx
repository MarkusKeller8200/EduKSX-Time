import {
    Badge,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { FormDialog, Panel, Section } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import type { AbsenceType, BookingType } from '@/time/types';

type Props = { bookingTypes: BookingType[]; absenceTypes: AbsenceType[] };

const SYMBOLS: Record<string, string> = {
    work: 'Arbeitsplatz',
    home: 'Zuhause',
    external: 'Unterwegs',
    training: 'Weiterbildung',
};

/** Buchungsarten und Abwesenheitsarten (TIM-F-03, F-09). Benutzte Arten lassen sich ausblenden, nicht löschen. */
export default function Types({ bookingTypes, absenceTypes }: Props) {
    return (
        <AppLayout
            title="Arten"
            lead="Arten, die nicht mehr gebraucht werden, blenden Sie aus. Bisherige Einträge behalten sie."
        >
            <Section
                title="Buchungsarten"
                description="Wählbar vor dem Kommen. Die erste ist vorausgewählt."
                action={
                    <BookingTypeForm next={bookingTypes.length * 10 + 10} />
                }
            >
                <Panel>
                    <Table scrollLabel="Buchungsarten">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Zeichen</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {bookingTypes.map((type) => (
                                <TableRow key={type.id}>
                                    <TableCell>{type.name}</TableCell>
                                    <TableCell>
                                        {SYMBOLS[type.symbol] ?? type.symbol}
                                    </TableCell>
                                    <TableCell>
                                        <Active isActive={type.is_active} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <BookingTypeForm type={type} next={0} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>
            <Section
                title="Abwesenheitsarten"
                description="Wirkung und Bewilligung lassen sich ändern, solange noch niemand die Art benutzt hat."
                action={
                    <AbsenceTypeForm next={absenceTypes.length * 10 + 10} />
                }
            >
                <Panel>
                    <Table scrollLabel="Abwesenheitsarten">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Wirkung</TableHead>
                                <TableHead>Bewilligung</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {absenceTypes.map((type) => (
                                <TableRow key={type.id}>
                                    <TableCell>
                                        {type.name}
                                        {type.is_sensitive ? (
                                            <span className="block text-xs text-muted-foreground">
                                                besonders schützenswert
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        {type.counts_as_target
                                            ? 'zählt wie gearbeitet'
                                            : 'zählt nicht als Arbeit'}
                                        {type.reduces_vacation
                                            ? ', braucht Ferien auf'
                                            : ''}
                                    </TableCell>
                                    <TableCell>
                                        {type.needs_approval
                                            ? 'nötig'
                                            : 'gilt sofort'}
                                    </TableCell>
                                    <TableCell>
                                        <Active isActive={type.is_active} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <AbsenceTypeForm type={type} next={0} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </Panel>
            </Section>
        </AppLayout>
    );
}

const Active = ({ isActive }: { isActive: boolean }) => (
    <Badge variant={isActive ? 'success' : 'secondary'}>
        {isActive ? 'sichtbar' : 'ausgeblendet'}
    </Badge>
);

function BookingTypeForm({ type, next }: { type?: BookingType; next: number }) {
    const initial = {
        name: type?.name ?? '',
        symbol: type?.symbol ?? 'work',
        sort_order: String(type?.sort_order ?? next),
        is_active: type?.is_active ?? true,
    };
    const [data, setData] = useState(initial);

    return (
        <FormDialog
            label={type ? 'Ändern' : 'Neue Buchungsart'}
            ariaLabel={type ? `${type.name} ändern` : undefined}
            title={type ? `${type.name} ändern` : 'Neue Buchungsart'}
            variant={type ? 'ghost' : 'outline'}
            onOpen={() => setData(initial)}
            save={(action) => {
                const body = { ...data, sort_order: Number(data.sort_order) };

                return type
                    ? action.run('PUT', `org/booking-types/${type.id}`, {
                          body,
                          etag: etagOf(type),
                          done: 'Gespeichert',
                      })
                    : action.run('POST', 'org/booking-types', {
                          body,
                          done: 'Buchungsart erfasst',
                      });
            }}
        >
            {({ errors }) => (
                <>
                    <Field label="Name" required error={errors.name}>
                        <Input
                            maxLength={60}
                            value={data.name}
                            onChange={(e) =>
                                setData({ ...data, name: e.target.value })
                            }
                        />
                    </Field>
                    <Field label="Zeichen" error={errors.symbol}>
                        <NativeSelect
                            value={data.symbol}
                            onChange={(e) =>
                                setData({ ...data, symbol: e.target.value })
                            }
                        >
                            {Object.entries(SYMBOLS).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Reihenfolge"
                        hint="Kleine Zahl zuerst"
                        error={errors.sort_order}
                    >
                        <Input
                            type="number"
                            min={0}
                            max={999}
                            value={data.sort_order}
                            onChange={(e) =>
                                setData({ ...data, sort_order: e.target.value })
                            }
                        />
                    </Field>
                    <Checkbox
                        label="Beim Stempeln wählbar"
                        checked={data.is_active}
                        onChange={(e) =>
                            setData({ ...data, is_active: e.target.checked })
                        }
                    />
                </>
            )}
        </FormDialog>
    );
}

function AbsenceTypeForm({ type, next }: { type?: AbsenceType; next: number }) {
    const initial = {
        name: type?.name ?? '',
        sort_order: String(type?.sort_order ?? next),
        counts_as_target: type?.counts_as_target ?? true,
        reduces_vacation: type?.reduces_vacation ?? false,
        needs_approval: type?.needs_approval ?? true,
        is_sensitive: type?.is_sensitive ?? false,
        is_active: type?.is_active ?? true,
    };
    const [data, setData] = useState(initial);
    const box = (
        key: Exclude<keyof typeof initial, 'name' | 'sort_order'>,
        label: string,
        hint?: string,
    ) => (
        <Checkbox
            label={label}
            hint={hint}
            checked={data[key]}
            onChange={(e) => setData({ ...data, [key]: e.target.checked })}
        />
    );

    return (
        <FormDialog
            label={type ? 'Ändern' : 'Neue Abwesenheitsart'}
            ariaLabel={type ? `${type.name} ändern` : undefined}
            title={type ? `${type.name} ändern` : 'Neue Abwesenheitsart'}
            variant={type ? 'ghost' : 'outline'}
            onOpen={() => setData(initial)}
            save={(action) => {
                const body = { ...data, sort_order: Number(data.sort_order) };

                return type
                    ? action.run('PUT', `org/absence-types/${type.id}`, {
                          body,
                          etag: etagOf(type),
                          done: 'Gespeichert',
                      })
                    : action.run('POST', 'org/absence-types', {
                          body,
                          done: 'Abwesenheitsart erfasst',
                      });
            }}
        >
            {({ errors }) => (
                <>
                    <Field label="Name" required error={errors.name}>
                        <Input
                            maxLength={60}
                            value={data.name}
                            onChange={(e) =>
                                setData({ ...data, name: e.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label="Reihenfolge"
                        hint="Kleine Zahl zuerst"
                        error={errors.sort_order}
                    >
                        <Input
                            type="number"
                            min={0}
                            max={999}
                            value={data.sort_order}
                            onChange={(e) =>
                                setData({ ...data, sort_order: e.target.value })
                            }
                        />
                    </Field>
                    {box('counts_as_target', 'Zählt wie gearbeitet')}
                    {box('reduces_vacation', 'Braucht Ferientage auf')}
                    {box('needs_approval', 'Braucht eine Bewilligung')}
                    {box(
                        'is_sensitive',
                        'Besonders schützenswert',
                        'z. B. Krankheit: ohne Feld für Bemerkungen',
                    )}
                    {box('is_active', 'Wählbar')}
                </>
            )}
        </FormDialog>
    );
}
