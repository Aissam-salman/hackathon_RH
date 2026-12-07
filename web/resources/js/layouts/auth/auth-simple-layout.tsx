import { BrandLogo } from '@/components/brand-logo';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="from-brand-ink to-brand-slate flex min-h-svh flex-col items-center justify-center gap-8 bg-gradient-to-br p-6 md:p-10">
            <Link href={route('home')} className="flex flex-col items-center gap-2">
                <BrandLogo className="h-14" />
                <span className="text-brand-yellow text-xs font-semibold tracking-[0.25em] uppercase">Formulaires RH</span>
                <span className="sr-only">{title}</span>
            </Link>
            <div className="border-brand-yellow bg-background w-full max-w-sm rounded-lg border-b-[6px] p-8 shadow-xl">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-muted-foreground text-center text-sm">{description}</p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
