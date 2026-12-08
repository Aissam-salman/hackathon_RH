import { BrandLogo, BrandMark } from '@/components/brand-logo';

export default function AppLogo() {
    return (
        <>
            <BrandMark className="hidden group-data-[collapsible=icon]:flex" />
            <div className="flex flex-col gap-1 group-data-[collapsible=icon]:hidden">
                <BrandLogo className="h-7" />
                <span className="text-brand-silver text-[10px] font-semibold tracking-[0.2em] uppercase">Formulaires RH</span>
            </div>
        </>
    );
}
