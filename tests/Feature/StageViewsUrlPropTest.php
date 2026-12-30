<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StageViewsUrlPropTest extends TestCase
{
    public function test_shares_the_public_folder_of_stage_views(): void
    {
        Storage::fake(config('boxoffice.images_disk'));

        $shared = app(HandleInertiaRequests::class)->share(Request::create('/'));

        $this->assertSame(
            Storage::disk(config('boxoffice.images_disk'))->url('images/escenarios/vistas').'/',
            $shared['stageViewsUrl'],
        );
    }
}
