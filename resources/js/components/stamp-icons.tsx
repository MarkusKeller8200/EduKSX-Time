/**
 * Zeichen fürs Stempeln aus dem Prototyp: Pfeil in die Tür (Kommen), Pfeil aus der Tür (Gehen), Kaffeetasse (Pause).
 * Immer neben einem Text, darum für Screenreader verborgen.
 */
function Icon({
    className = 'size-6',
    children,
    filled = false,
}: {
    className?: string;
    children: React.ReactNode;
    filled?: boolean;
}) {
    return (
        <svg
            viewBox="0 0 24 24"
            aria-hidden="true"
            className={`shrink-0 ${className}`}
            fill={filled ? 'currentColor' : 'none'}
            stroke={filled ? 'none' : 'currentColor'}
            strokeWidth="2.1"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            {children}
        </svg>
    );
}

type Props = { className?: string };
const DOOR = 'M14 3.5h4.5a1.5 1.5 0 0 1 1.5 1.5v14a1.5 1.5 0 0 1-1.5 1.5H14';

export const ClockInIcon = (props: Props) => (
    <Icon {...props}>
        <path d={DOOR} />
        <path d="M3 12h11" />
        <path d="M10 7.5 14.5 12 10 16.5" />
    </Icon>
);

export const ClockOutIcon = (props: Props) => (
    <Icon {...props}>
        <path d={DOOR} />
        <path d="M15 12H3" />
        <path d="M7.5 7.5 3 12l4.5 4.5" />
    </Icon>
);

export const BreakIcon = (props: Props) => (
    <Icon {...props}>
        <path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z" />
        <path d="M16 10.5h1.5a2.5 2.5 0 0 1 0 5H16" />
        <path d="M8 3.5c-.6.8-.6 1.7 0 2.5M12 3.5c-.6.8-.6 1.7 0 2.5" />
    </Icon>
);

export const ResumeIcon = (props: Props) => (
    <Icon {...props} filled>
        <path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z" />
    </Icon>
);
