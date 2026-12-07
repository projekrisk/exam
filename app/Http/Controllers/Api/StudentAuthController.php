<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class StudentAuthController extends Controller
{
    public function appVersion(): JsonResponse
    {
        $buildPayload = static function (): array {
            $settings = AppSetting::allMap();

            return [
                'min_version_code' => (int) ($settings['app_min_version_code'] ?? 1),
                'latest_version_name' => (string) ($settings['app_latest_version_name'] ?? '1.0.0'),
                'force_update' => ($settings['app_force_update'] ?? '0') === '1',
                'playstore_url' => (string) (($settings['app_playstore_url'] ?? '') !== ''
                    ? $settings['app_playstore_url']
                    : 'https://play.google.com/store/apps/details?id=com.smartm1.exambro'),
                'update_message' => (string) (($settings['app_update_message'] ?? '') !== ''
                    ? $settings['app_update_message']
                    : 'Versi aplikasi Exambro Anda sudah usang. Silakan perbarui aplikasi melalui Google Play Store untuk melanjutkan.'),
            ];
        };

        try {
            $payload = Cache::remember('api_app_version_payload', 60, $buildPayload);
        } catch (\Throwable) {
            $payload = $buildPayload();
        }

        return response()->json($payload);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nis' => ['required', 'string', 'max:32'],
            'nisn' => ['required', 'string', 'max:32'],
            'device_id' => ['required', 'string', 'max:128'],
            'app_version_code' => ['nullable', 'integer', 'min:1'],
        ]);

        $settings = AppSetting::allMap();
        $forceUpdate = ($settings['app_force_update'] ?? '0') === '1';
        $minVersionCode = (int) ($settings['app_min_version_code'] ?? 1);
        $latestVersionName = (string) ($settings['app_latest_version_name'] ?? '1.0.0');
        $clientVersionCode = isset($validated['app_version_code']) ? (int) $validated['app_version_code'] : 0;
        if ($forceUpdate && $clientVersionCode < $minVersionCode) {
            return response()->json([
                'message' => "Versi aplikasi sudah usang. Silakan perbarui ke versi terbaru ({$latestVersionName}) di Play Store.",
            ], 426);
        }

        $student = Student::where('nis', trim($validated['nis']))->first();

        if (! $student || ! hash_equals((string) $student->nisn, trim($validated['nisn']))) {
            return response()->json([
                'message' => 'NIS atau NISN tidak sesuai.',
            ], 401);
        }

        if (! $student->is_active) {
            return response()->json([
                'message' => 'Akun siswa dinonaktifkan. Hubungi panitia.',
            ], 403);
        }

        $student->tokens()->where('name', 'android-exam')->delete();
        $token = $student->createToken('android-exam', ['student'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'server_time_ms' => now()->getTimestampMs(),
            'emergency_exit_pin' => (string) (($settings['emergency_exit_pin'] ?? '') !== '' ? $settings['emergency_exit_pin'] : '194508'),
            'student' => [
                'id' => $student->id,
                'nis' => $student->nis,
                'name' => $student->name,
                'kelas' => $student->kelas,
                'ruang' => $student->ruang,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
