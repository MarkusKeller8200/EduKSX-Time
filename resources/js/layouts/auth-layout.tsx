import { Head, usePage } from '@inertiajs/react';
import { Alert, BrandWordmark, EduksxIcon } from '@eduksx/ui';
import type { ReactNode } from 'react';
import ColorSchemeSwitch from '@/components/color-scheme-switch';
import DemoBar from '@/components/demo-bar';
import TimeFooter from '@/components/time-footer';
import type { SharedProps } from '@/types/shared';

/** Schlanker Rahmen für Anmeldung, zweiten Faktor und Gerät verbinden. */
export default function AuthLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <div className="flex min-h-dvh flex-col">
            <Head title={title} />
            <DemoBar />
            <main className="mx-auto flex w-full max-w-md flex-1 flex-col gap-5 p-6 pt-10">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="flex items-center gap-2 text-xl">
                        <EduksxIcon name="time" size={32} />
                        <BrandWordmark brand="education" suffix="Time" />
                    </p>
                    <ColorSchemeSwitch />
                </div>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <TimeFooter align="mx-auto" />
        </div>
    );
}
