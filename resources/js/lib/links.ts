/** Sichtbarer Tastaturfokus wie in den Bausteinen von @eduksx/ui (WCAG 2.4.7). */
export const FOCUS_RING =
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/** Pflichtseiten (KONZEPT-MODULVORLAGE W1 bis W13), in der Stempel-App unter «Mehr». */
export const FOOTER_LINKS: readonly (readonly [string, string])[] = [
    ['/hilfe', 'Hilfe'],
    ['/datenschutz', 'Datenschutz'],
    ['/rechtliches', 'Rechtliches und Lizenzen'],
    ['/impressum', 'Impressum'],
    ['/ki', 'Einsatz von KI'],
    ['/versionen', 'Versionen'],
    ['/entwickler', 'Für Entwickler'],
];
