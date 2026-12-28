<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Auth\GenericUser;
use Mockery;
use Tests\TestCase;

class StorefrontControllerTest extends TestCase
{
    public function test_storefront_reuses_the_catalog_for_repeated_visits(): void
    {
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('categories')->once()->andReturn(ProductCatalog::CATEGORIES);
        $catalog->shouldReceive('all')->once()->andReturn([]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('home'))->assertOk();
        $this->get(route('home'))->assertOk();
    }

    public function test_seller_does_not_see_customer_cart_controls_on_the_storefront(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.seller_uid' => 'owner']);
        $this->actingAs(new GenericUser([
            'id' => 'owner',
            'firebase_uid' => 'owner',
            'name' => 'Store Owner',
            'email' => 'owner@example.com',
        ]));
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('categories')->once()->andReturn(ProductCatalog::CATEGORIES);
        $catalog->shouldReceive('all')->once()->andReturn([
            'item1' => [
                'name' => 'The Weekend Jacket',
                'category' => 'jackets',
                'description' => 'Ready for the weekend.',
                'price_cents' => 4599,
                'image_url' => null,
                'image_urls' => [],
                'sizes' => ['M'],
                'stock_quantity' => 1,
                'stock_by_size' => ['M' => 1],
            ],
        ]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('home'))->assertOk()
            ->assertSee('The Weekend Jacket')
            ->assertDontSee('CART (0)')
            ->assertDontSee(route('cart'), false)
            ->assertDontSee('ADD TO CART')
            ->assertDontSee('name="size"', false);
    }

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
                'stock_quantity' => 6,
                'stock_by_size' => ['S' => 2, 'M' => 4],
            ],
        ]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('home'))->assertOk()
            ->assertSee(
                'href="'.asset('css/storefront.css').'?v='.md5_file(public_path('css/storefront.css')).'"',
                false,
            )
            ->assertSee('>ALL PIECES</button>', false)
            ->assertSee('The Weekend Jacket')
            ->assertSee('data-category="jackets"', false)
            ->assertSee('data-product-name="The Weekend Jacket"', false)
            ->assertSee('data-product-category="JACKETS"', false)
            ->assertSee('data-product-description="Ready for the weekend."', false)
            ->assertSee('data-product-price="₱45.99"', false)
            ->assertSee('data-product-id="item1"', false)
            ->assertSee('data-product-stock="6"', false)
            ->assertSee('data-product-stock-by-size="{&quot;S&quot;:2,&quot;M&quot;:4}"', false)
            ->assertSee('data-product-sizes="[&quot;S&quot;,&quot;M&quot;]"', false)
            ->assertSee('ADD TO CART')
            ->assertSee('PLACE ORDER')
            ->assertSee('name="destination" value="storefront"', false)
            ->assertSee('name="destination" value="checkout"', false)
            ->assertSee('name="size"', false)
            ->assertSee('id="product-dialog-description"', false)
            ->assertSee('class="product-dialog-add-form" id="product-dialog-add-form" hidden', false)
            ->assertSee('class="product-dialog-size-field" id="product-dialog-size-field" hidden', false)
            ->assertDontSee('class="product-add-form"', false)
            ->assertDontSee('>Ready for the weekend.</p>', false)
            ->assertSee('href="'.route('cart').'"', false)
            ->assertSee('₱45.99')
            ->assertSee('data-product-images="[&quot;https://images.example.com/front.jpg&quot;,&quot;https://images.example.com/back.jpg&quot;]"', false)
            ->assertSee('data-filter="hoodies"', false)
            ->assertSee('>Hoodies</button>', false)
            ->assertSee('id="product-details-dialog"', false)
            ->assertDontSee('The Everyday Hoodie')
            ->assertSee('JACKETS');
    }

    public function test_products_with_no_legacy_stock_display_as_sold_out(): void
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
            ->assertSee('data-product-stock="0"', false)
            ->assertSee('class="product-stock-tag">SOLD</span>', false);
    }
}
