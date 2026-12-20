<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Mockery;
use Tests\TestCase;

class StorefrontControllerTest extends TestCase
{
    public function test_legacy_items_without_sizes_still_appear_without_size_options(): void
    {
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => 'The Older Tee',
                'category' => 'tshirts',
                'description' => 'An older catalog item.',
                'price_cents' => 2995,
                'image_url' => null,
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('home'))->assertOk()
            ->assertSee('data-product-sizes="[]"', false)
            ->assertSee('The Older Tee')
            ->assertSee('ADD TO CART');
    }

    public function test_seller_items_appear_in_the_storefront_collection(): void
    {
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('categories')->once()->andReturn(ProductCatalog::CATEGORIES + ['hoodies' => 'Hoodies']);
        $catalog->shouldReceive('all')->once()->andReturn([
            'item1' => [
                'name' => 'The Weekend Jacket',
                'category' => 'jackets',
                'description' => 'Ready for the weekend.',
                'price_cents' => 4599,
                'image_url' => 'https://images.example.com/front.jpg',
                'image_urls' => [
                    'https://images.example.com/front.jpg',
                    'https://images.example.com/back.jpg',
                ],
                'sizes' => ['S', 'M'],
            ],
        ]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('home'))->assertOk()
            ->assertSee('>ALL PIECES</button>', false)
            ->assertSee('The Weekend Jacket')
            ->assertSee('data-category="jackets"', false)
            ->assertSee('data-product-name="The Weekend Jacket"', false)
            ->assertSee('data-product-category="JACKETS"', false)
            ->assertSee('data-product-description="Ready for the weekend."', false)
            ->assertSee('data-product-price="₱45.99"', false)
            ->assertSee('data-product-id="item1"', false)
            ->assertSee('data-product-sizes="[&quot;S&quot;,&quot;M&quot;]"', false)
            ->assertSee('ADD TO CART')
            ->assertSee('name="size"', false)
            ->assertSee('value="S"', false)
            ->assertSee('href="'.route('cart').'"', false)
            ->assertSee('₱45.99')
            ->assertSee('data-product-images="[&quot;https://images.example.com/front.jpg&quot;,&quot;https://images.example.com/back.jpg&quot;]"', false)
            ->assertSee('data-filter="hoodies"', false)
            ->assertSee('>Hoodies</button>', false)
            ->assertSee('id="product-details-dialog"', false)
            ->assertDontSee('The Everyday Hoodie')
            ->assertSee('JACKETS');
    }
}
