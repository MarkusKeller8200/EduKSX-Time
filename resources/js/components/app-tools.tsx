import { router } from '@inertiajs/react';
// EDX-UI:suche EDX-UI:erscheinungsbild EDX-UI:ansicht
import {
    APPEARANCE_COMMAND,
    APPEARANCE_STYLES,
    AppearanceButton,
    ColorSchemeToggle,
    CommandPaletteButton,
    ContrastToggle,
    FullscreenButton,
    useColorScheme,
    useContrast,
    ViewWidthToggle,
} from '@eduksx/ui';
import type { CommandItem, NavGroup, ViewWidth } from '@eduksx/ui';
import { FOOTER_LINKS } from '@/lib/links';

/** Nur Klassisch: Campus, Bühne und Clay brauchen die Titelschrift Space Grotesk, die Time nicht ausliefert. */
const STYLES = APPEARANCE_STYLES.filter(({ key }) => key === 'klassisch');

/**
 * Werkzeuge rechts in der Kopfzeile (EduKSX-UI KONZEPT-OBERFLAECHE §2.1): Suche nach Seiten, Ansicht, Farbschema,
 * Kontrast, Erscheinungsbild. Die Suche findet nur Seiten aus dem eigenen Menü, keine Personen. Alle Wahlen liegen nur
 * im Browser.
 */
export default function AppTools({
    groups = [],
    view,
    onViewChange,
}: {
    groups?: NavGroup[];
    view: ViewWidth;
    onViewChange: (view: ViewWidth) => void;
}) {
    const [scheme, setScheme] = useColorScheme();
    const [contrast, setContrast] = useContrast();
    const open = (href: string): void => {
        if (href === '/stempeln') {
            window.location.assign(href);
        } else {
            router.visit(href);
        }
    };
    const pages = [
        ...groups.flatMap((group) =>
            (group.items ?? []).map((item) => ({
                href: item.href ?? '/',
                label: item.label,
                hint: group.label,
            })),
        ),
        ...FOOTER_LINKS.map(([href, label]) => ({
            href,
            label,
            hint: 'Informationen',
        })),
    ];
    const items: CommandItem[] = [
        ...pages.map((page, i) => ({
            id: page.href,
            group: 'Seiten',
            label: page.label,
            hint: page.hint,
            suggested: i < 5,
            onSelect: () => open(page.href),
        })),
        {
            id: 'farbschema',
            group: 'Einstellungen',
            label:
                scheme === 'dark' ? 'Farbschema: Hell' : 'Farbschema: Dunkel',
            keywords: 'hell dunkel farbe nacht',
            onSelect: () => setScheme(scheme === 'dark' ? 'light' : 'dark'),
        },
        {
            id: 'kontrast',
            group: 'Einstellungen',
            label: contrast
                ? 'Kontrastmodus ausschalten'
                : 'Kontrastmodus einschalten',
            keywords: 'kontrast sehen barrierefrei',
            onSelect: () => setContrast(!contrast),
        },
        APPEARANCE_COMMAND,
    ];

    return (
        <>
            <CommandPaletteButton items={items} />
            <div className="hidden items-center gap-2 lg:flex">
                <ViewWidthToggle value={view} onChange={onViewChange} />
                <FullscreenButton />
            </div>
            <ColorSchemeToggle value={scheme} onChange={setScheme} />
            <ContrastToggle value={contrast} onChange={setContrast} />
            <AppearanceButton styles={STYLES} />
        </>
    );
}
