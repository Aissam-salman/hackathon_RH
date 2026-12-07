<?php

namespace App\Signing;

use App\Models\Contact;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Who holds each signing role (DRH, DAF, Directeur, Manager…), set once by HR in the directory.
 * Roles rarely change, so steps are pre-filled from here and stay editable.
 */
final class RoleDirectory
{
    /** Common ways the same role is written in HR forms. */
    private const SYNONYMS = [
        'responsable_hierarchique' => 'manager',
        'n_1' => 'manager',
        'superieur_hierarchique' => 'manager',
        'directeur_des_ressources_humaines' => 'drh',
        'directrice_des_ressources_humaines' => 'drh',
        'directeur_administratif_et_financier' => 'daf',
        'directrice_administrative_et_financiere' => 'daf',
        'direction' => 'directeur',
        'directrice' => 'directeur',
    ];

    /** @var Collection<int, Contact>|null */
    private ?Collection $contacts = null;

    /**
     * The contact holding the role named in a step label ("Validation DRH / Signature DRH" → DRH).
     * When several people hold that role, the one named in the document wins.
     */
    public function match(string $roleLabel, ?string $preferredName = null): ?Contact
    {
        $label = '_'.self::canonical($roleLabel).'_';
        $candidates = [];
        $bestLength = 0;

        foreach ($this->contacts() as $contact) {
            $role = self::canonical((string) $contact->job_title);
            if ($role === '' || ! str_contains($label, "_{$role}_")) {
                continue;
            }
            if (strlen($role) > $bestLength) {
                [$candidates, $bestLength] = [[], strlen($role)];
            }
            if (strlen($role) === $bestLength) {
                $candidates[] = $contact;
            }
        }

        if ($preferredName) {
            foreach ($candidates as $contact) {
                if (mb_strtolower(trim($contact->name)) === mb_strtolower(trim($preferredName))) {
                    return $contact;
                }
            }
        }

        return $candidates[0] ?? null;
    }

    private static function canonical(string $text): string
    {
        $slug = Str::of(Str::ascii($text))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

        foreach (self::SYNONYMS as $from => $to) {
            $slug = preg_replace('/(^|_)'.$from.'(_|$)/', '$1'.$to.'$2', $slug);
        }

        return $slug;
    }

    /** @return Collection<int, Contact> */
    private function contacts(): Collection
    {
        return $this->contacts ??= Contact::whereNotNull('job_title')->where('job_title', '!=', '')->get();
    }
}
