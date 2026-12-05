<?php

namespace Tests\Feature\Upload;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    private function graph(): array
    {
        $org = (string) Str::uuid();
        $actor = (string) Str::uuid();
        $role = (string) Str::uuid();
        $permission = (string) Str::uuid();

        DB::table('organizations')->insert([
            'organization_id' => $org,
            'organization_name' => 'Upload Test Org',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->insert([
            'user_id' => $actor,
            'organization_id' => $org,
            'first_name' => 'Upload',
            'last_name' => 'Tester',
            'email' => 'upload.tester@example.test',
            'password' => Hash::make('password'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('roles')->insert([
            'role_id' => $role,
            'organization_id' => $org,
            'role_name' => 'Uploader',
            'role_code' => 'uploader_'.Str::lower(Str::random(6)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permissions')->insert([[
            'permission_id' => $permission,
            'permission_code' => 'users.manage',
            'permission_name' => 'users.manage',
            'created_at' => now(),
            'updated_at' => now(),
        ], [
            'permission_id' => $mediaPermission = (string) Str::uuid(),
            'permission_code' => 'media.upload',
            'permission_name' => 'media.upload',
            'created_at' => now(),
            'updated_at' => now(),
        ]]);

        DB::table('role_permissions')->insert([[
            'role_id' => $role,
            'permission_id' => $permission,
            'created_at' => now(),
            'updated_at' => now(),
        ], [
            'role_id' => $role,
            'permission_id' => $mediaPermission,
            'created_at' => now(),
            'updated_at' => now(),
        ]]);

        DB::table('user_roles')->insert([
            'user_id' => $actor,
            'role_id' => $role,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->findOrFail($actor);
        $token = $user->createToken('upload_test', ['*'])->plainTextToken;

        return ['org' => $org, 'user' => $user, 'token' => $token];
    }

    public function test_it_uploads_drone_image_and_returns_relative_path_and_url(): void
    {
        Storage::fake('public');
        $id = $this->graph();

        $file = UploadedFile::fake()->create('drone_sample.webp', 250, 'image/webp');

        $response = $this->withToken($id['token'])->postJson('/api/v1/uploads/image', [
            'image' => $file,
            'type' => 'drone',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.mime_type', 'image/webp');

        $filePath = $response->json('data.file_path');
        $this->assertStringStartsWith('/uploads/drones/', $filePath);
        $this->assertStringEndsWith('.webp', $filePath);

        $url = $response->json('data.url');
        $this->assertStringContainsString('/uploads/drones/', $url);

        // Assert file exists on fake public storage
        Storage::disk('public')->assertExists(ltrim($filePath, '/'));
    }

    public function test_it_uploads_profile_image_and_returns_relative_path(): void
    {
        Storage::fake('public');
        $id = $this->graph();

        $file = UploadedFile::fake()->create('avatar.jpg', 120, 'image/jpeg');

        $response = $this->withToken($id['token'])->postJson('/api/v1/uploads/image', [
            'image' => $file,
            'type' => 'profile',
        ]);

        $response->assertCreated();
        $filePath = $response->json('data.file_path');
        $this->assertStringStartsWith('/uploads/profiles/', $filePath);
        Storage::disk('public')->assertExists(ltrim($filePath, '/'));
    }

    public function test_it_rejects_invalid_file_types(): void
    {
        Storage::fake('public');
        $id = $this->graph();

        $file = UploadedFile::fake()->create('document.pdf', 500, 'application/pdf');

        $response = $this->withToken($id['token'])->postJson('/api/v1/uploads/image', [
            'image' => $file,
            'type' => 'drone',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['image'], 'error.details');
    }

    public function test_it_rejects_oversized_images(): void
    {
        Storage::fake('public');
        $id = $this->graph();

        // 11MB file (exceeds 10MB limit)
        $file = UploadedFile::fake()->create('huge_image.png', 11264, 'image/png');

        $response = $this->withToken($id['token'])->postJson('/api/v1/uploads/image', [
            'image' => $file,
            'type' => 'drone',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['image'], 'error.details');
    }

    public function test_it_uploads_and_persists_user_avatar(): void
    {
        Storage::fake('public');
        $id = $this->graph();

        $file = UploadedFile::fake()->create('my_avatar.png', 150, 'image/png');

        $response = $this->withToken($id['token'])->postJson("/api/v1/users/{$id['user']->user_id}/avatar", [
            'image' => $file,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user_id', $id['user']->user_id);

        $avatarPath = $response->json('data.avatar_path');
        $this->assertStringStartsWith('/uploads/profiles/', $avatarPath);
        $this->assertNotNull($response->json('data.avatar_url'));

        // Assert database was updated
        $this->assertDatabaseHas('users', [
            'user_id' => $id['user']->user_id,
            'avatar_path' => $avatarPath,
        ]);
    }
}
