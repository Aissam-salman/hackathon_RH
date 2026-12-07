import { Button } from '@/components/ui/button';
import { Link, usePage } from '@inertiajs/react';
import { Download, ExternalLink, GraduationCap, X } from 'lucide-react';
import { type ReactNode, useCallback, useEffect, useState } from 'react';

/**
 * Hands-on HR tutorial: create a form from a Word file and send it for signature.
 * The user does every action themselves; a coach panel says what to do next, a yellow ring
 * shows where to click, and the tutorial moves on by itself when the expected page is reached.
 * Progress is kept in localStorage so it survives page changes and reloads.
 */

const STORAGE_KEY = 'stelogy-hr-tutorial';
const CHANGE_EVENT = 'stelogy:hr-tutorial';

type StepId = 'import' | 'analyzing' | 'review' | 'publish' | 'launch' | 'fill' | 'signing' | 'sent';

interface Step {
    title: string;
    body: ReactNode;
    /** `data-tour` anchors to highlight, first one found wins. */
    targets: string[];
    /** Inertia page where the step happens; outside it, the panel offers a way back. */
    page?: string;
    back?: { label: string; href: string };
    /** Page reached → next step. */
    advance?: Partial<Record<string, StepId>>;
    /** Manual "Suivant" button. */
    next?: StepId;
    final?: boolean;
}

const mailpitUrl = () => (window.location.hostname === 'localhost' ? 'http://localhost:8025' : `${window.location.origin}/mailpit`);

