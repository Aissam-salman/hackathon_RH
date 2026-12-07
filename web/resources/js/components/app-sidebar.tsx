import { NavMain, type NavSection } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { Link, usePage } from '@inertiajs/react';
import { ClipboardCheck, FolderOpen, LayoutDashboard, LibraryBig } from 'lucide-react';
import AppLogo from './app-logo';

interface NavProps {
    nav: {
        reviews: boolean;
        templates: boolean;
        counts: { reviews: number; drafts: number; templates: number };
    } | null;
    [key: string]: unknown;
}

export function AppSidebar() {
    const { nav } = usePage<NavProps>().props;
    const counts = nav?.counts ?? { reviews: 0, drafts: 0, templates: 0 };

    const sections: NavSection[] = [
        {
            items: [
                { title: 'Tableau de bord', url: '/dashboard', icon: LayoutDashboard },
                // Creating a dossier starts from this page ("Nouveau dossier"), so there is a single entry.
                { title: 'Dossiers', url: '/dossiers', icon: FolderOpen, badge: counts.drafts },
            ],
        },
    ];

    if (nav?.reviews) {
        sections.push({ label: 'Validation', items: [{ title: 'À valider', url: '/reviews', icon: ClipboardCheck, badge: counts.reviews }] });
    }

    if (nav?.templates) {
        sections.push({ label: 'Administration', items: [{ title: 'Modèles', url: '/templates', icon: LibraryBig, badge: counts.templates }] });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="border-sidebar-border border-b pb-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-transparent">
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="pt-2">
                <NavMain sections={sections} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
