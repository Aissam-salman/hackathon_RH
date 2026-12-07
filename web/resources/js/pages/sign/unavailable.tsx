import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { Head } from '@inertiajs/react';
import { LinkIcon } from 'lucide-react';

export default function SignUnavailable() {
    return (
        <PublicLayout>
            <Head title="Lien indisponible" />
            <Card className="mx-auto max-w-lg">
                <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                    <LinkIcon className="text-muted-foreground size-12" />
                    <h1 className="text-xl font-semibold">Ce lien n'est plus valable</h1>
                    <p className="text-muted-foreground">
                        Il a déjà été utilisé, a expiré, ou a été remplacé par un nouvel envoi. Aucune décision ne peut être enregistrée avec ce lien.
                    </p>
                    <p className="text-muted-foreground text-sm">Si vous devez encore signer, demandez un nouveau lien au service RH.</p>
                </CardContent>
            </Card>
        </PublicLayout>
    );
}
