<?php

namespace Tests\Feature;

use App\Services\FcmService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class FcmServiceTest extends TestCase
{
    private string $credentialsFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->credentialsFile = tempnam(sys_get_temp_dir(), 'fcm-test-');
        file_put_contents($this->credentialsFile, json_encode([
            'project_id' => 'example-project',
            'client_email' => 'fake@example.test',
            'private_key' => 'unused',
        ]));
        config(['services.fcm.credentials' => $this->credentialsFile]);
        Cache::shouldReceive('remember')->andReturn('fake-access-token');
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsFile);
        parent::tearDown();
    }

    public function test_sends_separate_messages_to_mobile_and_web(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        $payload = fn ($token) => ['token' => $token, 'notification' => ['title' => 'Booking', 'body' => 'Update'], 'data' => ['id' => 42]];
        app(FcmService::class)->sendMany([
            ['type' => 'MOBILE', 'data' => $payload('mobile-token')],
            ['type' => 'WEB', 'data' => $payload('web-token')],
        ]);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['message']['token'] === 'mobile-token'
            && $request['message']['data']['id'] === '42'
            && $request['message']['android']['notification']['channel_id'] === 'high-priority');
        Http::assertSent(fn ($request) => $request['message']['token'] === 'web-token'
            && $request['message']['webpush']['headers']['Urgency'] === 'high');
    }

    public function test_generic_not_found_does_not_delete_device_tokens(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'NOT_FOUND']], 404)]);
        DB::shouldReceive('table')->never();
        Log::shouldReceive('warning')->once();
        app(FcmService::class)->sendMany([
            ['type' => 'MOBILE', 'data' => ['token' => 'mobile-token']],
        ]);
        Http::assertSentCount(1);
    }
}
