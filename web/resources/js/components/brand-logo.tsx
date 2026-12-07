import { cn } from '@/lib/utils';

/** Stelogy logo (white version, meant for dark backgrounds such as the sidebar). */
export function BrandLogo({ className }: { className?: string }) {
    return <img src="/brand/stelogy-logo-white.svg" alt="Stelogy" className={cn('h-8 w-auto select-none', className)} draggable={false} />;
}

/** Compact mark for the collapsed sidebar. */
export function BrandMark({ className }: { className?: string }) {
    return (
        <span
            className={cn('bg-brand-yellow text-brand-ink flex size-8 items-center justify-center rounded-md text-sm font-bold', className)}
            aria-hidden
        >
            S
        </span>
    );
}
