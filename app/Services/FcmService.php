<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends push notifications straight to Firebase Cloud Messaging (HTTP v1 API)
 * using a Firebase service account JSON file. No extra composer package is
 * needed: the OAuth token is obtained with a self-signed JWT (RS256).
 *
 * Configure with FIREBASE_CREDENTIALS=/absolute/path/to/service-account.json
 * (Firebase Console > Project settings > Service accounts > Generate new
 * private key). Keep that file outside the public folder and out of git.
 */
class FcmService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const ANDROID_CHANNEL = 'high-priority';

    private ?array $credentials = null;

    public function isConfigured(): bool
    {
        $path = config('services.fcm.credentials');
        return !empty($path) && is_readable($path);
    }

    /**
     * @param array $items Items as built by App\UseCases\Notification:
     *   ['type' => 'MOBILE'|'WEB', 'data' => ['token', 'data' => [], 'notification' => ['title', 'body']]]
     */
    public function sendMany(array $items): void
    {
        foreach ($items as $item) {
            $payload = $item['data'] ?? [];
            if (empty($payload['token'])) {
                continue;
            }
            try {
                $this->sendOne(
                    $payload['token'],
                    $payload['notification'] ?? [],
                    $payload['data'] ?? [],
                    $item['type'] ?? 'MOBILE'
                );
            } catch (\Throwable $e) {
                Log::warning('Pengiriman FCM gagal', ['message' => $e->getMessage()]);
            }
        }
    }

    private function sendOne(string $token, array $notification, array $data, string $type): void
    {
        $credentials = $this->credentials();
        $message = [
            'token' => $token,
            'notification' => [
                'title' => (string) ($notification['title'] ?? 'Notifikasi'),
                'body' => (string) ($notification['body'] ?? ''),
            ],
            // FCM requires every data value to be a string.
            'data' => array_map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value), $data),
        ];
        if ($type === 'WEB') {
            $message['webpush'] = ['headers' => ['Urgency' => 'high']];
        } else {
            $message['android'] = [
                'priority' => 'high',
                'notification' => ['channel_id' => self::ANDROID_CHANNEL, 'sound' => 'default'],
            ];
            $message['apns'] = ['payload' => ['aps' => ['sound' => 'default']]];
        }

        $response = Http::timeout(10)
            ->withToken($this->accessToken())
            ->post('https://fcm.googleapis.com/v1/projects/' . $credentials['project_id'] . '/messages:send', [
                'message' => $message,
            ]);

        if ($response->successful()) {
            return;
        }

        $status = $response->json('error.status');
        $errorCode = collect($response->json('error.details') ?? [])->pluck('errorCode')->filter()->first();
        // The app was uninstalled or the token expired: stop sending to it.
        if ($response->status() === 404 || $status === 'NOT_FOUND' || $errorCode === 'UNREGISTERED') {
            DB::table('users')->where('device_token', $token)->update(['device_token' => null]);
            DB::table('users')->where('web_device_token', $token)->update(['web_device_token' => null]);
            return;
        }
        if ($response->status() === 401) {
            Cache::forget($this->cacheKey());
        }

        throw new RuntimeException('FCM HTTP ' . $response->status() . ' ' . ($status ?? '') . ' ' . ($errorCode ?? ''));
    }

    private function credentials(): array
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }
        if (!$this->isConfigured()) {
            throw new RuntimeException('FIREBASE_CREDENTIALS belum diatur atau file tidak terbaca.');
        }
        $json = json_decode((string) file_get_contents(config('services.fcm.credentials')), true);
        foreach (['project_id', 'client_email', 'private_key'] as $key) {
            if (empty($json[$key])) {
                throw new RuntimeException('File service account Firebase tidak valid (tidak ada ' . $key . ').');
            }
        }
        $json['token_uri'] = $json['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        return $this->credentials = $json;
    }

    private function cacheKey(): string
    {
        return 'fcm_access_token_' . md5($this->credentials()['client_email']);
    }

    private function accessToken(): string
    {
        return Cache::remember($this->cacheKey(), now()->addMinutes(50), function () {
            $credentials = $this->credentials();
            $now = time();
            $segments = [
                $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->base64Url(json_encode([
                    'iss' => $credentials['client_email'],
                    'scope' => self::SCOPE,
                    'aud' => $credentials['token_uri'],
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];
            $signature = '';
            if (!openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Gagal menandatangani JWT Firebase.');
            }
            $segments[] = $this->base64Url($signature);

            $response = Http::asForm()->timeout(10)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => implode('.', $segments),
            ]);
            $token = $response->json('access_token');
            if (!$response->successful() || !$token) {
                throw new RuntimeException('Gagal mengambil access token Firebase (HTTP ' . $response->status() . ').');
            }

            return $token;
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
