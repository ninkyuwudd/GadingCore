<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    public function test_uploaded_image_is_stored_and_its_path_is_returned(): void
    {
        Storage::fake('public');
        $this->withoutMiddleware();
        $response = $this->postJson('/api/v1/image/upload', [
            'file' => UploadedFile::fake()->image('machine.jpg', 1800, 1200),
        ]);
        $response->assertOk()->assertJsonStructure(['data_body' => ['image_path', 'image_url']]);
        $path = $response->json('data_body.image_path');
        $this->assertStringStartsWith('photos/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertLessThanOrEqual(1600, getimagesize(Storage::disk('public')->path($path))[0]);
    }

    public function test_invalid_file_is_rejected(): void
    {
        $this->withoutMiddleware();
        $this->postJson('/api/v1/image/upload', [
            'file' => UploadedFile::fake()->create('document.txt', 1, 'text/plain'),
        ])->assertStatus(422);
    }
}
