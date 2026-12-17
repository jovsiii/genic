<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Providers\AppServiceProvider;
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

    public function test_storefront_assets_use_https_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->app->getProvider(AppServiceProvider::class)->boot();

        $response = $this->get('http://genic-nu.vercel.app/');

        $response->assertOk()
            ->assertSee('href="https://genic-nu.vercel.app/css/storefront.css"', false)
            ->assertSee('src="https://genic-nu.vercel.app/js/storefront.js"', false);
    }

    public function test_storefront_assets_use_https_for_forwarded_https_requests(): void
    {
        config(['app.url' => 'http://genic-nu.vercel.app']);

        $response = $this->withHeader('X-Forwarded-Proto', 'https')->get('http://genic-nu.vercel.app/');

        $response->assertOk()
            ->assertSee('href="https://genic-nu.vercel.app/css/storefront.css"', false)
            ->assertSee('src="https://genic-nu.vercel.app/js/storefront.js"', false)
            ->assertSee('href="https://genic-nu.vercel.app/login"', false)
            ->assertSee('href="https://genic-nu.vercel.app/register"', false);
    }
}
