import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/** Nutzungsbedingungen und Lizenzen (W7, W10). */
export default function Legal() {
    return (
        <InfoLayout
            title="Rechtliches"
            lead="Nutzung, Lizenz der Software und Lizenz der Daten."
        >
            <InfoSection id="nutzung" title="Nutzung">
                <ul>
                    <li>
                        EduKSX-Time ist für die Mitarbeitenden der Schule. Das
                        Konto gilt nur für Sie selbst; bitte stempeln Sie nie
                        für andere.
                    </li>
                    <li>
                        Verbinden Sie nur eigene Geräte und trennen Sie ein
                        verlorenes sofort unter <a href="/konto">Konto</a>.
                    </li>
                    <li>
                        Die Software gibt es ohne Gewähr. Massgebend für die
                        Arbeitszeit ist das Personalrecht der Schule.
                    </li>
                </ul>
            </InfoSection>
            <InfoSection id="software" title="Software">
                <p>
                    EduKSX-Time ist freie Software unter der GNU Affero General
                    Public License, Version 3 oder neuer (AGPL-3.0). Der
                    Quellcode der laufenden Version ist in der Fusszeile
                    verlinkt. Bausteine anderer und ihre Lizenzen stehen im{' '}
                    <a href="https://github.com/MarkusKeller8200/EduKSX-Time/blob/main/docs/LIZENZEN.md">
                        Lizenzverzeichnis
                    </a>
                    .
                </p>
            </InfoSection>
            <InfoSection id="daten" title="Daten">
                <p>
                    Die Daten in EduKSX-Time sind Personendaten. Sie sind nicht
                    zur Weiternutzung freigegeben, auch nicht in Teilen oder
                    ohne Namen.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
