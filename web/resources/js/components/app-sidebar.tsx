import { NavMain, type NavSection } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { Link, usePage } from '@inertiajs/react';
import { Archive, BookUser, FilePlus2, FolderOpen, LayoutDashboard, LibraryBig } from 'lucide-react';
import AppLogo from './app-logo';

interface NavProps {
    nav: {
        reviews: boolean;
        templates: boolean;
        catalog: boolean;
        counts: { reviews: number; drafts: number; templates: number };
    } | null;
    [key: string]: unknown;
}

export function AppSidebar() {
    const { nav } = usePage<NavProps>().props;
    const counts = nav?.counts ?? { reviews: 0, drafts: 0, templates: 0 };

    // HR runs processes from templates; everyone else only follows their own dossiers.
    const isHr = nav?.templates ?? false;
    const sections: NavSection[] = [
        {
            items: isHr
                ? [
                      { title: 'Tableau de bord', url: '/dashboard', icon: LayoutDashboard },
                      { title: 'Processus en cours', url: '/dossiers', icon: FolderOpen, badge: counts.reviews },
                      { title: 'Historique', url: '/historique', icon: Archive },
                      { title: 'Modèles', url: '/templates', icon: LibraryBig, badge: counts.templates },
                      { title: 'Annuaire', url: '/annuaire', icon: BookUser },
                  ]
                : [
                      { title: 'Tableau de bord', url: '/dashboard', icon: LayoutDashboard },
                      ...(nav?.catalog ? [{ title: 'Formulaires', url: '/formulaires', icon: FilePlus2 }] : []),
                      { title: 'Dossiers', url: '/dossiers', icon: FolderOpen, badge: counts.drafts + counts.reviews },
                      { title: 'Historique', url: '/historique', icon: Archive },
                  ],
        },
    ];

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
