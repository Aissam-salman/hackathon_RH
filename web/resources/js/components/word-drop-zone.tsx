import { FileUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const isWord = (file: File) => file.name.toLowerCase().endsWith('.docx');

/**
 * Drag & drop of Word files anywhere on the page: an overlay appears while files are dragged over
 * the window, and dropped .docx files are handed to `onFiles`. The server validates them again.
 */
export function WordDropZone({
    onFiles,
    onRejected,
    multiple = true,
    disabled = false,
    label,
}: {
    onFiles: (files: File[]) => void;
    onRejected?: (message: string) => void;
    multiple?: boolean;
    disabled?: boolean;
    label: string;
}) {
    const [active, setActive] = useState(false);
    const depth = useRef(0);
    const handlers = useRef({ onFiles, onRejected, disabled });
    handlers.current = { onFiles, onRejected, disabled };

    useEffect(() => {
        const hasFiles = (event: DragEvent) => event.dataTransfer?.types.includes('Files') ?? false;

        const enter = (event: DragEvent) => {
            if (!hasFiles(event)) return;
            event.preventDefault();
            if (handlers.current.disabled) return;
            depth.current += 1;
            setActive(true);
        };
        const over = (event: DragEvent) => {
            if (!hasFiles(event)) return;
            event.preventDefault();
            if (event.dataTransfer) event.dataTransfer.dropEffect = handlers.current.disabled ? 'none' : 'copy';
        };
        const leave = (event: DragEvent) => {
            if (!hasFiles(event)) return;
            depth.current = Math.max(0, depth.current - 1);
            if (depth.current === 0) setActive(false);
        };
        const drop = (event: DragEvent) => {
            if (!hasFiles(event)) return;
            // Never let the browser open the file instead.
            event.preventDefault();
            depth.current = 0;
            setActive(false);
            if (handlers.current.disabled) return;

            const all = Array.from(event.dataTransfer?.files ?? []);
            const words = all.filter(isWord);
            if (words.length === 0) {
                handlers.current.onRejected?.('Seuls les fichiers Word .docx sont pris en charge.');
                return;
            }
            // Upload first: it clears previous messages, then warn about the files left out.
            handlers.current.onFiles(multiple ? words.slice(0, 10) : words.slice(0, 1));
            if (words.length < all.length) {
                handlers.current.onRejected?.(`${all.length - words.length} fichier(s) ignoré(s) : seuls les .docx sont pris en charge.`);
            }
        };

        window.addEventListener('dragenter', enter);
        window.addEventListener('dragover', over);
        window.addEventListener('dragleave', leave);
        window.addEventListener('drop', drop);
        return () => {
            window.removeEventListener('dragenter', enter);
            window.removeEventListener('dragover', over);
            window.removeEventListener('dragleave', leave);
            window.removeEventListener('drop', drop);
        };
    }, [multiple]);

    if (!active) return null;

    return (
        <div className="bg-brand-ink/80 pointer-events-none fixed inset-0 z-[90] flex items-center justify-center p-6 backdrop-blur-sm">
            <div className="border-brand-yellow flex w-full max-w-lg flex-col items-center gap-3 rounded-2xl border-4 border-dashed px-8 py-14 text-center text-white">
                <FileUp className="text-brand-yellow size-12" />
                <p className="text-xl font-semibold">{label}</p>
                <p className="text-sm text-white/70">Fichiers Word .docx uniquement{multiple ? ', jusqu’à 10 à la fois' : ''}</p>
            </div>
        </div>
    );
}
