<?php

namespace Tests\Feature;

use App\Http\Middleware\FreshDocumentResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FreshDocumentResponseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-23 21:34:05', 'UTC'));

        Route::get('/_prueba/pdf', fn () => response('%PDF-1.4', 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="ventas-5-2026-12-22.pdf"',
        ]));
        Route::get('/_prueba/zip', fn () => response('PK', 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename=compra-9-boletos.zip',
        ]));
        Route::get('/_prueba/html', fn () => response('<p>hola</p>', 200, ['Content-Type' => 'text/html; charset=UTF-8']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_pdf_is_never_cached_and_its_name_carries_the_generation_time(): void
    {
        $response = $this->get('/_prueba/pdf');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=0', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('0', $response->headers->get('Expires'));
        $this->assertSame('inline; filename="ventas-5-2026-12-22-20261223-153405.pdf"', $response->headers->get('Content-Disposition'));
    }

    public function test_zip_gets_the_same_treatment(): void
    {
        $response = $this->get('/_prueba/zip');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('attachment; filename=compra-9-boletos-20261223-153405.zip', $response->headers->get('Content-Disposition'));
    }

    public function test_other_responses_are_untouched(): void
    {
        $response = $this->get('/_prueba/html');

        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertNull($response->headers->get('Pragma'));
    }

    public function test_utf8_filename_is_stamped_too(): void
    {
        $this->assertSame(
            'attachment; filename=reporte-X.pdf; filename*=utf-8\'\'reporte-a%C3%B1o-X.pdf',
            FreshDocumentResponse::stamped('attachment; filename=reporte.pdf; filename*=utf-8\'\'reporte-a%C3%B1o.pdf', 'X'),
        );
    }
}
