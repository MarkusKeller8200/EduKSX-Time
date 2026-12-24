/** «Das ist neu» in Einfacher Sprache (KONZEPT-MODULVORLAGE W1), neueste Version zuerst. Ergänzen bei jedem Release. */
export type ReleaseNote = { version: string; title: string; points: string[] };

export const RELEASE_NOTES: ReleaseNote[] = [
    {
        version: '0.1.0',
        title: 'Die erste Version',
        points: [
            'Sie stempeln mit einem Tipp: Kommen, Pause, Gehen.',
            'Das geht auch ohne Internet. EduKSX-Time sendet die Buchungen später.',
            'Sie melden sich mit einem Passkey an: mit PIN, Finger oder Gesicht statt mit einem Passwort.',
            'Sie sehen, wie lange Sie heute gearbeitet haben und wann Ihr Soll erreicht ist.',
            'Vergessen zu gehen? Sie tragen die Zeit nach.',
            'Falsch gestempelt? Sie beantragen eine Korrektur.',
            'Ferien, Krankheit und andere Abwesenheiten erfassen Sie selbst.',
            'Am Ende des Monats reichen Sie den Monat ein. Ihre vorgesetzte Person visiert ihn.',
            'Auf Wunsch erinnert Sie die App an die Mittagspause und am Arbeitsort ans Stempeln. Ihr Standort bleibt auf Ihrem Gerät.',
            'Oben rechts wählen Sie, ob die Seite hell oder dunkel ist.',
            'Lehrpersonen erfassen ihre Jahresarbeitszeit in vier Bereichen.',
        ],
    },
];
