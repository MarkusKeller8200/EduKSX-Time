import { Head, router, usePage } from '@inertiajs/react';
// EDX-UI:menue
import {
    Alert,
    BrandWordmark,
    Breadcrumbs,
    cn,
    EduksxIcon,
    SidebarLayout,
    SideNav,
    SideNavHeader,
    SideNavUser,
    SideNavVersion,
    ToastProvider,
    useSidebar,
    useViewAlign,
    useViewWidth,
    viewAlignClass,
    viewWidthClass,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import { ActionProvider } from '@/components/action-provider';
import AppTools from '@/components/app-tools';
import DemoBar from '@/components/demo-bar';
import InertiaLinks from '@/components/inertia-links';
import TimeFooter, { STAGES } from '@/components/time-footer';
import { FOCUS_RING } from '@/lib/links';
import { currentEntry, navGroups } from '@/lib/nav';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen aller angemeldeten Seiten: Seitenleiste nach Recht, Pfad, Werkzeuge, Seitenkopf und Fusszeile aus @eduksx/ui.
 */
export default function AppLayout({
    title,
    lead,
    actions,
    back,
    children,
}: {
    title: string;
    lead?: ReactNode;
    /** Hauptknöpfe rechts neben dem Titel */
    actions?: ReactNode;
    /** Seite über dieser, z. B. «Personen» */
    back?: { href: string; label: string };
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const { auth, flash, footer, shell } = page.props;
    const groups = navGroups(auth?.can ?? {}, shell?.openDecisions ?? 0);
    const current = currentEntry(groups, page.url.split('?')[0]);
    const [view, setView] = useViewWidth();
    const [align] = useViewAlign();
    const trail = current
        ? [
              { label: current.group.label },
              { label: current.item.label, href: current.item.href },
              ...(back ? [{ label: title }] : []),
          ]
        : [{ label: title }];
    const alignClass = viewAlignClass(align, true);

    return (
        <ToastProvider>
            <ActionProvider>
                <Head title={title} />
                {/* vor der Seitenleiste, damit die Tastatur das Menü überspringen kann (WCAG 2.4.1) */}
                <a
                    href="#inhalt"
                    className={cn(
                        'sr-only bg-background text-sm focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-(--layer-dialog) focus:px-3 focus:py-2 focus:shadow-md',
                        FOCUS_RING,
                    )}
                >
                    Zum Inhalt springen
                </a>
                <SidebarLayout
                    sheetTitle="Menü"
                    header={
                        <InertiaLinks>
                            <SideNavHeader
                                brand={
                                    <BrandWordmark
                                        brand="education"
                                        suffix="Time"
                                    />
                                }
                                mark={<EduksxIcon name="time" size={28} />}
                                organization={shell?.organization || undefined}
                                homeHref="/stempeln"
                            />
                        </InertiaLinks>
                    }
                    nav={
                        <InertiaLinks>
                            <SideNav
                                groups={groups}
                                current={current?.item.id}
                                variant="flaeche"
                                storageKey="time"
                            />
                        </InertiaLinks>
                    }
                    footer={
                        <>
                            <SideNavVersion
                                version={footer.version}
                                build={footer.build ?? undefined}
                                stage={STAGES[footer.stage ?? 'dev']}
                                href="/versionen"
                            />
                            {auth ? (
                                <SideNavUser
                                    name={auth.user.name}
                                    detail={shell?.roleLabel}
                                    items={[
                                        {
                                            id: 'konto',
                                            label: 'Konto und Geräte',
                                            onSelect: () =>
                                                router.visit('/konto'),
                                        },
                                        {
                                            id: 'hilfe',
                                            label: 'Hilfe',
                                            onSelect: () =>
                                                router.visit('/hilfe'),
                                        },
                                        {
                                            id: 'sitemap',
                                            label: 'Sitemap',
                                            onSelect: () =>
                                                router.visit('/sitemap'),
                                        },
                                        {
                                            id: 'abmelden',
                                            label: 'Abmelden',
                                            separatorBefore: true,
                                            onSelect: () =>
                                                router.post('/abmelden'),
                                        },
                                    ]}
                                />
                            ) : null}
                        </>
                    }
                    topbar={
                        <div className="flex min-h-9 items-center justify-between gap-2">
                            <InertiaLinks className="min-w-0">
                                <Trail items={trail} />
                            </InertiaLinks>
                            <div className="flex shrink-0 items-center gap-2">
                                <AppTools
                                    groups={groups}
                                    view={view}
                                    onViewChange={setView}
                                />
                            </div>
                        </div>
                    }
                >
                    <div className="flex min-h-[calc(100dvh-3.25rem)] flex-col">
                        <DemoBar />
                        <main
                            id="inhalt"
                            tabIndex={-1}
                            className={cn(
                                'flex w-full flex-1 flex-col gap-6 p-4 outline-none sm:p-6',
                                alignClass,
                                viewWidthClass(view),
                            )}
                        >
                            <header className="flex flex-col gap-2">
                                {back ? (
                                    <InertiaLinks>
                                        <a
                                            href={back.href}
                                            className={cn(
                                                'text-sm text-muted-foreground underline-offset-4 hover:underline',
                                                FOCUS_RING,
                                            )}
                                        >
                                            <span aria-hidden="true">‹</span>{' '}
                                            {back.label}
                                        </a>
                                    </InertiaLinks>
                                ) : null}
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <h1 className="text-2xl font-semibold tracking-tight">
                                        {title}
                                    </h1>
                                    {actions ? (
                                        <div className="flex flex-wrap gap-2">
                                            {actions}
                                        </div>
                                    ) : null}
                                </div>
                                {lead ? (
                                    <p className="max-w-prose text-muted-foreground">
                                        {lead}
                                    </p>
                                ) : null}
                            </header>
                            {flash.status ? (
                                <Alert variant="success" announce>
                                    {flash.status}
                                </Alert>
                            ) : null}
                            {children}
                        </main>
                        <TimeFooter view={view} align={alignClass} />
                    </div>
                </SidebarLayout>
            </ActionProvider>
        </ToastProvider>
    );
}

/** Pfad; der erste Eintrag öffnet auf dem Handy das Menü (EduKSX-UI §2.17). */
function Trail({ items }: { items: { label: string; href?: string }[] }) {
    const sidebar = useSidebar();

    return (
        <div className="min-w-0 overflow-hidden">
            <Breadcrumbs
                items={
                    // auf dem Handy nur die Seite selbst, der Weg steht im Menü
                    sidebar?.mobile ? items.slice(-1) : items
                }
                onMenu={() => {
                    if (sidebar?.sheet) {
                        sidebar.setOpenSheet(true);
                    } else if (sidebar?.collapsed) {
                        sidebar.setCollapsed(false);
                    } else {
                        document
                            .querySelector<HTMLElement>(
                                '[data-slot="sidebar-nav"] [aria-current="page"], [data-slot="sidebar-nav"] a',
                            )
                            ?.focus();
                    }
                }}
            />
        </div>
    );
}
