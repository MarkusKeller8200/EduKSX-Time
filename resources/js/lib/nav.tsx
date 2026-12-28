import type { NavGroup, NavLink } from '@eduksx/ui';
import {
    CalendarCheck,
    CalendarDays,
    ClipboardPen,
    Clock,
    FileClock,
    GraduationCap,
    History,
    MapPin,
    Settings,
    Tags,
    Timer,
    UserCog,
    Users,
    UsersRound,
    Wrench,
} from '@eduksx/ui/lucide';

type Can = Record<string, boolean>;

/** Menü nach Recht (KONZEPT-MODULVORLAGE): Wer etwas nicht darf, sieht es nicht. */
export function navGroups(can: Can, openDecisions: number): NavGroup[] {
    const groups: (Omit<NavGroup, 'items'> & {
        items: (NavLink | false | undefined)[];
    })[] = [
        {
            id: 'ich',
            label: 'Meine Zeit',
            short: 'Zeit',
            icon: <Clock />,
            items: [
                link('stempeln', 'Stempeln', '/stempeln', <Timer />),
                link('verlauf', 'Verlauf', '/verlauf', <History />),
                link(
                    'abwesenheiten',
                    'Abwesenheiten und Ferien',
                    '/abwesenheiten',
                    <CalendarDays />,
                ),
                link(
                    'korrekturen',
                    'Korrekturen',
                    '/korrekturen',
                    <ClipboardPen />,
                ),
                link('monat', 'Monat', '/monat', <CalendarCheck />),
                link('jahr', 'Jahresarbeitszeit', '/jahr', <GraduationCap />),
            ],
        },
        {
            id: 'fuehrung',
            label: 'Team',
            icon: <UsersRound />,
            items: [
                can['team_time.read_team'] &&
                    link(
                        'team',
                        openDecisions > 0
                            ? `Mein Team (${openDecisions} offen)`
                            : 'Mein Team',
                        '/team',
                        <UsersRound />,
                    ),
            ],
        },
        {
            id: 'verwaltung',
            label: 'Verwaltung',
            icon: <Settings />,
            items: [
                can['people.read_schedules'] &&
                    link(
                        'personen',
                        'Personen',
                        '/verwaltung/personen',
                        <Users />,
                    ),
                can['month_closings.read_totals'] &&
                    link(
                        'monate',
                        'Monatsabschlüsse',
                        '/verwaltung/monate',
                        <FileClock />,
                    ),
                can['time_rules.write'] &&
                    link(
                        'regeln',
                        'Regeln',
                        '/verwaltung/regeln',
                        <Settings />,
                    ),
                can['time_rules.write'] &&
                    link('arten', 'Arten', '/verwaltung/arten', <Tags />),
                can['time_rules.write'] &&
                    link(
                        'arbeitsorte',
                        'Arbeitsorte',
                        '/verwaltung/arbeitsorte',
                        <MapPin />,
                    ),
                can['time_rules.write'] &&
                    link(
                        'kalender',
                        'Feiertage und Schulferien',
                        '/verwaltung/kalender',
                        <CalendarDays />,
                    ),
            ],
        },
        {
            id: 'admin',
            label: 'Administration',
            short: 'Admin',
            icon: <Wrench />,
            items: [
                can['accounts.manage'] &&
                    link('benutzer', 'Konten', '/admin/benutzer', <UserCog />),
                can['system.read'] &&
                    link('system', 'System', '/admin/system', <Wrench />),
            ],
        },
    ];

    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => typeof item === 'object'),
        }))
        .filter((group) => group.items.length > 0);
}

const link = (
    id: string,
    label: string,
    href: string,
    icon: React.ReactNode,
): NavLink => ({ id, label, href, icon });

/** Eintrag zur Adresse; die längste passende Adresse gewinnt. */
export function currentEntry(
    groups: NavGroup[],
    path: string,
): { group: NavGroup; item: NavLink } | null {
    const hits = groups.flatMap((group) =>
        (group.items ?? [])
            .filter(
                ({ href }) =>
                    href && (path === href || path.startsWith(`${href}/`)),
            )
            .map((item) => ({ group, item })),
    );

    return (
        hits.sort(
            (a, b) => (b.item.href?.length ?? 0) - (a.item.href?.length ?? 0),
        )[0] ?? null
    );
}
