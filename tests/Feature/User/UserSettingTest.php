<?php

namespace Tests\Feature\User;

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_default_settings_when_none_exist(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['status' => 'active']);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/user/settings');

        $response->assertOk()
            ->assertJsonPath('data.theme', 'light')
            ->assertJsonPath('data.compactMode', false)
            ->assertJsonPath('data.showWeather', true);
    }

    public function test_it_updates_and_persists_user_settings(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['status' => 'active']);
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/v1/user/settings', [
            'theme' => 'dark',
            'compactMode' => true,
            'showWeather' => false,
            'refreshInterval' => 45,
            'confidenceThreshold' => 0.85,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.theme', 'dark')
            ->assertJsonPath('data.compactMode', true)
            ->assertJsonPath('data.showWeather', false)
            ->assertJsonPath('data.refreshInterval', 45)
            ->assertJsonPath('data.confidenceThreshold', 0.85);

        $this->assertDatabaseHas('user_settings', [
            'user_id' => $user->user_id,
            'theme' => 'dark',
            'compact_mode' => true,
        ]);
    }
}
