<?php

namespace Tests\Feature\Species;

use App\Models\MangroveSpecies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_specialists_can_manage_unreferenced_species_and_changes_are_audited(): void
    {
        $reader = $this->apiIdentity(['results.read'], 'reader-');
        $manager = $this->apiIdentity(['results.read', 'species.manage'], 'manager-');
        $input = ['scientific_name' => '  Sample   species  ', 'description' => '<script>bad()</script>## Overview'];
        $this->withToken($reader['token'])->postJson('/api/v1/species', $input)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $created = $this->withToken($manager['token'])->postJson('/api/v1/species', $input)->assertCreated()
            ->assertJsonPath('data.scientific_name', 'Sample species');
        $id = $created->json('data.species_id');
        $this->assertStringNotContainsString('<script>', $created->json('data.description'));
        $uri = '/api/v1/species/'.$id;
        $this->postJson('/api/v1/species', ['scientific_name' => 'sample SPECIES'])->assertUnprocessable();
        $this->patchJson($uri, ['typical_growth_rate_cm_per_year' => -0.01])->assertUnprocessable();
        $this->patchJson($uri, ['local_name' => 'Fixture name', 'typical_growth_rate_cm_per_year' => 12.34])
            ->assertOk()->assertJsonPath('data.typical_growth_rate_cm_per_year', '12.34');
        $this->deleteJson($uri, ['confirm_name' => 'Sample species'])->assertConflict();
        $this->patchJson($uri, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->patchJson($uri, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $this->patchJson($uri, ['is_active' => false])->assertOk();
        $this->deleteJson($uri, ['confirm_name' => 'Other'])->assertUnprocessable();
        $this->deleteJson($uri, ['confirm_name' => 'Sample species'])->assertOk();
        $this->getJson($uri)->assertNotFound();
        foreach (['create', 'update', 'archive', 'restore', 'delete'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => 'species.'.$action, 'record_id' => $id, 'user_id' => $manager['actor_id']]);
        }
    }

    public function test_foreign_keys_and_model_names_protect_catalog_history(): void
    {
        $manager = $this->apiIdentity(['results.read', 'species.manage']);
        $referenced = MangroveSpecies::create(['scientific_name' => 'Sample history', 'is_active' => false]);
        $referenced->growthModels()->create([
            'model_name' => 'Fixture model', 'formula_type' => 'custom', 'formula_expression' => 'stored expression',
            'source_reference' => 'Fixture source',
        ]);
        $mapped = MangroveSpecies::create(['scientific_name' => 'Nypa fruticans', 'is_active' => false]);
        $this->withToken($manager['token'])->deleteJson('/api/v1/species/'.$referenced->species_id, ['confirm_name' => 'Sample history'])
            ->assertConflict()->assertJsonPath('error.message', 'Scientific records still reference this species. Keep it archived.');
        $this->deleteJson('/api/v1/species/'.$mapped->species_id, ['confirm_name' => 'Nypa fruticans'])->assertConflict();
        $this->patchJson('/api/v1/species/'.$mapped->species_id, ['scientific_name' => 'Nypa renamed'])->assertConflict();
        $this->assertDatabaseCount('mangrove_species', 2);
    }

    public function test_photo_manifest_retains_provenance_and_controls_served_content(): void
    {
        Storage::fake('local');
        $record = MangroveSpecies::create(['scientific_name' => 'Sample photograph', 'is_active' => false]);
        $uri = '/api/v1/species/'.$record->species_id;
        $manager = $this->apiIdentity(['results.read', 'species.manage']);
        $this->withToken($manager['token'])->getJson($uri.'/photos')->assertOk()->assertJsonCount(0, 'data');
        $metadata = [
            'description' => 'Fixture image', 'structure' => 'leaves', 'photographer' => 'Fixture Photographer',
            'copyright_holder' => 'Fixture Photographer', 'source_url' => 'https://example.test/original',
            'license' => 'CC BY', 'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
            'attribution' => 'Fixture attribution', 'accessed_on' => '2026-12-12',
        ];
        $this->postJson($uri.'/photos', $metadata + ['image' => UploadedFile::fake()->createWithContent('malformed.png', '<?php echo 1;')])
            ->assertUnprocessable();
        $saved = $this->post($uri.'/photos', $metadata + ['image' => $this->png(120)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.attribution', 'Fixture attribution')->json('data');
        $photoUri = $uri.'/photos/'.$saved['photo_id'];
        $this->getJson($uri)->assertOk()->assertJsonPath('data.cover_photo.photo_id', $saved['photo_id']);
        $this->get('/api/v1'.$saved['file_path'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post($photoUri, ['image' => $this->png(200)], ['Accept' => 'application/json'])->assertUnprocessable();
        $replacement = $this->post($photoUri, $metadata + ['image' => $this->png(200)], ['Accept' => 'application/json'])
            ->assertOk()->json('data');
        $this->assertNotSame($saved['sha256'], $replacement['sha256']);
        $this->deleteJson($uri, ['confirm_name' => 'Sample photograph'])->assertConflict();
        $this->deleteJson($photoUri)->assertOk();
        $this->get('/api/v1'.$saved['file_path'])->assertNotFound();
        $this->getJson($uri)->assertOk()->assertJsonPath('data.cover_photo', null);
        $folder = 'species-reference/'.$record->species_id;
        Storage::disk('local')->assertExists($folder.'/manifest.json');
        foreach (Storage::disk('local')->files($folder) as $stored) {
            if (str_ends_with($stored, '.png')) {
                touch(Storage::disk('local')->path($stored), time() - 3700);
            }
        }
        $this->artisan('species:photos:prune', ['--dry-run' => true])->expectsOutput('Eligible files: 2')->assertSuccessful();
        $this->artisan('species:photos:prune')->expectsOutput('Removed files: 2')->assertSuccessful();
        Storage::disk('local')->assertExists($folder.'/manifest.json');
        $this->deleteJson($uri, ['confirm_name' => 'Sample photograph'])->assertOk();
    }

    private function png(int $shade): UploadedFile
    {
        $chunk = static fn (string $type, string $payload): string => pack('N', strlen($payload)).$type.$payload.pack('N', crc32($type.$payload));
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 64, 64, 8, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat("\x00".str_repeat(chr($shade), 64), 64))).$chunk('IEND', '');

        return UploadedFile::fake()->createWithContent('fixture.png', $bytes);
    }

    public function test_reference_import_is_repeatable_and_preserves_archived_curated_records(): void
    {
        $manager = $this->apiIdentity(['results.read', 'species.manage']);
        $existing = MangroveSpecies::create(['scientific_name' => 'Fixture legacy', 'description' => 'Reviewed notes.', 'is_active' => false]);
        $placeholder = MangroveSpecies::create(['scientific_name' => 'Fixture automatic', 'description' => 'QA reference mangrove species.']);
        $verified = MangroveSpecies::create(['scientific_name' => 'Fixture verified', 'description' => 'Earlier reference notes.', 'is_active' => false]);
        $record = [
            'taxonomy_url' => 'https://example.test/taxonomy', 'field_source_url' => 'https://example.test/guide',
            'accessed_on' => '2026-12-12', 'fields' => ['common_name' => 'Fixture name', 'description' => 'Imported notes.'],
        ];
        $path = tempnam(sys_get_temp_dir(), 'species-test-');
        $revision = [
            'description_supersedes_sha256' => hash('sha256', 'Earlier reference notes.'),
            'regional_source_url' => 'https://example.test/regional',
        ];
        file_put_contents($path, json_encode(['species' => [
            $record + $revision + ['scientific_name' => 'Fixture accepted', 'aliases' => ['Fixture legacy']],
            $record + ['scientific_name' => 'Fixture new'],
            $record + ['scientific_name' => 'Fixture automatic'],
            $record + $revision + ['scientific_name' => 'Fixture verified'],
        ]], JSON_THROW_ON_ERROR));
        try {
            $this->artisan('species:import', ['--manifest' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertDatabaseCount('mangrove_species', 3);
            $this->assertSame('Earlier reference notes.', $verified->refresh()->description);
            $this->artisan('species:import', ['--manifest' => $path, '--actor' => $manager['actor_id']])->assertSuccessful();
            $this->assertDatabaseHas('mangrove_species', [
                'species_id' => $existing->species_id, 'scientific_name' => 'Fixture legacy', 'is_active' => false,
                'description' => 'Reviewed notes.', 'common_name' => 'Fixture name',
            ]);
            $this->assertStringContainsString('Imported notes.', $placeholder->refresh()->description);
            $this->assertStringContainsString('[Regional botanical evidence](https://example.test/regional)', $verified->refresh()->description);
            $this->assertFalse($verified->is_active);
            $this->assertDatabaseCount('mangrove_species', 4);
            $this->assertDatabaseCount('audit_logs', 4);
            $this->artisan('species:import', ['--manifest' => $path, '--actor' => $manager['actor_id']])->assertSuccessful();
            $this->assertDatabaseCount('mangrove_species', 4);
            $this->assertDatabaseCount('audit_logs', 4);
        } finally {
            unlink($path);
        }
    }
}
