<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_storefront_shows_the_collection_and_navigation(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Good clothes.')
            ->assertSee('The Everyday Tee')
            ->assertSee('The Cargo Shorts')
            ->assertSee('data-filter="tshirts"', false)
            ->assertSee('data-filter="longsleeve"', false)
            ->assertSee('data-filter="jackets"', false)
            ->assertSee('data-filter="jorts"', false)
            ->assertSee('data-filter="shorts"', false)
            ->assertSee('data-filter="cargo-shorts"', false)
            ->assertSee('id="about"', false);
    }
}
