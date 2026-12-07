import AppLogoIcon from '@/components/app-logo-icon';
import type { ReactNode } from 'react';

/** Minimal layout for pages reached without an account (signing links). */
export default function PublicLayout({ children }: { children: ReactNode }) {
    return (
        <div className="bg-muted/30 min-h-svh">
            <header className="bg-background border-b">
                <div className="mx-auto flex h-14 max-w-5xl items-center gap-2 px-4">
                    <AppLogoIcon className="size-6 fill-current" />
                    <span className="font-semibold">Hack RH</span>
                    <span className="text-muted-foreground text-sm">· Signature</span>
                </div>
            </header>
            <main className="mx-auto max-w-5xl p-4 sm:py-8">{children}</main>
        </div>
    );
}
