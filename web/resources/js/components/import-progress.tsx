import { cn } from '@/lib/utils';
import { Check, FileText, LoaderCircle, ScanSearch, Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface ImportState {
    status: 'pending' | 'analyzing' | 'done' | 'failed';
    progress: number;
    stage: string | null;
    fields_detected: number;
    estimated_seconds: number | null;
    started_at: string | null;
    server_now: string;
}

const formatDuration = (seconds: number) => {
    const s = Math.max(0, Math.round(seconds));
    return s < 60 ? `${s} s` : `${Math.floor(s / 60)} min ${String(s % 60).padStart(2, '0')}`;
};

/**
 * Live progress of a Word analysis. The server reports real progress (streamed answer length);
 * between polls the bar keeps moving from the time estimate so the user sees activity.
 */
export function ImportProgress({ state }: { state: ImportState }) {
    // Clock offset so elapsed time is right even if the browser clock differs from the server.
    const [offset] = useState(() => Date.now() - new Date(state.server_now).getTime());
    const [now, setNow] = useState(Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 500);
        return () => window.clearInterval(timer);
    }, []);

    const started = state.started_at ? new Date(state.started_at).getTime() + offset : null;
    const elapsed = started ? Math.max(0, (now - started) / 1000) : 0;
    const estimated = state.estimated_seconds;

    // Between polls the bar keeps moving with time, but never runs more than 20 points ahead of real progress.
    const timeBased = started && estimated ? 5 + 85 * Math.min(1, elapsed / estimated) : 0;
    const shown = state.status === 'done' ? 100 : Math.min(97, Math.max(state.progress, Math.min(timeBased, state.progress + 20)));

    // Remaining time: blend the up-front estimate with the observed pace, so a long "thinking" phase
    // does not make the number jump around.
    let remaining: number | null = null;
    if (started && estimated) {
        const byEstimate = estimated - elapsed;
        const byPace = shown >= 15 && elapsed > 5 ? (elapsed * (100 - shown)) / shown : byEstimate;
        remaining = (byEstimate + byPace) / 2;
    }
    const remainingLabel =
        state.status === 'pending' || remaining === null ? '—' : remaining <= 5 ? 'Presque fini' : `≈ ${formatDuration(remaining)}`;
    const slow = estimated !== null && elapsed > estimated * 1.3;

    const steps = [
        { icon: FileText, label: 'Lecture du document Word', done: state.progress >= 5 },
        { icon: Sparkles, label: "Analyse par l'IA : champs, règles, circuit", done: state.progress >= 97 },
        { icon: ScanSearch, label: 'Vérifications et création des brouillons', done: state.status === 'done' },
    ];
    const current = steps.findIndex((s) => !s.done);

    return (
        <div className="border-brand-yellow from-brand-ink to-brand-slate overflow-hidden rounded-lg border-b-[6px] bg-gradient-to-r text-white shadow-sm">
            <div className="space-y-5 p-6">
                <div className="flex items-end justify-between gap-4">
                    <div>
                        <p className="text-xs font-semibold tracking-[0.18em] text-white/60 uppercase">
                            {state.status === 'pending' ? "En file d'attente" : 'Analyse en cours'}
                        </p>
                        <p className="mt-1 text-sm text-white/90">{state.stage ?? 'Préparation…'}</p>
                    </div>
                    <p className="text-brand-yellow text-5xl font-bold tabular-nums">{Math.round(shown)}%</p>
                </div>

                <div
                    className="h-3 overflow-hidden rounded-full bg-white/15"
                    role="progressbar"
                    aria-valuenow={Math.round(shown)}
                    aria-valuemin={0}
                    aria-valuemax={100}
                >
                    <div
                        className="bg-brand-yellow relative h-full rounded-full transition-[width] duration-700 ease-out"
                        style={{ width: `${shown}%` }}
                    >
                        <div className="absolute inset-0 animate-pulse bg-white/25" />
                    </div>
                </div>

                <div className="grid grid-cols-3 gap-3 text-center">
                    <div className="rounded-md bg-white/10 p-3">
                        <p className="text-2xl font-semibold tabular-nums">{state.status === 'pending' ? '—' : formatDuration(elapsed)}</p>
                        <p className="text-xs text-white/60">écoulé</p>
                    </div>
                    <div className="rounded-md bg-white/10 p-3">
                        <p className="text-2xl font-semibold tabular-nums">{remainingLabel}</p>
                        <p className="text-xs text-white/60">restant (estimation)</p>
                    </div>
                    <div className="rounded-md bg-white/10 p-3">
                        <p className="text-brand-yellow text-2xl font-semibold tabular-nums">{state.fields_detected}</p>
                        <p className="text-xs text-white/60">champs détectés</p>
                    </div>
                </div>

                <ol className="space-y-2">
                    {steps.map((step, i) => (
                        <li key={step.label} className={cn('flex items-center gap-3 text-sm', !step.done && i !== current && 'text-white/45')}>
                            <span
                                className={cn(
                                    'flex size-7 items-center justify-center rounded-full',
                                    step.done ? 'bg-brand-yellow text-brand-ink' : i === current ? 'bg-white/15' : 'bg-white/5',
                                )}
                            >
                                {step.done ? (
                                    <Check className="size-4" />
                                ) : i === current ? (
                                    <LoaderCircle className="size-4 animate-spin" />
                                ) : (
                                    <step.icon className="size-4" />
                                )}
                            </span>
                            {step.label}
                        </li>
                    ))}
                </ol>

                {slow && <p className="text-brand-yellow text-sm">C'est un peu plus long que prévu : l'IA travaille encore, merci de patienter.</p>}

                <p className="text-xs text-white/50">
                    {estimated ? `Durée prévue : environ ${formatDuration(estimated)}. ` : ''} Vous pouvez quitter cette page : l'analyse continue et
                    le résultat vous attendra dans « Modèles ».
                </p>
            </div>
        </div>
    );
}
