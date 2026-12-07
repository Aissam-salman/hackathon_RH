import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { Head } from '@inertiajs/react';
import { CheckCircle2, XCircle } from 'lucide-react';

export default function SignDone({ result }: { result: { signed: boolean; role_label: string; reference: string } }) {
    return (
        <PublicLayout>
            <Head title="Décision enregistrée" />
            <Card className="mx-auto max-w-lg">
                <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                    {result.signed ? <CheckCircle2 className="size-12 text-emerald-600" /> : <XCircle className="size-12 text-red-600" />}
                    <h1 className="text-xl font-semibold">{result.signed ? 'Signature enregistrée' : 'Refus enregistré'}</h1>
                    <p className="text-muted-foreground">
                        Votre décision en tant que {result.role_label} sur le dossier {result.reference} a été enregistrée.
                        {result.signed ? " L'étape suivante du circuit a été déclenchée." : ' Le demandeur en a été informé.'}
                    </p>
                    <p className="text-muted-foreground text-sm">Vous pouvez fermer cette page.</p>
                </CardContent>
            </Card>
        </PublicLayout>
    );
}
