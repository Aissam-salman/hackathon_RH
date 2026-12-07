<?php

namespace App\Pdf;

use Carbon\Carbon;
use NumberFormatter;

/** Human-readable answers for the PDF, mirroring the web renderer (resources/js/components/form-renderer/format.ts). */
final class ValueFormatter
{
    /**
     * @param  array<string, mixed>  $field
     * @param  array<int, array<string, mixed>>  $attachments  keyed by attachment id
     */
    public static function format(array $field, mixed $value, array $attachments = []): string
    {
        // Narrow no-break spaces (French number format) are not in every PDF font: use regular no-break spaces.
        return str_replace("\u{202F}", "\u{00A0}", self::raw($field, $value, $attachments));
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<int, array<string, mixed>>  $attachments
     */
    private static function raw(array $field, mixed $value, array $attachments): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        return match ($field['type']) {
            'boolean' => $value ? 'Oui' : 'Non',
            'money' => (new NumberFormatter('fr_FR', NumberFormatter::CURRENCY))->formatCurrency((float) $value, 'EUR'),
            'number' => (new NumberFormatter('fr_FR', NumberFormatter::DECIMAL))->format((float) $value),
            'date' => rescue(fn () => Carbon::parse($value)->locale('fr')->isoFormat('LL'), (string) $value, false),
            'choice' => implode(', ', array_map(
                fn ($v) => collect($field['options'] ?? [])->firstWhere('value', $v)['label'] ?? (string) $v,
                (array) $value,
            )),
            'file' => implode(', ', array_map(fn ($id) => $attachments[(int) $id]['name'] ?? "pièce jointe n°{$id}", (array) $value)),
            'table' => '', // rendered as a table by the view
            default => (string) $value,
        };
    }
}
