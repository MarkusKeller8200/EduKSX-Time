import { usePage } from '@inertiajs/react';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import { FOOTER_LINKS } from '@/lib/links';
import { navGroups } from '@/lib/nav';
import type { SharedProps } from '@/types/shared';

/** Alle Seiten, die die Person sehen darf. */
export default function Sitemap() {
    const { auth } = usePage<SharedProps>().props;
    const groups = auth
        ? navGroups(auth.can, 0).map(({ id, label, items }) => ({
              id,
              label,
              links: (items ?? []).map(
                  (item) => [item.href ?? '/', item.label] as const,
              ),
          }))
        : [
              {
                  id: 'start',
                  label: 'Start',
                  links: [
                      ['/stempeln', 'Stempeln'],
                      ['/anmelden', 'Anmelden'],
                      ['/anmelden/passkey-verloren', 'Passkey verloren'],
                  ] as const,
              },
          ];

    return (
        <InfoLayout title="Sitemap" lead="Alle Seiten auf einen Blick.">
            {[
                ...groups,
                {
                    id: 'info',
                    label: 'Informationen',
                    links: [
                        ...(auth
                            ? ([['/konto', 'Konto und Geräte']] as const)
                            : []),
                        ...FOOTER_LINKS,
                        ['/api/docs', 'API-Beschreibung'] as const,
                    ],
                },
            ].map((group) => (
                <InfoSection key={group.id} id={group.id} title={group.label}>
                    <ul>
                        {group.links.map(([href, label]) => (
                            <li key={href}>
                                <a href={href}>{label}</a>
                            </li>
                        ))}
                    </ul>
                </InfoSection>
            ))}
        </InfoLayout>
    );
}
