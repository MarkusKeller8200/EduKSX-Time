import { ColorSchemeToggle, useColorScheme } from '@eduksx/ui';

/** Hell, Dunkel oder Wie System, für Seiten ohne die Werkzeuge der Kopfzeile. Die Wahl gilt in der ganzen Anwendung. */
export default function ColorSchemeSwitch({
    className,
}: {
    className?: string;
}) {
    const [scheme, setScheme] = useColorScheme();

    return (
        <ColorSchemeToggle
            value={scheme}
            onChange={setScheme}
            className={className}
        />
    );
}
