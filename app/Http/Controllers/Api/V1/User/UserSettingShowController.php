<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserSettingShowController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $setting = UserSetting::find($user->user_id);

        if (! $setting) {
            $default = [
                'theme' => 'light',
                'compactMode' => false,
                'showWeather' => true,
                'showFleetHealth' => true,
                'defaultMapLayer' => 'satellite',
                'refreshInterval' => 30,
                'confidenceThreshold' => 0.75,
                'notificationsEnabled' => true,
            ];

            return response()->json([
                'data' => $default,
                'meta' => ['request_id' => $request->attributes->get('request_id')],
            ]);
        }

        $extra = is_array($setting->settings_json) ? $setting->settings_json : [];
        $data = array_merge([
            'showWeather' => true,
            'showFleetHealth' => true,
            'defaultMapLayer' => 'satellite',
            'refreshInterval' => 30,
            'confidenceThreshold' => 0.75,
            'notificationsEnabled' => true,
        ], $extra);

        $data['theme'] = $setting->theme;
        $data['compactMode'] = (bool) $setting->compact_mode;

        return response()->json([
            'data' => $data,
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
