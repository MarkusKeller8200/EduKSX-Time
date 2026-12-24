import {
    Alert,
    Badge,
    Button,
    Checkbox,
    CopyField,
    Field,
    Input,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { lazy, Suspense, useState } from 'react';
import { ConfirmButton, FormDialog, Panel, Section } from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { etagOf } from '@/lib/api';
import type { Workplace } from '@/time/types';

const WorkplaceMap = lazy(() => import('@/components/workplace-map'));

/** Arbeitsorte der Schule (TIM-F-19): Ort und Umkreis, auf der Karte oder mit Koordinaten. */
export default function Workplaces({
    workplaces,
}: {
    workplaces: Workplace[];
}) {
    return (
        <AppLayout
            title="Arbeitsorte"
            lead="Die Stempel-App erinnert Mitarbeitende hier ans Stempeln, wenn sie das einschalten. Ihr Standort bleibt auf ihrem Gerät, Sie sehen ihn nicht."
        >
            <Section title="Orte der Schule" action={<WorkplaceForm />}>
                <Panel>
                    {workplaces.length === 0 ? (
                        <p className="p-4 text-muted-foreground">
                            Noch kein Arbeitsort erfasst.
                        </p>
                    ) : (
                        <Table scrollLabel="Arbeitsorte">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Umkreis</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Aktion</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {workplaces.map((place) => (
                                    <TableRow key={place.id}>
                                        <TableCell>{place.name}</TableCell>
                                        <TableCell>
                                            {place.radius_meters} m
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    place.is_active
                                                        ? 'success'
                                                        : 'secondary'
                                                }
                                            >
                                                {place.is_active
                                                    ? 'aktiv'
                                                    : 'ausgeschaltet'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <WorkplaceForm place={place} />
                                            <ConfirmButton
                                                label="Löschen"
                                                ariaLabel={`${place.name} löschen`}
                                                title={`${place.name} löschen?`}
                                                description="Die Stempel-App erinnert dort nicht mehr. Buchungen bleiben."
                                                confirmLabel="Löschen"
                                                run={(action) =>
                                                    action.run(
                                                        'DELETE',
                                                        `org/workplaces/${place.id}`,
                                                        {
                                                            etag: etagOf(place),
                                                            done: 'Arbeitsort gelöscht',
                                                        },
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </Panel>
            </Section>
            <NfcTag />
        </AppLayout>
    );
}

/** Einfacher Tag (TI5): dieselbe Adresse für alle Eingänge, ohne Kennung von Ort oder Person. */
function NfcTag() {
    return (
        <Section
            title="NFC-Tag am Eingang"
            description="Wer das Handy an den Tag hält, öffnet die Stempel-App mit «Kommen» oder «Gehen» zum Bestätigen."
        >
            <div className="max-w-xl">
                <CopyField
                    label="Adresse für den Tag"
                    value={`${window.location.origin}/stempeln?aktion=tag`}
                />
            </div>
            <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
                <li>
                    Mit einer App zum Beschreiben von NFC-Tags diese Adresse als
                    «URL» speichern und den Tag danach gegen Überschreiben
                    sperren. Einfache Tags (z. B. NTAG213) genügen.
                </li>
                <li>
                    Der Tag beweist nicht, dass jemand vor Ort ist. Er speichert
                    nichts, und die Buchung sieht aus wie jede andere.
                </li>
                <li>
                    Beim ersten Mal öffnet das Handy den Browser: Dort einmal
                    anmelden und das Gerät verbinden.
                </li>
            </ul>
        </Section>
    );
}

function WorkplaceForm({ place }: { place?: Workplace }) {
    const initial = {
        name: place?.name ?? '',
        latitude: place ? String(place.latitude) : '',
        longitude: place ? String(place.longitude) : '',
        radius_meters: String(place?.radius_meters ?? 150),
        is_active: place?.is_active ?? true,
    };
    const [data, setData] = useState(initial);
    const [hasMap, setHasMap] = useState(false);
    const [locationError, setLocationError] = useState('');
    const latitude = Number(data.latitude);
    const longitude = Number(data.longitude);
    const point =
        data.latitude !== '' &&
        data.longitude !== '' &&
        Math.abs(latitude) <= 90 &&
        Math.abs(longitude) <= 180
            ? { latitude, longitude }
            : null;
    const setPoint = (at: { latitude: number; longitude: number }): void =>
        setData((current) => ({
            ...current,
            latitude: at.latitude.toFixed(6),
            longitude: at.longitude.toFixed(6),
        }));

    return (
        <FormDialog
            label={place ? 'Ändern' : 'Neuer Arbeitsort'}
            ariaLabel={place ? `${place.name} ändern` : undefined}
            title={place ? `${place.name} ändern` : 'Neuer Arbeitsort'}
            variant={place ? 'ghost' : 'outline'}
            onOpen={() => {
                setData(initial);
                setHasMap(false);
                setLocationError('');
            }}
            save={(action) => {
                const body = {
                    ...data,
                    latitude: data.latitude === '' ? null : latitude,
                    longitude: data.longitude === '' ? null : longitude,
                    radius_meters: Number(data.radius_meters),
                };

                return place
                    ? action.run('PUT', `org/workplaces/${place.id}`, {
                          body,
                          etag: etagOf(place),
                          done: 'Gespeichert',
                      })
                    : action.run('POST', 'org/workplaces', {
                          body,
                          done: 'Arbeitsort erfasst',
                      });
            }}
        >
            {({ errors }) => (
                <>
                    <Field
                        label="Name"
                        hint="Nur Orte der Schule, keine Privatadressen. Alle Mitarbeitenden erhalten die Liste."
                        required
                        error={errors.name}
                    >
                        <Input
                            maxLength={80}
                            value={data.name}
                            onChange={(e) =>
                                setData({ ...data, name: e.target.value })
                            }
                        />
                    </Field>
                    {hasMap ? (
                        <Suspense
                            fallback={<p role="status">Karte wird geladen …</p>}
                        >
                            <WorkplaceMap
                                point={point}
                                radius={Number(data.radius_meters) || 0}
                                onPick={setPoint}
                            />
                        </Suspense>
                    ) : (
                        <Alert
                            variant="info"
                            action={
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setHasMap(true)}
                                >
                                    Karte laden
                                </Button>
                            }
                        >
                            Die Karte kommt von swisstopo (Bund). Dabei sieht
                            swisstopo Ihre IP-Adresse und den Ausschnitt.
                        </Alert>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <Field
                            label="Breite"
                            hint="z. B. 47.376888"
                            required
                            error={errors.latitude}
                        >
                            <Input
                                type="number"
                                step="any"
                                min={-90}
                                max={90}
                                value={data.latitude}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        latitude: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label="Länge"
                            hint="z. B. 8.541694"
                            required
                            error={errors.longitude}
                        >
                            <Input
                                type="number"
                                step="any"
                                min={-180}
                                max={180}
                                value={data.longitude}
                                onChange={(e) =>
                                    setData({
                                        ...data,
                                        longitude: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </div>
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setLocationError('');
                                navigator.geolocation?.getCurrentPosition(
                                    ({ coords }) => setPoint(coords),
                                    () =>
                                        setLocationError(
                                            'Der Standort ist nicht verfügbar oder gesperrt.',
                                        ),
                                    {
                                        enableHighAccuracy: true,
                                        timeout: 20_000,
                                    },
                                );
                            }}
                        >
                            Meinen Standort einsetzen
                        </Button>
                        {locationError ? (
                            <p role="alert" className="mt-1 text-sm">
                                {locationError}
                            </p>
                        ) : null}
                    </div>
                    <Field
                        label="Umkreis in Metern"
                        hint="50 bis 1000. Ab 100 klappt es auch im Schulhaus zuverlässig."
                        error={errors.radius_meters}
                    >
                        <Input
                            type="number"
                            min={50}
                            max={1000}
                            value={data.radius_meters}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    radius_meters: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <Checkbox
                        label="Aktiv"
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
