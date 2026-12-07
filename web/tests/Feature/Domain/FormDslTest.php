<?php

namespace Tests\Feature\Domain;

use App\Forms\FormSchema;
use App\Forms\RulesBuilder;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class FormDslTest extends TestCase
{
    private function rh1(): array
    {
        return json_decode(file_get_contents(database_path('seeders/templates/rh1.json')), true);
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'request_date' => '2026-12-07',
            'job_title' => 'Développeur',
            'department' => 'IT',
            'manager' => 'Jane Doe',
            'location' => 'Paris',
            'is_new_position' => false,
            'is_replacement' => false,
            'contract_type' => 'cdi',
            'start_date' => '2027-01-15',
            'status' => 'cadre',
            'missions' => 'Développer des formulaires.',
            'fixed_salary' => 45000,
            'requester_name' => 'Jane Doe',
        ], $overrides);
    }

    private function validate(array $data, ?array $schema = null): \Illuminate\Validation\Validator
    {
        $schema ??= $this->rh1()['schema'];

        return Validator::make($data, RulesBuilder::rules($schema, $data), [], RulesBuilder::attributes($schema));
    }

    public function test_accepts_a_complete_rh1_submission(): void
    {
        $this->assertTrue($this->validate($this->data())->passes());
    }

    public function test_blocks_a_missing_required_value(): void
    {
        $this->assertSame(['job_title'], $this->validate($this->data(['job_title' => '']))->errors()->keys());
    }

    public function test_replacement_fields_depend_on_the_replacement_answer(): void
    {
        $this->assertTrue($this->validate($this->data(['is_replacement' => false]))->passes());

        $this->assertEqualsCanonicalizing(
            ['replaced_person_name', 'replaced_person_salary'],
            $this->validate($this->data(['is_replacement' => true]))->errors()->keys(),
        );

        $this->assertTrue($this->validate($this->data([
            'is_replacement' => true,
            'replaced_person_name' => 'John Smith',
            'replaced_person_salary' => 40000,
        ]))->passes());
    }

    public function test_hidden_field_values_are_dropped(): void
    {
        $validated = $this->validate($this->data(['replaced_person_name' => 'Ghost']))->validated();

        $this->assertArrayNotHasKey('replaced_person_name', $validated);
    }

    public function test_duration_is_required_only_for_fixed_term_and_interim(): void
    {
        $this->assertSame(['contract_duration'], $this->validate($this->data(['contract_type' => 'cdd']))->errors()->keys());
        $this->assertTrue($this->validate($this->data(['contract_type' => 'stage']))->passes());
    }

    public function test_rejects_a_choice_outside_document_options(): void
    {
        $this->assertSame(['contract_type'], $this->validate($this->data(['contract_type' => 'freelance']))->errors()->keys());
    }

    public function test_confirmed_rh1_template_has_no_publication_blockers(): void
    {
        $definition = $this->rh1();

        $this->assertSame([], FormSchema::publicationBlockers($definition['schema'], $definition['workflow']));
    }

    public function test_only_structure_and_signing_circuit_block_publication(): void
    {
        $schema = ['version' => 1, 'title' => 'T', 'sections' => [['id' => 's', 'title' => 'S', 'fields' => [
            ['id' => 'a', 'label' => 'A', 'type' => 'text', 'required' => 'unknown'],
            ['id' => 'b', 'label' => 'B', 'type' => 'choice', 'required' => 'required', 'multiple' => null, 'options' => [['value' => 'x', 'label' => 'X']]],
            ['id' => 'c', 'label' => 'C', 'type' => 'text', 'required' => 'optional', 'certainty' => 'uncertain'],
            ['id' => 'd', 'label' => 'D', 'type' => 'text', 'required' => 'optional', 'visible_if' => ['field' => 'zzz', 'op' => 'filled']],
        ]]]];
        $workflow = ['steps' => [
            ['role_label' => 'DRH', 'kind' => null, 'signer_source' => 'preset', 'signer' => ['name' => 'Franck', 'email' => null], 'confirmed' => false],
        ]];

        $blockers = FormSchema::publicationBlockers($schema, $workflow);
        $text = implode("\n", $blockers);

        // Fields are decided by the analysis: only structure and the signing circuit block publication.
        $this->assertCount(4, $blockers);
        foreach (['« zzz »', "signature ou d'une validation", 'à confirmer', 'adresse e-mail'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        foreach (['« A »', 'unique ou multiple', 'élément incertain'] as $needle) {
            $this->assertStringNotContainsString($needle, $text);
        }
    }

    public function test_fixed_row_tables_like_the_training_evaluation_grid(): void
    {
        $schema = ['version' => 1, 'title' => 'Eval', 'sections' => [['id' => 's', 'title' => 'S', 'fields' => [[
            'id' => 'grid', 'label' => 'Évaluation', 'type' => 'table', 'required' => 'required',
            'rows' => ['Accueil', 'Salle'],
            'columns' => [
                ['id' => 'rating', 'label' => 'Note', 'type' => 'choice', 'required' => 'required', 'multiple' => false,
                    'options' => [['value' => '1', 'label' => 'Très insatisfait'], ['value' => '4', 'label' => 'Très satisfait']]],
                ['id' => 'remarks', 'label' => 'Remarques', 'type' => 'text'],
            ],
        ]]]]];

        $this->assertTrue($this->validate(['grid' => [['rating' => '4'], ['rating' => '1', 'remarks' => 'Froide']]], $schema)->passes());
        $this->assertSame(['grid'], $this->validate(['grid' => [['rating' => '4']]], $schema)->errors()->keys());
        $this->assertSame(['grid.0.rating'], $this->validate(['grid' => [['rating' => '9'], ['rating' => '1']]], $schema)->errors()->keys());
    }
}
