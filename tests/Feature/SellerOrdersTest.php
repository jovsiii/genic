<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Auth\GenericUser;
use Mockery;
use Tests\TestCase;

class SellerOrdersTest extends TestCase
{
    public function test_guests_and_other_users_cannot_access_orders(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.seller_uid' => 'owner']);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('get');
        $database->shouldNotReceive('getWithEtag');
        $database->shouldNotReceive('getRootWithEtag');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get('/seller/orders')->assertRedirect('/login');
        $this->get('/seller/orders/revision')->assertRedirect('/login');
        $this->actingAs($this->user('customer'))->get('/seller/orders')->assertForbidden();
        $this->get('/seller/orders/revision')->assertForbidden();
        $this->post('/seller/orders/order1', ['status' => 'accepted'])->assertForbidden();
    }

    public function test_seller_must_be_explicitly_configured(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.seller_uid' => null]);

        $this->actingAs($this->user('owner'))->get('/seller/orders')->assertForbidden();
    }

    public function test_eloquent_user_cannot_impersonate_the_configured_firebase_owner(): void
    {
        config(['auth.providers.users.driver' => 'eloquent', 'services.firebase.seller_uid' => 'owner']);

        $this->actingAs($this->user('owner'))->get('/seller/orders')->assertForbidden();
    }

