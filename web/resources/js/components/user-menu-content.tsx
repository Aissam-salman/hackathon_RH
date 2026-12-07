import { startHrTutorial } from '@/components/hr-tutorial';
import { isHr, startTour } from '@/components/onboarding-tour';
import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type SharedData, type User } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Compass, GraduationCap, LogOut, Settings } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();
    const hr = isHr(usePage<SharedData>().props.auth.roles);

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                        <Settings className="mr-2" />
                        Paramètres
                    </Link>
                </DropdownMenuItem>
                {hr ? (
                    <DropdownMenuItem onSelect={() => startHrTutorial()}>
                        <GraduationCap className="mr-2" />
                        Tutoriel : créer un formulaire
                    </DropdownMenuItem>
                ) : (
                    <DropdownMenuItem onSelect={() => startTour()}>
                        <Compass className="mr-2" />
                        Visite guidée
                    </DropdownMenuItem>
                )}
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link className="block w-full" method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="mr-2" />
                    Se déconnecter
                </Link>
            </DropdownMenuItem>
        </>
    );
}
