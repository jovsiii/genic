<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Auth\GenericUser;
use Mockery;
use Tests\TestCase;

class ConsumerOrderControllerTest extends TestCase
{
    public function test_customer_can_add_a_priced_item_to_the_cart(): void
    {
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn([
            'item1' => $this->product(),
        ]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 2,
        ])->assertRedirect(route('cart'))
            ->assertSessionHas('cart', ['item1' => 2]);
    }

    public function test_seller_account_cannot_access_the_customer_cart(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.seller_uid' => 'owner']);
        $this->actingAs(new GenericUser([
            'id' => 'owner',
            'firebase_uid' => 'owner',
            'name' => 'Store Owner',
            'email' => 'owner@example.com',
        ]));
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldNotReceive('all');
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('cart'))->assertForbidden();
        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
        ])->assertForbidden();
    }

    public function test_customer_cannot_add_an_item_without_a_price(): void
    {
        $product = $this->product();
        $product['price_cents'] = null;
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $product]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
        ])->assertSessionHasErrors('product_id');
    }

    public function test_customer_cannot_add_a_sold_out_item(): void
    {
        $product = $this->product();
        $product['stock_quantity'] = 0;
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $product]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
        ])->assertSessionHasErrors([
            'product_id' => 'This item is sold out.',
        ])->assertSessionMissing('cart');
    }

    public function test_customer_cannot_add_a_size_with_no_stock(): void
    {
        $product = $this->product();
        $product['sizes'] = ['S', 'M'];
        $product['stock_quantity'] = 3;
        $product['stock_by_size'] = ['S' => 0, 'M' => 3];
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $product]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
            'size' => 'S',
        ])->assertSessionHasErrors([
            'quantity' => 'This item is sold out in size S.',
        ])->assertSessionMissing('cart');
    }

    public function test_customer_stock_limits_are_independent_for_each_size(): void
    {
        $product = $this->product();
        $product['sizes'] = ['S', 'M'];
        $product['stock_quantity'] = 3;
        $product['stock_by_size'] = ['S' => 2, 'M' => 1];
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->times(3)->andReturn(['item1' => $product]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 2,
            'size' => 'S',
        ])->assertRedirect(route('cart'));
        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
            'size' => 'M',
        ])->assertRedirect(route('cart'));
        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
            'size' => 'M',
        ])->assertSessionHasErrors([
            'quantity' => 'The requested quantity exceeds the available stock for size M.',
        ])->assertSessionHas('cart', ['item1--s' => 2, 'item1--m' => 1]);
    }

    public function test_customer_must_choose_a_size_the_item_has_available(): void
    {
        $product = $this->product();
        $product['sizes'] = ['S', 'M'];
        $product['stock_quantity'] = 6;
        $product['stock_by_size'] = ['S' => 3, 'M' => 3];
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->times(7)->andReturn(['item1' => $product]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
        ])->assertSessionHasErrors([
            'size' => 'Choose an available size for this item.',
        ]);
        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
            'size' => 'XL',
        ])->assertSessionHasErrors([
            'size' => 'Choose an available size for this item.',
        ]);
        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 2,
            'size' => 'S',
        ])->assertRedirect(route('cart'));
        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 1,
            'size' => 'M',
        ])->assertRedirect(route('cart'))
            ->assertSessionHas('cart', ['item1--s' => 2, 'item1--m' => 1]);

        $this->get(route('cart'))->assertOk()
            ->assertSee('Size: S')
            ->assertSee('Size: M')
            ->assertSee(route('cart.items.update', 'item1--s'), false);

        $this->patch(route('cart.items.update', 'item1--s'), ['quantity' => 3])
            ->assertRedirect(route('cart'))
            ->assertSessionHas('cart', ['item1--s' => 3, 'item1--m' => 1]);
        $this->patch(route('cart.items.update', 'item1--s'), ['quantity' => 4])
            ->assertSessionHasErrors([
                'quantity' => 'The requested quantity exceeds the available stock for size S.',
            ])->assertSessionHas('cart', ['item1--s' => 3, 'item1--m' => 1]);
    }

    public function test_customer_can_submit_a_guest_order_at_the_current_catalog_price(): void
    {
        $product = $this->product();
        $product['sizes'] = ['M'];
        $product['stock_quantity'] = 5;
        $product['stock_by_size'] = ['M' => 5];
        $this->withSession(['cart' => ['item1--m' => 2]]);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $product]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $savedPath = null;
        $savedOrder = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $order) use (&$savedPath, &$savedOrder): bool {
                $savedPath = $path;
                $savedOrder = $order;

                return preg_match('/^orders\/[0-9a-f-]{36}$/D', $path) === 1;
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('checkout.store'), [
            'customer_name' => 'Alex Customer',
            'customer_email' => 'alex@example.com',
            'customer_phone' => '09171234567',
            'delivery_address' => '123 Example Street, Quezon City',
            'total_cents' => 1,
        ])->assertRedirect(route('checkout.complete'))
            ->assertSessionMissing('cart');

        $this->assertIsString($savedPath);
        $this->assertSame([
            'customer_name' => 'Alex Customer',
            'customer_email' => 'alex@example.com',
            'customer_phone' => '09171234567',
            'delivery_address' => '123 Example Street, Quezon City',
            'items' => [[
                'id' => 'item1',
                'name' => 'Weekend Jacket',
                'category' => 'jackets',
                'image_url' => 'https://images.example.com/jacket.jpg',
                'size' => 'M',
                'quantity' => 2,
                'unit_price_cents' => 4599,
                'line_total_cents' => 9198,
            ]],
            'total_cents' => 9198,
            'currency' => 'PHP',
            'status' => 'pending',
            'payment_method' => 'gcash',
            'payment_status' => 'unpaid',
        ], array_diff_key($savedOrder, ['created_at' => true]));
    }

    public function test_checkout_explains_the_private_manual_gcash_payment_process(): void
    {
        $this->withSession(['cart' => ['item1' => 1]]);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $this->product()]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('checkout'))->assertOk()
            ->assertSee('GCash transfer')
            ->assertSee('send payment details privately')
            ->assertSee('wait for confirmation before paying');
    }

    public function test_checkout_refuses_a_cart_quantity_that_exceeds_stock_for_its_size(): void
    {
        $this->withSession(['cart' => ['item1--s' => 3]]);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn([
            'item1' => [
                ...$this->product(),
                'sizes' => ['S', 'M'],
                'stock_quantity' => 10,
                'stock_by_size' => ['S' => 2, 'M' => 8],
            ],
        ]);
        $this->app->instance(ProductCatalog::class, $catalog);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('checkout.store'), [
            'customer_name' => 'Alex Customer',
            'customer_email' => 'alex@example.com',
            'customer_phone' => '09171234567',
            'delivery_address' => '123 Example Street, Quezon City',
        ])->assertRedirect(route('cart'))
            ->assertSessionHas('error', 'One or more items no longer have enough stock. Update your cart before checking out.')
            ->assertSessionHas('cart', ['item1--s' => 3]);
    }

    public function test_checkout_requires_customer_contact_and_delivery_details(): void
    {
        $this->withSession(['cart' => ['item1' => 1]]);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldNotReceive('all');
        $this->app->instance(ProductCatalog::class, $catalog);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('checkout.store'))->assertSessionHasErrors([
            'customer_name',
            'customer_email',
            'customer_phone',
            'delivery_address',
        ]);
    }

    public function test_customer_can_update_and_remove_cart_items(): void
    {
        $this->withSession(['cart' => ['item1' => 1]]);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $this->product()]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->patch(route('cart.items.update', 'item1'), ['quantity' => 3])
            ->assertRedirect(route('cart'))
            ->assertSessionHas('cart', ['item1' => 3]);
        $this->delete(route('cart.items.destroy', 'item1'))
            ->assertRedirect(route('cart'))
            ->assertSessionHas('cart', []);
    }

    /**
     * @return array{name: string, category: string, description: string, price_cents: int, image_url: string, image_urls: list<string>, sizes: list<string>, stock_quantity: int, stock_by_size: array<string, int>}
     */
    private function product(): array
    {
        return [
            'name' => 'Weekend Jacket',
            'category' => 'jackets',
            'description' => 'A soft jacket for everyday.',
            'price_cents' => 4599,
            'image_url' => 'https://images.example.com/jacket.jpg',
            'image_urls' => ['https://images.example.com/jacket.jpg'],
            'sizes' => [],
            'stock_quantity' => 5,
            'stock_by_size' => [],
        ];
    }
}