const STEPS: Record<StepId, Step> = {
    import: {
        title: 'Importez un formulaire Word',
        body: (
            <>
                <p>Glissez un formulaire Word vierge dans la zone en pointillés, ou cliquez dessus pour le choisir.</p>
                <p className="text-muted-foreground">Pas de fichier sous la main ? Prenez notre exemple ci-dessous.</p>
            </>
        ),
        targets: ['import'],
        page: 'templates/index',
        back: { label: 'Aller aux modèles', href: '/templates' },
        advance: { 'templates/import': 'analyzing', 'templates/edit': 'review' },
    },
    analyzing: {
        title: "L'IA lit votre document",
        body: (
            <p>
                Elle repère les questions, les cases à cocher et les signatures (environ une minute). Quand c'est prêt, cliquez sur « Vérifier et
                corriger ».
            </p>
        ),
        targets: ['review-link'],
        page: 'templates/import',
        back: { label: 'Voir les imports', href: '/templates' },
        advance: { 'templates/edit': 'review' },
    },
    review: {
        title: 'Vérifiez le formulaire',
        body: (
            <p>
                L'<b>Aperçu</b> montre ce que verront les gens. <b>Champs</b> permet de corriger une question, <b>Signatures</b> de choisir qui
                remplit et qui signe, dans quel ordre.
            </p>
        ),
        targets: ['edit-tabs'],
        page: 'templates/edit',
        next: 'publish',
        advance: { 'templates/index': 'launch' },
    },
    publish: {
        title: 'Publiez-le',
        body: (
            <>
                <p>Cliquez sur « Publier » : le modèle devient utilisable.</p>
                <p className="text-muted-foreground">
                    Les étapes de signature proposées par l'IA doivent être confirmées : si « Publier » vous montre l'onglet Signatures, contrôlez
                    chaque étape « à vérifier », cochez « J'ai vérifié », puis publiez.
                </p>
            </>
        ),
        targets: ['publish'],
        page: 'templates/edit',
        advance: { 'templates/index': 'launch' },
    },
    launch: {
        title: 'Lancez un processus',
        body: (
            <p>
                Cliquez sur « Lancer ». Pour ce tutoriel, choisissez <b>Moi</b> puis « Remplir maintenant » (ou envoyez-le à un salarié par e-mail).
            </p>
        ),
        targets: ['launch-confirm', 'launch'],
        page: 'templates/index',
        back: { label: 'Aller aux modèles', href: '/templates' },
        advance: { 'dossiers/edit': 'fill', 'dossiers/show': 'signing', 'dossiers/index': 'sent' },
    },
    fill: {
        title: 'Remplissez et envoyez',
        body: <p>Répondez aux questions (les obligatoires sont marquées d'un astérisque), puis cliquez sur « Soumettre et signer ».</p>,
        targets: ['submit-dossier'],
        page: 'dossiers/edit',
        advance: { 'dossiers/show': 'signing' },
    },
    signing: {
        title: 'Les signatures sont lancées 🎉',
        body: (
            <>
                <p>
                    Comme vous êtes RH, le formulaire est validé et signé de votre côté. Chaque signataire reçoit maintenant son lien par e-mail, l'un
                    après l'autre : suivez l'avancement ici, en direct.
                </p>
                <p className="text-muted-foreground">Pour la démo, ouvrez la boîte mail commune et signez à leur place.</p>
            </>
        ),
        targets: ['circuit'],
        final: true,
    },
    sent: {
        title: 'Formulaire envoyé 🎉',
        body: (
            <>
                <p>
                    Le salarié a reçu le formulaire par e-mail. Dès qu'il l'aura rempli, vous le validerez depuis « Processus en cours », puis les
                    signatures partiront automatiquement.
                </p>
                <p className="text-muted-foreground">Pour la démo, ouvrez la boîte mail commune.</p>
            </>
        ),
        targets: [],
        final: true,
    },
};

const PATH: StepId[] = ['import', 'analyzing', 'review', 'publish', 'launch', 'fill', 'signing'];

const read = (): StepId | null => {
    const value = window.localStorage.getItem(STORAGE_KEY);
    return value && value in STEPS ? (value as StepId) : null;
};

const write = (step: StepId | null) => {
    if (step) window.localStorage.setItem(STORAGE_KEY, step);
    else window.localStorage.removeItem(STORAGE_KEY);
    window.dispatchEvent(new Event(CHANGE_EVENT));
};

/** Starts the tutorial from the beginning (onboarding card, user menu). */
export function startHrTutorial() {
    write('import');
}

export function HrTutorial() {
    const page = usePage<{ flash?: { success?: string | null } }>();
    const [step, setStep] = useState<StepId | null>(null);
    const [rect, setRect] = useState<DOMRect | null>(null);

    useEffect(() => {
        const sync = () => setStep(read());
        sync();
        window.addEventListener(CHANGE_EVENT, sync);
        window.addEventListener('storage', sync);
        return () => {
            window.removeEventListener(CHANGE_EVENT, sync);
            window.removeEventListener('storage', sync);
        };
    }, []);

    // Move on when the user reaches the next page.
    useEffect(() => {
        if (!step) return;
        const target = STEPS[step].advance?.[page.component];
        if (target) {
            write(target);
            return;
        }
        // Publishing while other drafts wait sends HR to the next draft instead of the template list.
        if ((step === 'review' || step === 'publish') && page.component === 'templates/edit' && page.props.flash?.success?.includes('est publié')) {
            write('launch');
        }
    }, [step, page.component, page.props.flash?.success]);

    // Follow the highlighted element: it may appear later (analysis done, dialog opened) or move.
    useEffect(() => {
        if (!step) return;
        const measure = () => {
            const element = STEPS[step].targets.map((t) => document.querySelector(`[data-tour="${t}"]`)).find(Boolean);
            const box = element?.getBoundingClientRect();
            setRect((previous) => {
                if (!box || box.width === 0) return null;
                const same = previous && previous.x === box.x && previous.y === box.y && previous.width === box.width;
                return same ? previous : box;
            });
        };
        measure();
        const timer = window.setInterval(measure, 250);
        return () => window.clearInterval(timer);
    }, [step]);

    const quit = useCallback(() => write(null), []);

    if (!step) return null;

    const current = STEPS[step];
    const position = Math.max(PATH.indexOf(step), step === 'sent' ? PATH.length - 1 : 0);
    const offPage = current.page && current.page !== page.component;
    // The panel sits bottom-right, unless that hides the highlighted element: then top-right, else bottom-center.
    const covers = (top: number, bottom: number) => rect !== null && rect.right > window.innerWidth - 400 && rect.bottom > top && rect.top < bottom;
    const placement = !covers(window.innerHeight - 300, window.innerHeight)
        ? 'right-4 bottom-4'
        : !covers(64, 380)
          ? 'right-4 top-20'
          : 'bottom-4 left-1/2 -translate-x-1/2';

    return (
        <>
            {rect && !offPage && (
                <div
                    aria-hidden
                    className="pointer-events-none fixed z-[100] animate-pulse rounded-lg transition-all duration-300"
                    style={{
                        left: rect.left - 5,
                        top: rect.top - 5,
                        width: rect.width + 10,
                        height: rect.height + 10,
                        boxShadow: '0 0 0 3px var(--color-brand-yellow), 0 0 24px 4px rgb(255 234 39 / 0.45)',
                    }}
                />
            )}

            <aside
                aria-live="polite"
                aria-label="Tutoriel"
                className={`bg-background text-foreground fixed ${placement} z-[100] w-[min(360px,calc(100vw-2rem))] overflow-hidden rounded-xl border shadow-2xl`}
            >
                <div className="bg-brand-mist h-1 dark:bg-white/10">
                    <div
                        className="bg-brand-yellow h-full transition-[width] duration-500"
                        style={{ width: `${((position + 1) / PATH.length) * 100}%` }}
                    />
                </div>
                <div className="space-y-2 p-4 text-sm leading-relaxed">
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold tracking-[0.15em] uppercase">
                            <GraduationCap className="size-4" /> Tutoriel · {position + 1}/{PATH.length}
                        </span>
                        <button
                            type="button"
                            onClick={quit}
                            className="text-muted-foreground hover:text-foreground -mr-1 rounded p-1"
                            aria-label="Quitter le tutoriel"
                        >
                            <X className="size-4" />
                        </button>
                    </div>
                    <h2 className="text-base font-semibold">{current.title}</h2>
                    <div className="space-y-2">{current.body}</div>
                </div>

                {(step === 'import' || (offPage && current.back) || (current.next && !offPage) || current.final) && (
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t px-4 py-3">
                        {step === 'import' && (
                            <Button variant="outline" size="sm" asChild>
                                <a href="/demo/exemple-demande-de-recrutement.docx" download>
                                    <Download className="size-4" /> Exemple Word
                                </a>
                            </Button>
                        )}
                        {offPage && current.back && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={current.back.href}>{current.back.label}</Link>
                            </Button>
                        )}
                        {current.next && !offPage && (
                            <Button variant="brand" size="sm" onClick={() => write(current.next!)}>
                                Suivant
                            </Button>
                        )}
                        {current.final && (
                            <>
                                <Button variant="outline" size="sm" asChild>
                                    <a href={mailpitUrl()} target="_blank" rel="noreferrer">
                                        <ExternalLink className="size-4" /> Boîte mail
                                    </a>
                                </Button>
                                <Button variant="brand" size="sm" onClick={quit}>
                                    Terminer
                                </Button>
                            </>
                        )}
                    </div>
                )}
            </aside>
        </>
    );
}
