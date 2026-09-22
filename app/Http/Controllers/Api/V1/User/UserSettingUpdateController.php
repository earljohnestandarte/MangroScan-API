<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserSettingUpdateController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'theme' => ['nullable', 'string', 'in:light,dark'],
            'compactMode' => ['nullable', 'boolean'],
            'compact_mode' => ['nullable', 'boolean'],
            'showWeather' => ['nullable', 'boolean'],
            'showFleetHealth' => ['nullable', 'boolean'],
            'defaultMapLayer' => ['nullable', 'string', 'max:50'],
            'refreshInterval' => ['nullable', 'integer', 'min:5', 'max:3600'],
            'confidenceThreshold' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'notificationsEnabled' => ['nullable', 'boolean'],
            'settings' => ['nullable', 'array'],
        ]);

        $setting = UserSetting::firstOrNew(['user_id' => $user->user_id]);

        if (isset($validated['theme'])) {
            $setting->theme = $validated['theme'];
        }

        if (array_key_exists('compactMode', $validated)) {
            $setting->compact_mode = (bool) $validated['compactMode'];
        } elseif (array_key_exists('compact_mode', $validated)) {
            $setting->compact_mode = (bool) $validated['compact_mode'];
        }

        $currentJson = is_array($setting->settings_json) ? $setting->settings_json : [];
        $extraKeys = ['showWeather', 'showFleetHealth', 'defaultMapLayer', 'refreshInterval', 'confidenceThreshold', 'notificationsEnabled'];
        foreach ($extraKeys as $k) {
            if (array_key_exists($k, $validated)) {
                $currentJson[$k] = $validated[$k];
            }
        }
        if (isset($validated['settings']) && is_array($validated['settings'])) {
            $currentJson = array_merge($currentJson, $validated['settings']);
        }

        $setting->settings_json = $currentJson;
        $setting->save();

        $data = array_merge([
            'showWeather' => true,
            'showFleetHealth' => true,
            'defaultMapLayer' => 'satellite',
            'refreshInterval' => 30,
            'confidenceThreshold' => 0.75,
            'notificationsEnabled' => true,
        ], $currentJson);
        $data['theme'] = $setting->theme;
        $data['compactMode'] = (bool) $setting->compact_mode;

        return response()->json([
            'data' => $data,
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
