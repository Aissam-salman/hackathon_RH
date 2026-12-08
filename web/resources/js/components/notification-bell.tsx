import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { AlertTriangle, Bell, BellOff, CheckCheck, CheckCircle2, ChevronRight, ClipboardList, type LucideIcon, Sparkles, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface Item {
    id: string;
    title: string;
    body: string;
    tone: 'action' | 'success' | 'error' | string;
    read: boolean;
    at: string | null;
}

const POLL_MS = 15000;

/** Icon and colours per kind of notification: something to do, good news, a problem. */
const look = (item: Item): { icon: LucideIcon; chip: string } => {
    if (item.tone === 'error') return { icon: AlertTriangle, chip: 'bg-red-500/10 text-red-600 dark:bg-red-500/15 dark:text-red-400' };
    if (item.tone === 'success' && /analyse/i.test(item.title))
        return { icon: Sparkles, chip: 'bg-brand-yellow/25 text-brand-ink dark:bg-brand-yellow/15 dark:text-brand-yellow' };
    if (item.tone === 'success')
        return { icon: CheckCircle2, chip: 'bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400' };
    return { icon: ClipboardList, chip: 'bg-brand-yellow/25 text-brand-ink dark:bg-brand-yellow/15 dark:text-brand-yellow' };
};

const ago = (iso: string | null) => {
    if (!iso) return '';
    const date = new Date(iso);
    const minutes = Math.floor((Date.now() - date.getTime()) / 60000);
    if (minutes < 1) return "À l'instant";
    if (minutes < 60) return `Il y a ${minutes} min`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `Il y a ${hours} h`;
    if (hours < 48) return `Hier, ${date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`;
    return date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });
};

function ToneIcon({ item, className }: { item: Item; className?: string }) {
    const { icon: Icon, chip } = look(item);
    return (
        <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-full', chip, className)}>
            <Icon className="size-4" aria-hidden />
        </span>
    );
}

const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

/**
 * Header bell: polls the user's in-app notifications, pops a toast when a new one arrives,
 * and a system notification too when the tab is in the background (if the user allowed it).
 */
