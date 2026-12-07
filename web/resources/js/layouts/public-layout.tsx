import { BrandLogo } from '@/components/brand-logo';
import type { ReactNode } from 'react';

/** Minimal layout for pages reached without an account (signing links). */
export default function PublicLayout({ children }: { children: ReactNode }) {
    return (
        <div className="bg-muted/40 min-h-svh">
            <header className="border-brand-yellow from-brand-ink to-brand-slate border-b-[6px] bg-gradient-to-r">
                <div className="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4">
                    <BrandLogo className="h-8" />
                    <span className="text-xs font-semibold tracking-[0.2em] text-white/80 uppercase">Signature électronique</span>
                </div>
            </header>
            <main className="mx-auto max-w-5xl p-4 sm:py-8">{children}</main>
        </div>
    );
}
