import { Checkbox, Field, Input, NativeSelect } from '@eduksx/ui';
import { useState } from 'react';
import { DurationField, FormDialog } from '@/components/kit';
import { etagOf } from '@/lib/api';
import { WEEKDAYS } from '@/time/format';
import type { Schedule } from '@/time/types';

/** Arbeitsmodell erfassen oder ändern (TIM-F-04): Pensum, Arbeitstage, Soll je Tag, Schulferien. */
export default function ScheduleForm({
    userId,
    today,
    schedule,
}: {
    userId: string;
    today: string;
    /** Bestehendes Modell ändern; ohne: neues ab einem Datum */
    schedule?: Schedule;
}) {
    const initial = {
        valid_from: schedule?.valid_from ?? today,
        valid_until: schedule?.valid_until ?? '',
        employment_group: schedule?.employment_group ?? 'staff',
        workload_percent: String(schedule?.workload_percent ?? 100),
        job_title: schedule?.job_title ?? '',
        workdays: schedule?.workdays ?? [1, 2, 3, 4, 5],
        daily_target_minutes: schedule?.daily_target_minutes ?? null,
        is_off_in_school_holidays: schedule?.is_off_in_school_holidays ?? false,
        staffing_release_id: schedule?.staffing_release_id ?? null,
    };
    const [data, setData] = useState(initial);
    const isTeacher = data.employment_group === 'teacher';

    return (
        <FormDialog
            label={schedule ? 'Ändern' : 'Neues Arbeitsmodell'}
            ariaLabel={
                schedule
                    ? `Arbeitsmodell ab ${schedule.valid_from} ändern`
                    : undefined
            }
            title={schedule ? 'Arbeitsmodell ändern' : 'Neues Arbeitsmodell'}
            description={
                schedule
                    ? 'Nur für Tippfehler. Ändert sich das Pensum, bitte ein neues Modell ab dem Stichtag erfassen.'
                    : 'Das bisherige Modell endet am Tag davor.'
            }
            variant={schedule ? 'ghost' : 'outline'}
            onOpen={() => setData(initial)}
            save={(action) => {
                const body = {
                    ...data,
                    user_id: userId,
                    valid_until: data.valid_until || null,
                    workload_percent: Number(
                        data.workload_percent.replace(',', '.'),
                    ),
                    job_title: data.job_title.trim() || null,
                    workdays: isTeacher ? [] : data.workdays,
                    daily_target_minutes: isTeacher
                        ? null
                        : data.daily_target_minutes,
                };

                return schedule
                    ? action.run('PUT', `org/work-schedules/${schedule.id}`, {
                          body,
                          etag: etagOf(schedule),
                          done: 'Arbeitsmodell geändert',
                      })
                    : action.run('POST', 'org/work-schedules', {
                          body,
                          done: 'Arbeitsmodell erfasst',
                      });
            }}
        >
            {({ errors }) => (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Gültig ab"
                            required
                            error={errors.valid_from}
                        >
                            <Input
                                type="date"
                                value={data.valid_from}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        valid_from: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Gültig bis"
                            hint="Leer: unbefristet"
                            error={errors.valid_until}
                        >
                            <Input
                                type="date"
                                value={data.valid_until}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        valid_until: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Gruppe" error={errors.employment_group}>
                        <NativeSelect
                            value={data.employment_group}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    employment_group: e.target
                                        .value as Schedule['employment_group'],
                                })
                            }
                        >
                            <option value="staff">
                                Verwaltung, Betreuung, Assistenz
                            </option>
                            <option value="teacher">
                                Lehrperson (Jahresarbeitszeit)
                            </option>
                        </NativeSelect>
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Pensum in Prozent"
                            required
                            error={errors.workload_percent}
                        >
                            <Input
                                inputMode="decimal"
                                value={data.workload_percent}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        workload_percent: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Funktion" error={errors.job_title}>
                            <Input
                                maxLength={80}
                                value={data.job_title}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        job_title: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    {!isTeacher ? (
                        <>
                            <fieldset>
                                <legend className="mb-1.5 text-sm font-medium">
                                    Arbeitstage
                                </legend>
                                <div className="flex flex-wrap gap-x-4 gap-y-2">
                                    {WEEKDAYS.map((label, i) => (
                                        <Checkbox
                                            key={label}
                                            label={label}
                                            checked={data.workdays.includes(
                                                i + 1,
                                            )}
                                            onChange={(e) =>
                                                setData({
                                                    ...data,
                                                    workdays: e.target.checked
                                                        ? [
                                                              ...data.workdays,
                                                              i + 1,
                                                          ].sort(
                                                              (a, b) => a - b,
                                                          )
                                                        : data.workdays.filter(
                                                              (d) =>
                                                                  d !== i + 1,
                                                          ),
                                                })
                                            }
                                        />
                                    ))}
                                </div>
                                {errors.workdays ? (
                                    <p className="text-sm text-destructive">
                                        {errors.workdays}
                                    </p>
                                ) : null}
                            </fieldset>
                            <DurationField
                                label="Soll je Arbeitstag"
                                hint="Leer: Pensum gleichmässig auf die Arbeitstage verteilt"
                                error={errors.daily_target_minutes}
                                value={data.daily_target_minutes}
                                onChange={(minutes) =>
                                    setData({
                                        ...data,
                                        daily_target_minutes: minutes,
                                    })
                                }
                            />
                            <Checkbox
                                label="In den Schulferien frei"
                                hint="z. B. Betreuung oder Assistenz mit Jahresstunden"
                                checked={data.is_off_in_school_holidays}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        is_off_in_school_holidays:
                                            e.target.checked,
                                    })
                                }
                            />
                        </>
                    ) : null}
                </>
            )}
        </FormDialog>
    );
}
