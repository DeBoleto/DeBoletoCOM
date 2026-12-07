<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_terms_and_privacy_pages_keep_the_deboletox_urls(): void
    {
        $this->get('/terminos-condiciones')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal')
                ->where('document', 'terms')
                ->where('updatedAt', '28 de enero de 2025'))
            ->assertSee('<meta inertia="og:title" property="og:title" content="Términos y condiciones', false)
            ->assertDontSee('content="noindex', false);

        $this->get('/aviso-privacidad')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal')
                ->where('document', 'privacy')
                ->where('updatedAt', '6 de enero de 2018'))
            ->assertSee('<link inertia="canonical" rel="canonical" href="'.url('/aviso-privacidad').'"', false);

        $this->get('/terminos-condiciones-defender')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal')
                ->where('document', 'defender')
                ->where('updatedAt', '26 de junio de 2025'));
    }
}
