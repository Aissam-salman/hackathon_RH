<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Directory of signers by role (DRH, DAF, Directeur, Manager…). Steps and validations are
 * pre-filled from it; signatures keep a copy of name and e-mail, so editing it never alters past dossiers.
 */
class ContactController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-templates');

        return Inertia::render('contacts/index', [
            'contacts' => Contact::orderBy('job_title')->orderBy('name')->get(['id', 'name', 'email', 'job_title']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $contact = Contact::create($this->validated($request));

        return back()->with('success', "{$contact->name} a été ajouté(e) à l'annuaire.");
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $contact->update($this->validated($request, $contact));

        return back()->with('success', 'Annuaire mis à jour. Les prochains dossiers utiliseront ces coordonnées.');
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $contact->delete();

        return back()->with('success', "{$contact->name} a été retiré(e) de l'annuaire.");
    }

    /** @return array{name: string, email: string, job_title: string} */
    private function validated(Request $request, ?Contact $contact = null): array
    {
        return $request->validate([
            'job_title' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('contacts', 'email')->ignore($contact)],
        ], [], ['job_title' => 'rôle', 'name' => 'nom', 'email' => 'e-mail']);
    }
}
