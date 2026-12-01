<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AboutPageTest extends TestCase
{
    public function test_our_story_page_is_public_and_indexable(): void
    {
        $this->withoutVite();

        $this->get('/nuestra-historia')
            ->assertOk()
            ->assertSee('name="robots" content="index, follow"', false)
            ->assertSee('Nuestra historia', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('About')
                ->where('seo.url', url('/nuestra-historia'))
                ->where('seo.robots', 'index, follow'));
    }
}
