import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import { Head, Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ArrowLeft, FileQuestion, Hourglass, LockKeyhole, ServerCrash, Wrench } from 'lucide-react';

const PAGES: Record<number, { icon: LucideIcon; title: string; text: string }> = {
    403: {
        icon: LockKeyhole,
        title: 'Accès refusé',
        text: "Vous n'avez pas les droits pour ouvrir cette page. Si vous pensez que c'est une erreur, contactez le service RH.",
    },
    404: {
        icon: FileQuestion,
        title: 'Page introuvable',
        text: "Cette page n'existe pas, ou le dossier a été retiré. Vérifiez le lien ou repartez de l'accueil.",
    },
    429: { icon: Hourglass, title: 'Trop de tentatives', text: 'Merci de patienter une minute avant de réessayer.' },
    500: {
        icon: ServerCrash,
        title: 'Une erreur est survenue',
        text: 'Le problème est enregistré et sera corrigé. Réessayez dans un instant ; vos données déjà envoyées sont conservées.',
    },
    503: { icon: Wrench, title: 'Maintenance en cours', text: "L'application revient dans quelques minutes." },
};

export default function ErrorPage({ status, signedIn }: { status: number; signedIn: boolean }) {
    const page = PAGES[status] ?? PAGES[500];
    const Icon = page.icon;

    return (
        <PublicLayout tag="Formulaires RH">
            <Head title={page.title} />
            <div className="mx-auto flex max-w-lg flex-col items-center gap-4 py-16 text-center">
                <span className="bg-brand-steel/15 text-brand-steel dark:text-brand-steel-light flex size-16 items-center justify-center rounded-full">
                    <Icon className="size-8" />
                </span>
                <p className="text-muted-foreground text-sm font-semibold tracking-[0.2em]">ERREUR {status}</p>
                <h1 className="text-2xl font-semibold tracking-tight">{page.title}</h1>
                <p className="text-muted-foreground">{page.text}</p>
                <div className="mt-2 flex flex-wrap justify-center gap-2">
                    <Button variant="outline" onClick={() => window.history.back()}>
                        <ArrowLeft className="size-4" /> Retour
                    </Button>
                    <Button variant="brand" asChild>
                        <Link href={signedIn ? route('dashboard') : route('login')}>{signedIn ? 'Tableau de bord' : 'Se connecter'}</Link>
                    </Button>
                </div>
            </div>
        </PublicLayout>
    );
}
