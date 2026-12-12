<?php

namespace Tests\Feature\Species;

use App\Models\MangroveSpecies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsApiIdentity;
use Tests\TestCase;

class SpeciesReferenceTest extends TestCase
{
    use BuildsApiIdentity, RefreshDatabase;

    public function test_it_searches_the_shared_catalog_and_paginates_in_name_order(): void
    {
        MangroveSpecies::create(['scientific_name' => 'Rhizophora mucronata', 'local_name' => 'Bakhaw babae']);
        MangroveSpecies::create(['scientific_name' => 'Rhizophora apiculata', 'common_name' => 'Tall-stilt mangrove', 'local_name' => 'Bakhaw lalaki']);
        MangroveSpecies::create(['scientific_name' => 'Rhizophora stylosa', 'local_name' => 'Bakhaw', 'is_active' => false]);

        $reader = $this->apiIdentity(['results.read']);
        $this->withToken($reader['token'])->getJson('/api/v1/species?search=BAKHAW&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.scientific_name', 'Rhizophora apiculata');
        $this->getJson('/api/v1/species?search=STILT')->assertOk()
            ->assertJsonPath('data.0.scientific_name', 'Rhizophora apiculata');
        $this->getJson('/api/v1/species?search=stylosa&status=archived')->assertOk()
            ->assertJsonPath('data.0.is_active', false);
        $this->getJson('/api/v1/species?search=%25')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/species?status=all&sort=desc')->assertOk()
            ->assertJsonPath('data.0.scientific_name', 'Rhizophora stylosa');
    }

    public function test_archived_details_retain_associated_growth_models(): void
    {
        $species = MangroveSpecies::create(['scientific_name' => 'Rhizophora apiculata', 'is_active' => false]);
        $model = $species->growthModels()->create([
            'model_name' => 'Fixture model', 'formula_type' => 'lookup_table', 'formula_expression' => 'stored expression',
            'source_reference' => 'Fixture reference', 'confidence_notes' => 'Fixture domain', 'is_active' => false,
        ]);
        $reader = $this->apiIdentity(['results.read']);
        $this->withToken($reader['token'])->getJson('/api/v1/species/'.$species->species_id)
            ->assertOk()->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.growth_models.0.growth_model_id', $model->growth_model_id)
            ->assertJsonPath('data.growth_models.0.formula_expression', 'stored expression');
    }

    public function test_it_requires_authentication_and_results_permission(): void
    {
        $this->getJson('/api/v1/species')->assertUnauthorized();
        $actor = $this->apiIdentity([]);
        $this->withToken($actor['token'])->getJson('/api/v1/species')->assertForbidden();
    }
}
