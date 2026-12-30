<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\StageViewUploadController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StageViewUploadTest extends TestCase
{
    // WebP de 1x1 px real (el validador revisa el contenido, no solo la extensión).
    private const WEBP = 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('boxoffice.images_disk'));
        config(['services.map_preview.secret' => 'secreto-de-prueba']);
    }

    private function webp(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'vista');
        file_put_contents($path, base64_decode(self::WEBP));

        return new UploadedFile($path, 'vista.webp', 'image/webp', null, true);
    }

    private function upload(UploadedFile $file, ?int $expires = null, ?string $signature = null): TestResponse
    {
        $expires ??= now()->addMinutes(2)->timestamp;
        $signature ??= StageViewUploadController::signature($expires, hash_file('sha256', $file->getPathname()));

        return $this->withHeaders(['X-Expires' => (string) $expires, 'X-Signature' => $signature, 'Accept' => 'application/json'])
            ->post('/api/mapa/vistas', ['imagen' => $file]);
    }

    public function test_stores_view_like_event_banner(): void
    {
        $response = $this->upload($this->webp())->assertCreated();

        $file = $response->json('file');
        $this->assertMatchesRegularExpression('/^\d{8}[A-Za-z0-9]{24}\.webp$/', $file);
        Storage::disk(config('boxoffice.images_disk'))->assertExists('images/escenarios/vistas/'.$file);
        $this->assertStringEndsWith('images/escenarios/vistas/'.$file, $response->json('url'));
    }

    public function test_rejects_bad_signature(): void
    {
        $expires = now()->addMinute()->timestamp;

        $this->upload($this->webp(), $expires, StageViewUploadController::signature($expires, hash('sha256', 'otro archivo')))
            ->assertForbidden();

        $this->assertSame([], Storage::disk(config('boxoffice.images_disk'))->allFiles());
    }

    public function test_rejects_expired_request(): void
    {
        $this->upload($this->webp(), now()->subSecond()->timestamp)->assertForbidden();
    }

    public function test_rejects_expires_too_far(): void
    {
        $this->upload($this->webp(), now()->addSeconds(301)->timestamp)->assertForbidden();
    }

    public function test_rejects_file_over_4mb(): void
    {
        $this->upload(UploadedFile::fake()->create('grande.webp', 4097, 'image/webp'))->assertUnprocessable();
    }

    public function test_rejects_non_image(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('vista.webp', 'no soy una imagen'))->assertUnprocessable();
    }

    public function test_without_secret_only_local(): void
    {
        config(['services.map_preview.secret' => '']);
        $this->app['env'] = 'production';

        $this->upload($this->webp())->assertForbidden();
    }
}
