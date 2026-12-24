import { InfoSection } from '@/layouts/info-layout';
import InfoLayout from '@/layouts/info-layout';
import { RELEASE_NOTES } from '@/lib/release-notes';

type Props = { current: { version: string; stage: string } };

export default function Versions({ current }: Props) {
    return (
        <InfoLayout
            title="Das ist neu"
            lead={`Hier läuft Version ${current.version}${current.stage !== 'stabil' ? ' zum Testen' : ''}.`}
        >
            {RELEASE_NOTES.map((note) => (
                <InfoSection
                    key={note.version}
                    id={`v${note.version}`}
                    title={`Version ${note.version}: ${note.title}`}
                >
                    <ul>
                        {note.points.map((point) => (
                            <li key={point}>{point}</li>
                        ))}
                    </ul>
                </InfoSection>
            ))}
            <InfoSection id="technik" title="Für technisch Interessierte">
                <p>
                    Alle Änderungen im Einzelnen stehen im{' '}
                    <a href="https://github.com/MarkusKeller8200/EduKSX-Time/blob/main/CHANGELOG.md">
                        Änderungsprotokoll
                    </a>
                    .
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
