import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { FileUp, MailCheck, PenLine, ShieldCheck, X } from 'lucide-react';
import { type ReactNode, useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';

const START_EVENT = 'stelogy:tour';

/** Replays the guided tour (user menu → "Visite guidée"). */
export function startTour() {
    // Let the dropdown close and give focus back before the overlay opens.
    window.setTimeout(() => window.dispatchEvent(new Event(START_EVENT)), 150);
}

interface TourStep {
    /** `data-tour` value of the element to highlight; none = centered card. */
    target?: string;
    title: string;
    body: ReactNode;
}

const FLOW = [
    { icon: FileUp, label: 'Le Word devient un formulaire en ligne' },
    { icon: PenLine, label: 'Le salarié (ou les RH) le remplit' },
    { icon: ShieldCheck, label: 'Les RH vérifient et valident' },
    { icon: MailCheck, label: 'Chacun signe à son tour, par e-mail' },
];

function welcome(name: string): TourStep {
    return {
        title: `Bienvenue, ${name.split(' ')[0]} !`,
        body: (
            <>
                <p>Stelogy RH remplace les formulaires Word imprimés, signés et scannés. Le circuit complet :</p>
                <ol className="mt-3 space-y-2">
                    {FLOW.map(({ icon: Icon, label }, index) => (
                        <li key={label} className="flex items-center gap-3">
                            <span className="bg-brand-yellow text-brand-ink flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold">
                                {index + 1}
                            </span>
                            <Icon className="text-muted-foreground size-4 shrink-0" />
                            <span>{label}</span>
                        </li>
                    ))}
                </ol>
                <p className="text-muted-foreground mt-3">Une minute pour faire le tour ?</p>
            </>
        ),
    };
}

const HR_STEPS: TourStep[] = [
    {
        target: 'templates',
        title: 'Modèles',
        body: (
            <p>
                Importez vos formulaires Word (plusieurs à la fois). L'IA les transforme en formulaires en ligne en environ une minute ; vous vérifiez
                l'aperçu, puis vous publiez. Vous choisissez aussi qui remplit et qui signe.
            </p>
        ),
    },
    {
        target: 'dossiers',
        title: 'Processus en cours',
        body: (
            <p>
                Lancez un modèle pour un salarié et suivez chaque dossier en direct : à remplir, à valider, en signature. Le badge jaune compte les
                formulaires qui attendent votre validation.
            </p>
        ),
    },
    {
        target: 'contacts',
        title: 'Annuaire',
        body: <p>Indiquez qui est DRH, DAF, directeur… Les signataires sont alors proposés automatiquement dans chaque processus.</p>,
    },
    {
        target: 'history',
        title: 'Historique',
        body: <p>Les dossiers entièrement signés, avec leur PDF final et la preuve d'intégrité, prêts à archiver.</p>,
    },
];

const EMPLOYEE_STEPS: TourStep[] = [
    {
        target: 'catalog',
        title: 'Formulaires',
        body: <p>Les formulaires que vous pouvez remplir de vous-même (demande de formation, d'absence…). Une fois envoyé, il part aux RH.</p>,
    },
    {
        target: 'dossiers',
        title: 'Dossiers',
        body: (
            <p>
                Vos demandes et les formulaires que les RH vous demandent de remplir. Vous voyez à chaque instant où en est la validation et qui doit
                encore signer.
            </p>
        ),
    },
    {
        target: 'history',
        title: 'Historique',
        body: <p>Vos dossiers terminés et leur PDF signé.</p>,
    },
];

const VALIDATOR_STEPS: TourStep[] = [
    {
        target: 'dossiers',
        title: 'Dossiers',
        body: (
            <p>
                Les formulaires soumis qui attendent votre validation apparaissent ici, avec un badge jaune. Validez ou renvoyez-les avec un
                commentaire.
            </p>
        ),
    },
    {
        target: 'history',
        title: 'Historique',
        body: <p>Les dossiers entièrement signés et leur PDF.</p>,
    },
];

const LAST_STEP: TourStep = {
    target: 'user-menu',
    title: 'C’est parti !',
    body: (
        <p>
            Les signataires n'ont pas besoin de compte : ils reçoivent un lien personnel par e-mail. Vous pouvez relancer cette visite à tout moment
            depuis votre menu, ici.
        </p>
    ),
};

function stepsFor(roles: string[], name: string): TourStep[] {
    const middle = roles.some((role) => role === 'rh' || role === 'admin')
        ? HR_STEPS
        : roles.includes('validator')
          ? VALIDATOR_STEPS
          : EMPLOYEE_STEPS;
    // Skip steps whose menu entry is not on screen (e.g. no self-service form yet).
    return [welcome(name), ...middle, LAST_STEP].filter((step) => !step.target || document.querySelector(`[data-tour="${step.target}"]`));
}

const CARD_WIDTH = 360;
const GAP = 14;

/** First-visit guided tour: spotlights the menu entries one by one, adapted to the user's role. */
export function OnboardingTour() {
    const { auth, onboarding } = usePage<SharedData & { onboarding: boolean }>().props;
    const [steps, setSteps] = useState<TourStep[] | null>(null);
    const [index, setIndex] = useState(0);
    const [rect, setRect] = useState<DOMRect | null>(null);
    const card = useRef<HTMLDivElement>(null);
    const autoStarted = useRef(false);

    const start = useCallback(() => {
        setSteps(stepsFor(auth.roles, auth.user.name));
        setIndex(0);
    }, [auth.roles, auth.user.name]);

    const finish = useCallback(() => {
        setSteps(null);
        if (onboarding) {
            router.post(route('onboarding.complete'), {}, { preserveScroll: true, preserveState: true });
        }
    }, [onboarding]);

    useEffect(() => {
        if (onboarding && !autoStarted.current) {
            autoStarted.current = true;
            const timer = window.setTimeout(start, 400);
            return () => window.clearTimeout(timer);
        }
    }, [onboarding, start]);

    useEffect(() => {
        window.addEventListener(START_EVENT, start);
        return () => window.removeEventListener(START_EVENT, start);
    }, [start]);

    const step = steps?.[index];
    const last = steps !== null && index === steps.length - 1;

    // Track the highlighted element (window resize, sidebar collapse…).
    useLayoutEffect(() => {
        if (!step) return;
        const measure = () => {
            const element = step.target ? document.querySelector(`[data-tour="${step.target}"]`) : null;
            const box = element?.getBoundingClientRect();
            setRect(box && box.width > 0 && box.height > 0 ? box : null);
        };
        measure();
        window.addEventListener('resize', measure);
        window.addEventListener('scroll', measure, true);
        return () => {
            window.removeEventListener('resize', measure);
            window.removeEventListener('scroll', measure, true);
        };
    }, [step]);

    useEffect(() => {
        if (!steps) return;
        card.current?.focus();
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') finish();
            if (event.key === 'ArrowRight') setIndex((i) => Math.min(i + 1, steps.length - 1));
            if (event.key === 'ArrowLeft') setIndex((i) => Math.max(i - 1, 0));
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [steps, index, finish]);

    if (!steps || !step) return null;

    const width = Math.min(CARD_WIDTH, window.innerWidth - 2 * GAP);
    let position: React.CSSProperties = { left: '50%', top: '50%', transform: 'translate(-50%, -50%)' };
    if (rect) {
        const fitsRight = rect.right + GAP + width < window.innerWidth - GAP;
        const left = fitsRight ? rect.right + GAP : Math.max(GAP, Math.min(rect.left, window.innerWidth - width - GAP));
        const top = fitsRight ? rect.top - 12 : rect.bottom + GAP;
        // Keep the card on screen (the user menu sits at the bottom of the sidebar).
        position = fitsRight ? { left, top: Math.min(Math.max(GAP, top), window.innerHeight - 300) } : { left, top };
    }

    return (
        <div className="fixed inset-0 z-[100]" aria-live="polite">
            {rect ? (
                <div
                    className="pointer-events-none fixed rounded-lg transition-all duration-300"
                    style={{
                        left: rect.left - 6,
                        top: rect.top - 6,
                        width: rect.width + 12,
                        height: rect.height + 12,
                        // Yellow outline around the target, everything else dimmed.
                        boxShadow: '0 0 0 2px var(--color-brand-yellow), 0 0 18px 2px rgb(255 234 39 / 0.35), 0 0 0 9999px rgb(10 11 15 / 0.78)',
                    }}
                />
            ) : (
                <div className="fixed inset-0 bg-[rgb(10_11_15/0.78)]" />
            )}

            <div
                ref={card}
                role="dialog"
                aria-modal="true"
                aria-labelledby="tour-title"
                tabIndex={-1}
                className="bg-background text-foreground fixed overflow-hidden rounded-xl border shadow-2xl transition-all duration-300 outline-none"
                style={{ width, ...position }}
            >
                <div className="bg-brand-yellow h-1" />
                <div className="space-y-3 p-5 text-sm leading-relaxed">
                    <div className="flex items-start justify-between gap-3">
                        <h2 id="tour-title" className="text-base font-semibold">
                            {step.title}
                        </h2>
                        <button
                            type="button"
                            onClick={finish}
                            className="text-muted-foreground hover:text-foreground -mt-1 -mr-1 rounded p-1"
                            aria-label="Fermer la visite"
                        >
                            <X className="size-4" />
                        </button>
                    </div>
                    {step.body}
                </div>
                <div className="flex items-center justify-between gap-3 border-t px-5 py-3">
                    <div className="flex gap-1.5" aria-label={`Étape ${index + 1} sur ${steps.length}`}>
                        {steps.map((_, i) => (
                            <span
                                key={i}
                                className={`h-1.5 rounded-full transition-all ${i === index ? 'bg-brand-yellow w-5' : 'bg-muted-foreground/30 w-1.5'}`}
                            />
                        ))}
                    </div>
                    <div className="flex gap-2">
                        {index === 0 ? (
                            <Button variant="ghost" size="sm" onClick={finish}>
                                Plus tard
                            </Button>
                        ) : (
                            <Button variant="ghost" size="sm" onClick={() => setIndex(index - 1)}>
                                Précédent
                            </Button>
                        )}
                        <Button variant="brand" size="sm" onClick={() => (last ? finish() : setIndex(index + 1))}>
                            {index === 0 ? 'Faire le tour' : last ? 'Terminer' : 'Suivant'}
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    );
}
