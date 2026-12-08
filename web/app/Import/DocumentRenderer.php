<?php

namespace App\Import;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Imagick;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Renders a Word document as page images: LibreOffice converts it to PDF (started on demand,
 * nothing stays in memory between analyses), then Imagick rasterizes the pages.
 * The images let the LLM see the layout of the form and are shown next to the editor during review.
 * Rendering is best effort: without LibreOffice, or on failure, the analysis uses the extracted text only.
 */
class DocumentRenderer
{
    public const MAX_PAGES = 4;

    /** Whether page screenshots can be produced on this machine. */
    public function available(): bool
    {
        return (bool) config('services.word_screenshots.enabled') && $this->binary() !== null;
    }

    /**
     * @return list<string> PNG binaries, one per page
     */
    public function render(string $docxPath, string $fileName = 'document.docx'): array
    {
        if (! $this->available()) {
            return [];
        }

        // LibreOffice instances started at the same moment sometimes fail even with separate profiles:
        // run one conversion at a time across workers (a few seconds each), and retry once.
        $lock = fopen(storage_path('app/render.lock'), 'c');
        try {
            if ($lock !== false) {
                flock($lock, LOCK_EX);
            }
            $pages = $this->convert($docxPath, $fileName);

            return $pages !== [] ? $pages : $this->convert($docxPath, $fileName);
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function convert(string $docxPath, string $fileName): array
    {
        // Each conversion gets its own working dir and LibreOffice profile.
        $work = storage_path('app/tmp/render-'.Str::random(12));
        File::ensureDirectoryExists($work);

        try {
            $source = "{$work}/document.docx";
            File::copy($docxPath, $source);

            $process = new Process([
                $this->binary(),
                "-env:UserInstallation=file://{$work}/profile",
                '--headless', '--norestore', '--nolockcheck',
                '--convert-to', 'pdf', '--outdir', $work, $source,
            ], $work, ['HOME' => $work]);
            $process->setTimeout(90)->run();

            $pdf = "{$work}/document.pdf";
            if (! $process->isSuccessful() || ! is_file($pdf)) {
                Log::warning('Word rendering failed', [
                    'file' => $fileName,
                    'exit' => $process->getExitCode(),
                    // Skip LibreOffice's harmless Java warning to keep the real cause.
                    'error' => Str::limit(trim(preg_replace('/^Warning: failed to launch javaldx.*$/m', '', $process->getErrorOutput().$process->getOutput()) ?? ''), 500),
                ]);

                return [];
            }

            return $this->rasterize($pdf);
        } catch (Throwable $e) {
            Log::warning('Word rendering failed', ['file' => $fileName, 'error' => $e->getMessage()]);

            return [];
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Lighter copy of a page for the LLM. Image tokens depend on pixel size, so the page is scaled
     * down to 768 px wide (one standard vision tile across) and reduced to 16 grays: forms are line
     * art, the layout stays perfectly readable and the PNG stays small.
     */
    public function forLlm(string $png): string
    {
        try {
            $image = new Imagick;
            $image->readImageBlob($png);
            if ($image->getImageWidth() > 768) {
                $image->thumbnailImage(768, 0);
            }
            $image->transformImageColorspace(Imagick::COLORSPACE_GRAY);
            $image->quantizeImage(16, Imagick::COLORSPACE_GRAY, 0, false, false);
            $image->setImageFormat('png');
            $image->stripImage();

            return $image->getImageBlob();
        } catch (Throwable) {
            return $png;
        }
    }

    /**
     * @return list<string>
     */
    private function rasterize(string $pdf): array
    {
        // Read each page on its own: flattening layers while iterating one Imagick object loops forever.
        $probe = new Imagick;
        $probe->pingImage($pdf);
        $count = min($probe->getNumberImages(), self::MAX_PAGES);
        $probe->clear();

        $pages = [];
        for ($i = 0; $i < $count; $i++) {
            $page = new Imagick;
            $page->setResolution(110, 110);
            $page->readImage("{$pdf}[{$i}]");
            $page->setImageBackgroundColor('white');
            $flat = $page->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $flat->setImageFormat('png');
            $pages[] = $flat->getImageBlob();
            $flat->clear();
            $page->clear();
        }

        return $pages;
    }

    private function binary(): ?string
    {
        $configured = config('services.word_screenshots.binary');

        return $configured && is_executable($configured)
            ? $configured
            : (new ExecutableFinder)->find($configured ?: 'soffice') ?? (new ExecutableFinder)->find('libreoffice');
    }
}
