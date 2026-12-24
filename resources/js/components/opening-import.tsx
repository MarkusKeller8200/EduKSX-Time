import {
    Alert,
    Badge,
    Button,
    Dialog,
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
import { ActionError, useAction } from '@/components/action-provider';
import { api } from '@/lib/api';
import { balance, dateNumeric, days } from '@/time/format';

type Row = {
    line: number;
    email: string;
    name: string | null;
    effective_on: string | null;
    minutes: number | null;
    entitlement_days: number | null;
    carried_over_days: number | null;
    replaces_entitlement: boolean;
    errors: string[];
};
type Result = { rows: Row[]; saved_count: number };

const TEMPLATE =
    'E-Mail;Stichtag;Saldo;Ferienanspruch;Ferienvortrag\r\nlea.muster@schule.example;01.01.2027;12:30;25;2.5\r\n';
const TEMPLATE_URL = `data:text/csv;charset=utf-8,${encodeURIComponent(`\uFEFF${TEMPLATE}`)}`;

/** Excel speichert CSV je nach Einstellung als UTF-8 oder im alten Zeichensatz von Windows. */
async function readText(file: File): Promise<string> {
    const bytes = await file.arrayBuffer();
    try {
        return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    } catch {
        return new TextDecoder('windows-1252').decode(bytes);
    }
}

/** Saldo und Ferien aus der bisherigen Zeiterfassung übernehmen (TI6): Datei wählen, prüfen, speichern. */
export default function OpeningImport() {
    const action = useAction();
    const [isOpen, setIsOpen] = useState(false);
    const [csv, setCsv] = useState('');
    const [rows, setRows] = useState<Row[]>([]);
    const [error, setError] = useState('');
    const wrong = rows.filter((row) => row.errors.length > 0).length;

    const open = (): void => {
        action.reset();
        setCsv('');
        setRows([]);
        setError('');
        setIsOpen(true);
    };
    const check = async (file: File | undefined): Promise<void> => {
        setRows([]);
        setError('');
        if (!file) {
            return;
        }
        if (file.size > 200_000) {
            setError('Die Datei ist zu gross. Bitte aufteilen.');

            return;
        }
        const text = await readText(file);
        const result = await api<Result>('POST', 'org/opening-imports', {
            csv: text,
            is_confirmed: false,
        });
        if (result.ok && result.data) {
            setCsv(text);
            setRows(result.data.rows);
        } else {
            setError(result.errors.csv ?? result.detail);
        }
    };
    const save = async (): Promise<void> => {
        const result = await action.run<Result>('POST', 'org/opening-imports', {
            body: { csv, is_confirmed: true },
            done: `Übernommen, Personen: ${rows.length}`,
        });
        if (result) {
            setIsOpen(false);
        }
    };

    return (
        <>
            <Button variant="outline" onClick={open}>
                Saldo und Ferien übernehmen
            </Button>
            <Dialog
                open={isOpen}
                onOpenChange={setIsOpen}
                title="Saldo und Ferien übernehmen"
                description="Werte aus der bisherigen Zeiterfassung zum Stichtag, eine Zeile je Person. Zuerst sehen Sie eine Vorschau. Die Datei wird nicht aufbewahrt."
                size="lg"
            >
                <div className="flex flex-col gap-4">
                    <a
                        href={TEMPLATE_URL}
                        download="eduksx-time-saldo-und-ferien.csv"
                        className="w-fit underline underline-offset-4"
                    >
                        Vorlage herunterladen
                    </a>
                    <Field
                        label="CSV-Datei"
                        hint="Saldo als 12:30 oder -3.5 Stunden, Ferien in Tagen."
                        error={error || undefined}
                    >
                        <Input
                            type="file"
                            accept=".csv,text/csv"
                            onChange={(e) => void check(e.target.files?.[0])}
                        />
                    </Field>
                    {rows.length > 0 ? (
                        <>
                            <Alert
                                variant={wrong > 0 ? 'warning' : 'success'}
                                announce
                            >
                                {wrong > 0
                                    ? `Zeilen mit Fehlern: ${wrong} von ${rows.length}. Bitte die Datei korrigieren und nochmals wählen. Es ist nichts gespeichert.`
                                    : `Keine Fehler, Personen: ${rows.length}. Noch ist nichts gespeichert.`}
                            </Alert>
                            <Preview rows={rows} />
                            <ActionError action={action} />
                            <Button
                                className="w-fit"
                                disabled={wrong > 0}
                                loading={action.isBusy}
                                onClick={() => void save()}
                            >
                                Übernehmen
                            </Button>
                        </>
                    ) : null}
                </div>
            </Dialog>
        </>
    );
}

function Preview({ rows }: { rows: Row[] }) {
    return (
        <div className="max-h-80 overflow-auto rounded-lg border border-border">
            <Table scrollLabel="Vorschau">
                <TableHeader>
                    <TableRow>
                        <TableHead>Zeile</TableHead>
                        <TableHead>Person</TableHead>
                        <TableHead>Stichtag</TableHead>
                        <TableHead numeric>Saldo</TableHead>
                        <TableHead numeric>Ferien</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => (
                        <TableRow key={row.line}>
                            <TableCell>{row.line}</TableCell>
                            <TableCell>
                                {row.name ?? row.email}
                                {row.errors.map((text) => (
                                    <span
                                        key={text}
                                        className="block text-sm text-destructive"
                                    >
                                        {text}
                                    </span>
                                ))}
                                {row.replaces_entitlement ? (
                                    <Badge variant="warning">
                                        ersetzt das Ferienguthaben
                                    </Badge>
                                ) : null}
                            </TableCell>
                            <TableCell>
                                {row.effective_on
                                    ? dateNumeric(row.effective_on)
                                    : '–'}
                            </TableCell>
                            <TableCell numeric>
                                {row.minutes === null
                                    ? '–'
                                    : balance(row.minutes)}
                            </TableCell>
                            <TableCell numeric>
                                {row.entitlement_days === null
                                    ? '–'
                                    : days(row.entitlement_days)}
                                {row.carried_over_days ? (
                                    <span className="block text-xs text-muted-foreground">
                                        dazu {days(row.carried_over_days)}
                                    </span>
                                ) : null}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
