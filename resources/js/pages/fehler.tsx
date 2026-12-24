import { buttonClasses } from '@eduksx/ui';
import InfoLayout from '@/layouts/info-layout';

const TEXTS: Record<number, [string, string]> = {
    403: [
        'Kein Zugriff',
        'Für diese Seite fehlt Ihnen das Recht, oder der Link ist abgelaufen. Brauchen Sie Zugriff, melden Sie sich bei der Schulverwaltung.',
    ],
    404: [
        'Seite nicht gefunden',
        'Diese Adresse gibt es nicht oder nicht mehr.',
    ],
    419: [
        'Seite abgelaufen',
        'Die Seite war zu lange offen. Bitte neu laden und nochmals versuchen.',
    ],
    429: ['Zu viele Anfragen', 'Bitte einen Moment warten und dann neu laden.'],
    503: [
        'Kurze Wartung',
        'EduKSX-Time ist gleich zurück. Stempeln geht in der App weiter, die Buchungen werden später übertragen.',
    ],
};

/** Fehlerseite im Rahmen der Anwendung; nennt weder Adresse noch technische Einzelheiten. */
export default function ErrorPage({ status }: { status: number }) {
    const [title, text] = TEXTS[status] ?? [
        'Das hat nicht geklappt',
        'Auf dem Server ist ein Fehler aufgetreten. Bitte später nochmals versuchen.',
    ];

    return (
        <InfoLayout title={title} lead={text}>
            <p className="flex flex-wrap gap-3">
                <a href="/stempeln" className={buttonClasses({})}>
                    Zur Stempeluhr
                </a>
                <a
                    href="/hilfe"
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Hilfe
                </a>
            </p>
            <p className="text-sm text-muted-foreground">Fehler {status}</p>
        </InfoLayout>
    );
}
