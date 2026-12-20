<?php

namespace Tests\Feature;

use App\ProductCatalog;
use Mockery;
use Tests\TestCase;

class StorefrontControllerTest extends TestCase
{
    public function test_seller_items_appear_in_the_storefront_collection(): void
    {
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn([
            'item1' => [
                'name' => 'The Weekend Jacket',
                'category' => 'jackets',
                'description' => 'Ready for the weekend.',
                'image_url' => null,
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
            ->assertSee('id="product-details-dialog"', false)
            ->assertDontSee('The Everyday Hoodie')
            ->assertSee('JACKETS');
    }
}
