<?php

namespace App\Import;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

/**
 * Extracts the useful text and structure of a .docx (CDC 4.1): paragraphs, tables with their
 * cells (merges noted), checkboxes and form fields, in reading order. The output is a compact
 * line-based text that keeps label/cell associations, used both as LLM input and as the
 * "source" shown to the admin during review.
 */
final class DocxExtractor
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const MC = 'http://schemas.openxmlformats.org/markup-compatibility/2006';

    private DOMXPath $xpath;

    private int $tableCount = 0;

    /**
     * Splits an extracted text into one chunk per form when the document holds several
     * (e.g. "Rh9 – Demande" then "Rh10 – Evaluation"), so that each form gets its own,
     * complete LLM analysis instead of being merged or dropped (CDC 4.1).
     *
     * A form title is a top-level line (outside tables) starting with a form code such as "Rh10".
     *
     * @return list<array{title: string, text: string}>
     */
    public static function splitForms(string $text): array
    {
        $lines = explode("\n", $text);
        $starts = [];

        foreach ($lines as $i => $line) {
            if (preg_match('/^(rh|form(ulaire)?)\s*\d+\b/iu', $line)) {
                $starts[] = $i;
            }
        }

        if (count($starts) < 2) {
            return [['title' => trim($lines[$starts[0] ?? 0] ?? ''), 'text' => $text]];
        }

        $chunks = [];
        foreach ($starts as $n => $start) {
            $from = $n === 0 ? 0 : $start;
            $to = $starts[$n + 1] ?? count($lines);
            $chunks[] = [
                'title' => trim($lines[$start]),
                'text' => trim(implode("\n", array_slice($lines, $from, $to - $from))),
            ];
        }

        return $chunks;
    }

    /** Uncompressed size above which the document is refused (protects against zip bombs). */
    public const MAX_XML_BYTES = 20 * 1024 * 1024;

    public function extract(string $path): string
    {
        // Password-protected Word files and old .doc files are OLE containers, not zip archives.
        if (@file_get_contents($path, false, null, 0, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw new InvalidDocument('Ce document est protégé par un mot de passe ou enregistré dans l\'ancien format .doc : ouvrez-le dans Word et enregistrez-le en .docx, sans mot de passe.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new InvalidDocument('Le fichier est endommagé ou n\'est pas un document Word (.docx) : ouvrez-le dans Word, enregistrez-le à nouveau, puis réessayez.');
        }

        $stat = $zip->statName('word/document.xml');
        if ($stat !== false && $stat['size'] > self::MAX_XML_BYTES) {
            $zip->close();
            throw new InvalidDocument('Le document est trop volumineux pour être analysé.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new InvalidDocument('Le fichier ne contient pas de document Word (word/document.xml manquant) : il est peut-être endommagé.');
        }

        // Word never writes a DOCTYPE: one here can only be an entity-expansion or XXE attempt.
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new InvalidDocument('Le contenu du document Word est corrompu.');
        }

        $dom = new DOMDocument;
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
            throw new InvalidDocument('Le contenu du document Word est corrompu.');
        }

        $this->xpath = new DOMXPath($dom);
        $this->xpath->registerNamespace('w', self::W);
        $this->xpath->registerNamespace('mc', self::MC);
        $this->tableCount = 0;

        $body = $this->xpath->query('/w:document/w:body')->item(0);
        $lines = $body ? $this->blocks($body, 0) : [];
        $text = trim(implode("\n", $lines));

        if (preg_replace('/[\s☐|]+/u', '', $text) === '') {
            throw new InvalidDocument('Le document Word est vide.');
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private function blocks(DOMNode $container, int $depth): array
    {
        $lines = [];
        $indent = str_repeat('  ', $depth);

        foreach ($container->childNodes as $node) {
            if (! $node instanceof DOMElement || $node->namespaceURI !== self::W) {
                continue;
            }

            if ($node->localName === 'p') {
                $text = $this->paragraphText($node);
                if ($text !== '') {
                    $lines[] = $indent.$text;
                }
            } elseif ($node->localName === 'tbl') {
                array_push($lines, ...$this->table($node, $depth));
            } elseif ($node->localName === 'sdt') {
                $content = $this->xpath->query('w:sdtContent', $node)->item(0);
                if ($content) {
                    array_push($lines, ...$this->blocks($content, $depth));
                }
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function table(DOMElement $table, int $depth): array
    {
        $indent = str_repeat('  ', $depth);
        $number = ++$this->tableCount;
        $lines = ["{$indent}[Tableau {$number}]"];

        foreach ($this->xpath->query('w:tr', $table) as $r => $row) {
            $cells = [];

            foreach ($this->xpath->query('w:tc|w:sdt/w:sdtContent/w:tc', $row) as $cell) {
                $span = (int) ($this->xpath->query('w:tcPr/w:gridSpan/@w:val', $cell)->item(0)?->nodeValue ?? 1);
                $vMerge = $this->xpath->query('w:tcPr/w:vMerge', $cell)->item(0);
                $continuesMerge = $vMerge instanceof DOMElement && $vMerge->getAttributeNS(self::W, 'val') !== 'restart';

                $nested = $this->xpath->query('.//w:tbl', $cell)->length > 0;
                $content = $nested
                    ? "\n".implode("\n", $this->blocks($cell, $depth + 2))
                    : trim(implode(' / ', array_filter(array_map(
                        fn (DOMElement $p) => $this->paragraphText($p),
                        iterator_to_array($this->xpath->query('w:p|w:sdt/w:sdtContent/w:p', $cell)),
                    ), fn (string $t) => $t !== '')));

                $label = $continuesMerge ? '(fusionnée avec la cellule au-dessus)' : ($content === '' ? '(vide)' : $content);
                $cells[] = $span > 1 ? "{$label} {sur {$span} colonnes}" : $label;
            }

            $lines[] = $indent.'  L'.($r + 1).': '.implode(' | ', $cells);
        }

        $lines[] = "{$indent}[Fin du tableau {$number}]";

        return $lines;
    }

    private function paragraphText(DOMElement $paragraph): string
    {
        $text = '';
        $inField = false;

        // Text runs in reading order; skip mc:Fallback copies of text boxes to avoid duplicates.
        $nodes = $this->xpath->query('.//w:t[not(ancestor::mc:Fallback)]|.//w:tab[not(ancestor::mc:Fallback)]|.//w:br[not(ancestor::mc:Fallback)]|.//w:instrText|.//w:fldChar', $paragraph);

        foreach ($nodes as $node) {
            switch ($node->localName) {
                case 't':
                    $text .= $node->textContent;
                    break;
                case 'tab':
                    $text .= ' ';
                    break;
                case 'br':
                    $text .= ' / ';
                    break;
                case 'instrText':
                    if (preg_match('/FORM(TEXT|CHECKBOX|DROPDOWN)/', $node->textContent, $m)) {
                        $text .= match ($m[1]) {
                            'TEXT' => '[zone de saisie]',
                            'CHECKBOX' => '☐',
                            default => '[liste déroulante]',
                        };
                        $inField = true;
                    }
                    break;
                case 'fldChar':
                    if ($node instanceof DOMElement && $node->getAttributeNS(self::W, 'fldCharType') === 'end') {
                        $inField = false;
                    }
                    break;
            }
        }

        // Collapse whitespace but keep checkbox glyphs readable.
        return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $text));
    }
}
