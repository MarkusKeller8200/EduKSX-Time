import { Alert } from '@eduksx/ui';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Props = {
    imprint: Record<
        'operator' | 'address' | 'contact' | 'privacy_contact',
        string | null
    >;
};

/** Impressum (W8): Angaben aus der Administration, nie fest im Code. */
export default function Imprint({ imprint }: Props) {
    const rows = [
        ['Betreiberin', imprint.operator],
        ['Anschrift', imprint.address],
        ['Kontakt', imprint.contact],
        ['Kontakt für den Datenschutz', imprint.privacy_contact],
    ].filter((row): row is [string, string] => Boolean(row[1]));

    return (
        <InfoLayout title="Impressum" lead="Wer diese Anwendung betreibt.">
            {rows.length === 0 ? (
                <Alert variant="warning">
                    Die Angaben zur Betreiberin fehlen noch. Die Administration
                    trägt sie unter «System» ein.
                </Alert>
            ) : (
                <dl className="flex max-w-prose flex-col gap-3">
                    {rows.map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="whitespace-pre-line">{value}</dd>
                        </div>
                    ))}
                </dl>
            )}
            <InfoSection id="entwicklung" title="Entwicklung">
                <p>
                    EduKSX-Time gehört zu EduKSX, freier Software für Schulen.
                    Fehler und Wünsche bitte über «Fehler melden» in der
                    Fusszeile, ohne Namen und ohne Personendaten.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