export function NotificationBell() {
    const [items, setItems] = useState<Item[]>([]);
    const [unread, setUnread] = useState(0);
    const [toast, setToast] = useState<Item | null>(null);
    const [permission, setPermission] = useState(() => ('Notification' in window ? Notification.permission : 'denied'));
    const seen = useRef<Set<string> | null>(null);

    const open = useCallback((item: Item) => {
        setToast(null);
        router.visit(route('notifications.open', item.id));
    }, []);

    const load = useCallback(async () => {
        try {
            const response = await fetch(route('notifications.index'), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!response.ok) return;
            const data: { unread: number; items: Item[] } = await response.json();
            setItems(data.items);
            setUnread(data.unread);

            const fresh = seen.current ? data.items.filter((i) => !i.read && !seen.current!.has(i.id)) : [];
            seen.current = new Set(data.items.map((i) => i.id));
            const latest = fresh[0];
            if (!latest) return;

            setToast(latest);
            // Something happened that may change the page (analysis done, dossier signed…): refresh its data.
            router.reload();
            if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                const system = new Notification(latest.title, { body: latest.body, tag: latest.id, icon: '/favicon.ico' });
                system.onclick = () => {
                    window.focus();
                    open(latest);
                };
            }
        } catch {
            // Offline or session expired: try again at the next tick.
        }
    }, [open]);

    useEffect(() => {
        load();
        const timer = window.setInterval(load, POLL_MS);
        const onFocus = () => load();
        window.addEventListener('focus', onFocus);
        return () => {
            window.clearInterval(timer);
            window.removeEventListener('focus', onFocus);
        };
    }, [load]);

    useEffect(() => {
        if (!toast) return;
        const timer = window.setTimeout(() => setToast(null), 8000);
        return () => window.clearTimeout(timer);
    }, [toast]);

    const readAll = async () => {
        setUnread(0);
        setItems((list) => list.map((i) => ({ ...i, read: true })));
        await fetch(route('notifications.read-all'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() },
        }).catch(() => undefined);
    };

    const askPermission = async () => {
        if ('Notification' in window) setPermission(await Notification.requestPermission());
    };

    const fresh = items.filter((i) => !i.read);
    const earlier = items.filter((i) => i.read);

    const row = (item: Item) => (
        <DropdownMenuItem
            key={item.id}
            onSelect={() => open(item)}
            className="items-start gap-3 rounded-md px-2 py-2.5 [&_svg]:size-4"
            aria-label={`${item.title}${item.read ? '' : ' (non lue)'} : ${item.body}`}
        >
            <span className="relative">
                <ToneIcon item={item} className={item.read ? 'opacity-60' : undefined} />
                {!item.read && <span className="bg-brand-yellow ring-popover absolute -top-0.5 -right-0.5 size-2.5 rounded-full ring-2" />}
            </span>
            <span className="min-w-0 flex-1">
                <span className="flex items-baseline gap-2">
                    <span
                        className={cn(
                            'min-w-0 flex-1 truncate text-sm leading-5',
                            item.read ? 'text-muted-foreground font-medium' : 'text-foreground font-semibold',
                        )}
                    >
                        {item.title}
                    </span>
                    <span className="text-muted-foreground shrink-0 text-xs leading-5 tabular-nums">{ago(item.at)}</span>
                </span>
                <span className="text-muted-foreground mt-0.5 line-clamp-2 block text-[13px] leading-[18px]">{item.body}</span>
            </span>
        </DropdownMenuItem>
    );

    return (
        <>
            <DropdownMenu onOpenChange={(isOpen) => isOpen && setToast(null)}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="relative size-9 rounded-full"
                        aria-label={unread ? `Notifications, ${unread} non lue${unread > 1 ? 's' : ''}` : 'Notifications'}
                    >
                        <Bell className="size-5" />
                        {unread > 0 && (
                            <span className="bg-brand-yellow text-brand-ink ring-background absolute top-1 right-1 flex h-4 min-w-4 translate-x-1/3 -translate-y-1/3 items-center justify-center rounded-full px-1 text-[10px] leading-none font-bold tabular-nums ring-2">
                                {unread > 9 ? '9+' : unread}
                            </span>
                        )}
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    sideOffset={8}
                    collisionPadding={16}
                    className="flex max-h-[min(560px,var(--radix-dropdown-menu-content-available-height))] w-[min(384px,calc(100vw-2rem))] flex-col p-0"
                >
                    <div className="flex h-12 items-center justify-between gap-2 px-4">
                        <DropdownMenuLabel className="p-0 text-sm font-semibold">Notifications</DropdownMenuLabel>
                        {unread > 0 && (
                            <button
                                type="button"
                                onClick={readAll}
                                className="text-muted-foreground hover:text-foreground focus-visible:ring-ring -mr-2 flex h-8 items-center gap-1.5 rounded-md px-2 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none"
                            >
                                <CheckCheck className="size-4" /> Tout marquer comme lu
                            </button>
                        )}
                    </div>
                    <DropdownMenuSeparator className="m-0" />

                    {items.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 px-6 py-10 text-center">
                            <span className="bg-muted text-muted-foreground flex size-10 items-center justify-center rounded-full">
                                <BellOff className="size-5" />
                            </span>
                            <div className="space-y-1">
                                <p className="text-sm font-medium">Tout est à jour</p>
                                <p className="text-muted-foreground text-xs">Vous serez prévenu ici dès qu'une action vous attend.</p>
                            </div>
                        </div>
                    ) : (
                        <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2">
                            {fresh.length > 0 && (
                                <DropdownMenuGroup>
                                    <DropdownMenuLabel className="text-muted-foreground px-2 pt-1 pb-1 text-[11px] font-semibold tracking-wider uppercase">
                                        Nouvelles
                                    </DropdownMenuLabel>
                                    {fresh.map(row)}
                                </DropdownMenuGroup>
                            )}
                            {earlier.length > 0 && (
                                <DropdownMenuGroup className={fresh.length > 0 ? 'mt-2' : undefined}>
                                    <DropdownMenuLabel className="text-muted-foreground px-2 pt-1 pb-1 text-[11px] font-semibold tracking-wider uppercase">
                                        Plus tôt
                                    </DropdownMenuLabel>
                                    {earlier.map(row)}
                                </DropdownMenuGroup>
                            )}
                        </div>
                    )}

                    {permission === 'default' && (
                        <>
                            <DropdownMenuSeparator className="m-0" />
                            <DropdownMenuItem
                                onSelect={(event) => {
                                    event.preventDefault();
                                    askPermission();
                                }}
                                className="text-muted-foreground m-1 justify-between px-3 py-2.5 text-xs"
                            >
                                Me prévenir aussi quand l'onglet est en arrière-plan
                                <ChevronRight className="size-4" />
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            {toast && (
                <div
                    role="status"
                    aria-live="polite"
                    className="bg-popover text-popover-foreground animate-in fade-in slide-in-from-bottom-2 sm:slide-in-from-top-2 fixed inset-x-4 bottom-4 z-[110] overflow-hidden rounded-xl border shadow-lg sm:inset-x-auto sm:top-[4.5rem] sm:right-6 sm:bottom-auto sm:w-96"
                >
                    <span className="bg-brand-yellow absolute inset-y-0 left-0 w-1" aria-hidden />
                    <div className="flex items-start gap-3 py-3 pr-2 pl-4">
                        <ToneIcon item={toast} />
                        <button
                            type="button"
                            onClick={() => open(toast)}
                            className="focus-visible:ring-ring min-w-0 flex-1 rounded-sm text-left focus-visible:ring-2 focus-visible:outline-none"
                        >
                            <span className="block text-sm leading-5 font-semibold">{toast.title}</span>
                            <span className="text-muted-foreground line-clamp-2 block text-[13px] leading-[18px]">{toast.body}</span>
                            <span className="text-foreground mt-1.5 inline-flex items-center gap-0.5 text-xs font-medium underline-offset-4 hover:underline">
                                Ouvrir <ChevronRight className="size-3.5" />
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setToast(null)}
                            className="text-muted-foreground hover:text-foreground hover:bg-accent focus-visible:ring-ring flex size-8 shrink-0 items-center justify-center rounded-md transition-colors focus-visible:ring-2 focus-visible:outline-none"
                            aria-label="Fermer la notification"
                        >
                            <X className="size-4" />
                        </button>
                    </div>
                </div>
            )}
        </>
    );
}
