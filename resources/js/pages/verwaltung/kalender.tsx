import { router } from '@inertiajs/react';
import {
    Button,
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
import { ActionError, useAction } from '@/components/action-provider';
import { ConfirmButton, EmptyRow, FormDialog, Panel } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import { period } from '@/time/format';

type CalendarDay = {
    id: string;
    starts_on: string;
    ends_on: string;
    name: string;
    kind: 'public_holiday' | 'day_off' | 'school_holiday';
    target_percent: number;
    lock_version: number;
};

const KIND: Record<CalendarDay['kind'], string> = {
    public_holiday: 'Feiertag',
    day_off: 'Freier Tag',
    school_holiday: 'Schulferien',
};

function HolidayImport({ year }: { year: number }) {
    const holidays = useAction();

    return (
        <>
            <Button
                variant="outline"
                loading={holidays.isBusy}
                onClick={() =>
                    void holidays.run('POST', 'org/calendar-days/import', {
                        body: { year },
                        done: `Feiertage ${year} sind eingetragen`,
                    })
                }
            >
                Feiertage {year} eintragen
            </Button>
            <ActionError action={holidays} />
        </>
    );
}

/** Feiertage, freie Tage und Schulferien (TIM-F-10). */
export default function CalendarPage({
    year,
    days,
}: {
    year: number;
    days: CalendarDay[];
}) {
    return (
        <AppLayout
            title="Feiertage und Schulferien"
            lead="Feiertage und freie Tage kürzen das Soll aller. Schulferien gelten nur für Arbeitsmodelle mit «In den Schulferien frei»."
            actions={
                <>
                    <HolidayImport year={year} />
                    <DayForm year={year} />
                </>
            }
        >
            <div className="flex items-center gap-3">
                <Button
                    variant="outline"
                    aria-label={`Jahr ${year - 1}`}
                    onClick={() =>
                        router.get('/verwaltung/kalender', { jahr: year - 1 })
                    }
                >
                    ‹ {year - 1}
                </Button>
                <h2 className="text-lg font-semibold">{year}</h2>
                <Button
                    variant="outline"
                    aria-label={`Jahr ${year + 1}`}
                    onClick={() =>
                        router.get('/verwaltung/kalender', { jahr: year + 1 })
                    }
                >
                    {year + 1} ›
                </Button>
            </div>
            <Panel>
                <Table scrollLabel={`Kalender ${year}`}>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Datum</TableHead>
                            <TableHead>Name</TableHead>
                            <TableHead>Art</TableHead>
                            <TableHead numeric>Arbeitszeit</TableHead>
                            <TableHead>
                                <span className="sr-only">Aktion</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {days.length === 0 ? (
                            <EmptyRow columns={5}>
                                Noch keine Einträge für {year}.
                            </EmptyRow>
                        ) : (
                            days.map((day) => (
                                <TableRow key={day.id}>
                                    <TableCell className="whitespace-nowrap">
                                        {period(day.starts_on, day.ends_on)}
                                    </TableCell>
                                    <TableCell>{day.name}</TableCell>
                                    <TableCell>{KIND[day.kind]}</TableCell>
                                    <TableCell numeric>
                                        {day.target_percent} %
                                    </TableCell>
                                    <TableCell className="text-right whitespace-nowrap">
                                        <DayForm year={year} day={day} />
                                        <ConfirmButton
                                            label="Löschen"
                                            variant="ghost"
                                            ariaLabel={`${day.name} löschen`}
                                            title={`${day.name} löschen?`}
                                            description="Der Tag zählt danach wieder als normaler Arbeitstag."
                                            confirmLabel="Löschen"
                                            run={(action) =>
                                                action.run(
                                                    'DELETE',
                                                    `org/calendar-days/${day.id}`,
                                                    {
                                                        etag: etagOf(day),
                                                        done: 'Eintrag gelöscht',
                                                    },
                                                )
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </Panel>
        </AppLayout>
    );
}

function DayForm({ year, day }: { year: number; day?: CalendarDay }) {
    const initial = {
        starts_on: day?.starts_on ?? `${year}-01-01`,
        ends_on: day?.ends_on ?? `${year}-01-01`,
        name: day?.name ?? '',
        kind: day?.kind ?? ('day_off' as CalendarDay['kind']),
        target_percent: String(day?.target_percent ?? 0),
    };
    const [data, setData] = useState(initial);

    return (
        <FormDialog
            label={day ? 'Ändern' : 'Eintrag hinzufügen'}
            ariaLabel={day ? `${day.name} ändern` : undefined}
            title={day ? `${day.name} ändern` : 'Eintrag hinzufügen'}
            variant={day ? 'ghost' : 'default'}
            size={day ? 'sm' : 'default'}
            onOpen={() => setData(initial)}
            save={(action) => {
                const body = {
                    ...data,
                    target_percent: Number(data.target_percent),
                };

                return day
                    ? action.run('PUT', `org/calendar-days/${day.id}`, {
                          body,
                          etag: etagOf(day),
                          done: 'Gespeichert',
                      })
                    : action.run('POST', 'org/calendar-days', {
                          body,
                          done: 'Eintrag erfasst',
                      });
            }}
        >
            {({ errors }) => (
                <>
                    <Field label="Art" error={errors.kind}>
                        <NativeSelect
                            value={data.kind}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    kind: e.target.value as CalendarDay['kind'],
                                })
                            }
                        >
                            {Object.entries(KIND).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Name" required error={errors.name}>
                        <Input
                            maxLength={80}
                            value={data.name}
                            onChange={(e) =>
                                setData({ ...data, name: e.target.value })
                            }
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Von" required error={errors.starts_on}>
                            <Input
                                type="date"
                                value={data.starts_on}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        starts_on: e.target.value,
                                        ends_on:
                                            data.ends_on < e.target.value ||
                                            data.ends_on === data.starts_on
                                                ? e.target.value
                                                : data.ends_on,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Bis" required error={errors.ends_on}>
                            <Input
                                type="date"
                                min={data.starts_on}
                                value={data.ends_on}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        ends_on: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    <Field
                        label="Arbeitszeit in Prozent"
                        hint="0 = ganzer Tag frei, 50 = halber Tag Arbeit"
                        error={errors.target_percent}
                    >
                        <Input
                            type="number"
                            min={0}
                            max={100}
                            value={data.target_percent}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    target_percent: e.target.value,
                                })
                            }
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}
