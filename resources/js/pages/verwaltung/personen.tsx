import { Link } from '@inertiajs/react';
import {
    Badge,
    Checkbox,
    Field,
    Input,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { EmptyRow, Panel } from '@/components/kit';
import OpeningImport from '@/components/opening-import';
import AppLayout from '@/layouts/app-layout';
import type { Schedule } from '@/time/types';

type Person = {
    id: string;
    name: string;
    is_active: boolean;
    schedule: Schedule | null;
    supervisor_name: string | null;
};

/** Personen mit Arbeitsmodell und vorgesetzter Person; fehlende Angaben fallen auf. */
export default function People({ people }: { people: Person[] }) {
    const [search, setSearch] = useState('');
    const [isAll, setIsAll] = useState(false);
    const rows = people.filter(
        (p) =>
            (isAll || p.is_active) &&
            p.name
                .toLocaleLowerCase('de-CH')
                .includes(search.trim().toLocaleLowerCase('de-CH')),
    );

    return (
        <AppLayout
            title="Personen"
            lead="Arbeitsmodell, vorgesetzte Person, Ferienanspruch und Vorträge. Konten legt die Administration an."
            actions={<OpeningImport />}
        >
            <div className="flex flex-wrap items-end gap-4">
                <div className="w-full max-w-64">
                    <Field label="Name suchen">
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </Field>
                </div>
                <Checkbox
                    label="Auch gesperrte Konten"
                    checked={isAll}
                    onChange={(e) => setIsAll(e.target.checked)}
                />
            </div>
            <Panel>
                <Table scrollLabel="Personen">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead numeric>Pensum</TableHead>
                            <TableHead>Gruppe</TableHead>
                            <TableHead>Vorgesetzt</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.length === 0 ? (
                            <EmptyRow columns={4}>Niemand gefunden.</EmptyRow>
                        ) : (
                            rows.map((person) => (
                                <TableRow key={person.id}>
                                    <TableCell>
                                        <Link
                                            href={`/verwaltung/personen/${person.id}`}
                                            className="font-medium underline underline-offset-4"
                                        >
                                            {person.name}
                                        </Link>
                                        {!person.is_active ? (
                                            <Badge
                                                variant="secondary"
                                                className="ml-2"
                                            >
                                                gesperrt
                                            </Badge>
                                        ) : null}
                                    </TableCell>
                                    <TableCell numeric>
                                        {person.schedule ? (
                                            `${person.schedule.workload_percent} %`
                                        ) : (
                                            <Badge variant="warning">
                                                fehlt
                                            </Badge>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {person.schedule
                                            ? person.schedule
                                                  .employment_group ===
                                              'teacher'
                                                ? 'Lehrperson'
                                                : 'Verwaltung, Betreuung'
                                            : '–'}
                                    </TableCell>
                                    <TableCell>
                                        {person.supervisor_name ?? (
                                            <Badge variant="warning">
                                                fehlt
                                            </Badge>
                                        )}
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
