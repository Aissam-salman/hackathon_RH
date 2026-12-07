<?php

namespace App\Import;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Imagick;
use Throwable;

/**
 * Renders a Word document as page images (Word → PDF with Gotenberg/LibreOffice, PDF → PNG with Imagick).
 * The images let the LLM see the layout of the form and are shown next to the editor during review.
 * Rendering is best effort: on failure the analysis continues on the extracted text alone.
 */
class DocumentRenderer
{
    public const MAX_PAGES = 4;

    /**
     * Lighter copy of a page for the LLM: grayscale JPEG, 900 px wide. Layout stays readable
     * while the image costs far fewer tokens than the full-colour PNG shown in the review screen.
     */
    public function forLlm(string $png): string
    {
        try {
            $image = new Imagick;
            $image->readImageBlob($png);
            if ($image->getImageWidth() > 900) {
                $image->thumbnailImage(900, 0);
            }
            $image->transformImageColorspace(Imagick::COLORSPACE_GRAY);
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(70);
            $image->stripImage();

            return $image->getImageBlob();
        } catch (Throwable) {
            return $png;
        }
    }

    /**
     * @return list<string> PNG binaries, one per page
     */
    public function render(string $docxPath, string $fileName = 'document.docx'): array
    {
        $url = config('services.gotenberg.url');
        if (! $url) {
            return [];
        }

        try {
            $response = Http::timeout(60)
                ->attach('files', fopen($docxPath, 'r'), preg_replace('/[^A-Za-z0-9._-]+/', '_', $fileName))
                ->post(rtrim($url, '/').'/forms/libreoffice/convert');

            if ($response->failed()) {
                Log::warning('Word rendering failed', ['status' => $response->status()]);

                return [];
            }

            // Read each page on its own: flattening layers while iterating one Imagick object loops forever.
            $pdf = tempnam(sys_get_temp_dir(), 'form').'.pdf';
            file_put_contents($pdf, $response->body());

            try {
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
            } finally {
                @unlink($pdf);
            }

            return $pages;
        } catch (Throwable $e) {
            Log::warning('Word rendering failed', ['error' => $e->getMessage()]);

            return [];
        }
    }
}
