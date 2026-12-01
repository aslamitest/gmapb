<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApkDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_has_apk_download_link(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(route('apk.download', [], false), false)
            ->assertSee('دانلود اپ اندروید (APK)');
    }

    public function test_apk_is_downloaded_with_android_package_mime_type(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('downloads/gmap.apk', 'fake apk');

        $response = $this->get(route('apk.download', [], false));
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->assertStringContainsString('gmap.apk', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_missing_apk_returns_404(): void
    {
        Storage::fake('local');

        $this->get(route('apk.download', [], false))->assertNotFound();
    }
}