    public function test_owner_can_see_orders_and_an_empty_state(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('orders')->andReturn(null, [
            'order1' => [
                'customer_name' => '<script>alert(1)</script>',
                'customer_email' => 'alex@example.com',
                'customer_phone' => '09171234567',
                'delivery_address' => '123 Example Street, Quezon City',
                'status' => 'pending',
                'items' => [['name' => 'Shirt', 'quantity' => 2, 'unit_price_cents' => 4599]],
                'total_cents' => 9198,
                'payment_method' => 'gcash',
                'payment_status' => 'unpaid',
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get('/seller/orders')->assertOk()
            ->assertSee('No orders yet.')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Live updates active')
            ->assertSee('Accepted history')
            ->assertSee('Rejected history')
            ->assertSee('No accepted orders yet.')
            ->assertSee('No rejected orders yet.')
            ->assertDontSee('seller-pending-orders-notice', false);
        $this->get('/seller/orders')->assertOk()->assertSee('Shirt')->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('ACCEPT')->assertSee('REJECT')
            ->assertSee('alex@example.com')->assertSee('09171234567')
            ->assertSee('123 Example Street, Quezon City')
            ->assertSee('₱45.99')->assertSee('₱91.98')->assertSee('Payment: Unpaid')
            ->assertSee('Payment method: GCash')
            ->assertSee('You have 1 order waiting for your response.')
            ->assertSee('View storefront')
            ->assertDontSee('Cart (0)')
            ->assertDontSee('href="'.route('cart').'"', false);
    }

    public function test_owner_can_accept_or_reject_pending_orders(): void
    {
        $this->asOwner();
        $this->freezeTime();
        $processedAt = now()->toIso8601String();
        $database = Mockery::mock(FirebaseDatabase::class);
        $items = [['id' => 'item1', 'name' => 'Shirt', 'quantity' => 2]];
        $root = [
            'orders' => ['one' => ['status' => 'pending', 'items' => $items]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 5]],
            'categories' => [],
        ];
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([$root, 'root-v1']);
        $database->shouldReceive('putRoot')->once()->with([
            'orders' => ['one' => ['status' => 'accepted', 'items' => $items, 'processed_at' => $processedAt]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 3]],
            'categories' => [],
        ], 'root-v1')->andReturn(true);
        $database->shouldReceive('getWithEtag')->once()->with('orders/two')->andReturn([['status' => 'pending'], 'v2']);
        $database->shouldReceive('put')->once()->with(
            'orders/two',
            ['status' => 'rejected', 'processed_at' => $processedAt],
            'v2',
        )->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('deductStockForOrder')->once()->with($root['products'], $items)
            ->andReturn(['item1' => ['name' => 'Shirt', 'stock_quantity' => 3]]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/one', ['status' => 'accepted'])->assertRedirect('/seller/orders');
        $this->post('/seller/orders/two', ['status' => 'rejected'])->assertRedirect('/seller/orders');
        $this->post('/seller/orders/two', ['status' => 'pending'])->assertSessionHasErrors('status');
    }

    public function test_order_cannot_be_accepted_when_stock_is_insufficient(): void
    {
        $this->asOwner();
        $items = [['id' => 'item1', 'name' => 'Shirt', 'quantity' => 2]];
        $database = Mockery::mock(FirebaseDatabase::class);
        $root = [
            'orders' => ['one' => ['status' => 'pending', 'items' => $items]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 1]],
        ];
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([$root, 'root-v1']);
        $database->shouldNotReceive('putRoot');
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('deductStockForOrder')->once()->with($root['products'], $items)
            ->andReturn('Not enough stock remains for Shirt.');
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/one', ['status' => 'accepted'])
            ->assertRedirect('/seller/orders')
            ->assertSessionHas('error', 'Cannot accept this order. Not enough stock remains for Shirt. Update stock or reject the order.');
    }

    public function test_dashboard_summarizes_orders_by_status(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('orders')->andReturn([
            'one' => ['customer_name' => 'Alex', 'status' => 'pending', 'items' => [['name' => 'Tee', 'quantity' => 1]]],
            'two' => ['customer_name' => 'Sam', 'status' => 'pending', 'items' => [['name' => 'Jacket', 'quantity' => 1]]],
            'three' => [
                'customer_name' => 'Lee',
                'status' => 'accepted',
                'items' => [['name' => 'Shorts', 'quantity' => 1]],
                'processed_at' => '2024-01-03T00:00:00+00:00',
            ],
            'four' => [
                'customer_name' => 'Mo',
                'status' => 'rejected',
                'items' => [['name' => 'Cap', 'quantity' => 1]],
                'processed_at' => '2024-01-04T00:00:00+00:00',
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get('/seller/orders')->assertOk()->assertSeeTextInOrder([
            'Total orders', '4', 'Pending', '2', 'Accepted', '1', 'Rejected', '1',
        ])->assertSee('/seller/orders/one', false)
            ->assertSee('aria-controls="accepted-history-dialog"', false)
            ->assertSee('aria-controls="rejected-history-dialog"', false)
            ->assertSee('<dialog class="seller-history-dialog" id="accepted-history-dialog"', false)
            ->assertSee('<dialog class="seller-history-dialog" id="rejected-history-dialog"', false)
            ->assertSee('Tee')->assertSee('Jacket')
            ->assertSee('Shorts')->assertSee('Cap')
            ->assertSee('Accepted history')->assertSee('Rejected history')
            ->assertSee('Processed Jan 3, 2024 12:00 AM')
            ->assertSee('Processed Jan 4, 2024 12:00 AM')
            ->assertSee('2 ORDERS');
    }

    public function test_order_revision_changes_when_a_customer_order_arrives(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('orders')->andReturn(
            ['order1' => ['status' => 'pending']],
            [
                'order1' => ['status' => 'pending'],
                'order2' => ['status' => 'pending'],
            ],
        );
        $this->app->instance(FirebaseDatabase::class, $database);

        $initialRevision = $this->get('/seller/orders/revision')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('revision');
        $updatedRevision = $this->get('/seller/orders/revision')->assertOk()->json('revision');

        $this->assertIsString($initialRevision);
        $this->assertIsString($updatedRevision);
        $this->assertNotSame($initialRevision, $updatedRevision);
    }

    public function test_conflicting_order_decisions_do_not_overwrite_the_first_decision(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->twice()->with('orders/one')
            ->andReturn([['status' => 'pending'], 'v1'], [['status' => 'accepted'], 'v2']);
        $database->shouldReceive('put')->once()->with(
            'orders/one',
            Mockery::on(static fn (array $record): bool => $record['status'] === 'rejected'
                && is_string($record['processed_at'] ?? null)),
            'v1',
        )->andReturn(false);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/seller/orders/one', ['status' => 'rejected'])
            ->assertRedirect('/seller/orders')->assertSessionHas('error', 'This order has already been processed.');
    }

    public function test_a_concurrent_stock_change_blocks_an_order_acceptance(): void
    {
        $this->asOwner();
        $items = [['id' => 'item1', 'name' => 'Shirt', 'quantity' => 2]];
        $firstRoot = [
            'orders' => ['one' => ['status' => 'pending', 'items' => $items]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 2]],
        ];
        $secondRoot = [
            'orders' => ['one' => ['status' => 'pending', 'items' => $items]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 1]],
        ];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getRootWithEtag')->twice()->andReturn(
            [$firstRoot, 'root-v1'],
            [$secondRoot, 'root-v2'],
        );
        $database->shouldReceive('putRoot')->once()->andReturn(false);
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('deductStockForOrder')->twice()
            ->andReturn(['item1' => ['name' => 'Shirt', 'stock_quantity' => 0]], 'Not enough stock remains for Shirt.');
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/one', ['status' => 'accepted'])
            ->assertRedirect('/seller/orders')
            ->assertSessionHas('error', 'Cannot accept this order. Not enough stock remains for Shirt. Update stock or reject the order.');
    }

    public function test_unknown_order_cannot_be_updated(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([['orders' => []], 'v1']);
        $database->shouldNotReceive('put');
        $database->shouldNotReceive('putRoot');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/seller/orders/missing', ['status' => 'accepted'])->assertNotFound();
    }

    private function asOwner(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.seller_uid' => 'owner']);
        $this->actingAs($this->user('owner'));
    }

    private function user(string $uid): GenericUser
    {
        return new GenericUser(['id' => $uid, 'firebase_uid' => $uid, 'name' => 'User', 'email' => 'user@example.com']);
    }
}
