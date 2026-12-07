import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuBadge, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export interface NavSection {
    label?: string;
    items: (NavItem & { badge?: number; tour?: string })[];
}

/** Sidebar sections; an item is active on its own URL and on its sub-pages. */
export function NavMain({ sections }: { sections: NavSection[] }) {
    const page = usePage();
    const path = page.url.split('?')[0];

    return (
        <>
            {sections.map((section, index) => (
                <SidebarGroup key={section.label ?? index} className="px-2 py-1">
                    {section.label && (
                        <SidebarGroupLabel className="text-[10px] tracking-[0.18em] text-white/45 uppercase">{section.label}</SidebarGroupLabel>
                    )}
                    <SidebarMenu>
                        {section.items.map((item) => {
                            const active = path === item.url || path.startsWith(`${item.url}/`);
                            return (
                                <SidebarMenuItem key={item.title} data-tour={item.tour}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={item.title}
                                        className="data-[active=true]:shadow-[inset_3px_0_0_var(--color-brand-yellow)]"
                                    >
                                        <Link href={item.url} prefetch>
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                    {item.badge ? (
                                        <SidebarMenuBadge className="bg-brand-yellow text-brand-ink rounded-full px-1.5 text-[11px] font-semibold">
                                            {item.badge}
                                        </SidebarMenuBadge>
                                    ) : null}
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
