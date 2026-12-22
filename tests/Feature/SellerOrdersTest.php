<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\FirebaseStorage;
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
        $this->get('/seller/orders/order1/payment-proof')->assertRedirect('/login');
        $this->actingAs($this->user('customer'))->get('/seller/orders')->assertForbidden();
        $this->get('/seller/orders/revision')->assertForbidden();
        $this->get('/seller/orders/order1/payment-proof')->assertForbidden();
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
        $acceptedRoot = [
            'orders' => ['one' => ['status' => 'pending', 'items' => $items]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 5]],
            'categories' => [],
        ];
        $rejectedRoot = [
            'orders' => ['two' => ['status' => 'pending']],
            'products' => [],
            'categories' => [],
        ];
        $database->shouldReceive('getRootWithEtag')->twice()->andReturn(
            [$acceptedRoot, 'root-v1'],
            [$rejectedRoot, 'root-v2'],
        );
        $database->shouldReceive('putRoot')->twice()->withArgs(
            static function (array $updatedRoot, string $etag) use ($processedAt): bool {
                if ($etag === 'root-v1') {
                    return ($updatedRoot['orders']['one']['status'] ?? null) === 'accepted'
                        && ($updatedRoot['products']['item1']['stock_quantity'] ?? null) === 3
                        && ($updatedRoot['orders']['one']['processed_at'] ?? null) === $processedAt;
                }

                return $etag === 'root-v2'
                    && ($updatedRoot['orders']['two']['status'] ?? null) === 'rejected'
                    && ($updatedRoot['orders']['two']['processed_at'] ?? null) === $processedAt;
            },
        )->andReturn(true, true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('deductStockForOrder')->once()->with($acceptedRoot['products'], $items)
            ->andReturn(['item1' => ['name' => 'Shirt', 'stock_quantity' => 3]]);
        $catalog->shouldNotReceive('restoreStockForOrder');
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/one', ['status' => 'accepted'])->assertRedirect('/seller/orders');
        $this->post('/seller/orders/two', ['status' => 'rejected'])->assertRedirect('/seller/orders');
        $this->post('/seller/orders/two', ['status' => 'pending'])->assertSessionHasErrors('status');
    }

    public function test_reserved_order_cannot_be_accepted_before_payment_proof_is_submitted(): void
    {
        $this->asOwner();
        $root = [
            'orders' => ['GNC-1042' => [
                'status' => 'pending',
                'payment_status' => 'pending',
                'payment_flow' => 'gcash_proof',
                'stock_reserved' => true,
                'items' => [['id' => 'item1', 'name' => 'Shirt', 'quantity' => 1]],
            ]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 4]],
        ];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([$root, 'root-v1']);
        $database->shouldNotReceive('putRoot');
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldNotReceive('deductStockForOrder');
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/GNC-1042', ['status' => 'accepted'])
            ->assertRedirect('/seller/orders')
            ->assertSessionHas('error', 'Cannot accept this order until the customer submits payment proof.');
    }

    public function test_rejecting_reserved_order_restores_stock_and_cancels_payment(): void
    {
        $this->asOwner();
        $this->freezeTime();
        $root = [
            'orders' => ['GNC-1042' => [
                'status' => 'pending',
                'payment_status' => 'pending',
                'payment_flow' => 'gcash_proof',
                'stock_reserved' => true,
                'items' => [['id' => 'item1', 'name' => 'Shirt', 'quantity' => 2]],
            ]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 3]],
        ];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([$root, 'root-v1']);
        $database->shouldReceive('putRoot')->once()->withArgs(
            static fn (array $updatedRoot, string $etag): bool => $etag === 'root-v1'
                && ($updatedRoot['orders']['GNC-1042']['status'] ?? null) === 'rejected'
                && ($updatedRoot['orders']['GNC-1042']['payment_status'] ?? null) === 'cancelled'
                && ($updatedRoot['orders']['GNC-1042']['stock_reserved'] ?? null) === false
                && ($updatedRoot['products']['item1']['stock_quantity'] ?? null) === 5,
        )->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('restoreStockForOrder')->once()
            ->with($root['products'], $root['orders']['GNC-1042']['items'])
            ->andReturn(['item1' => ['name' => 'Shirt', 'stock_quantity' => 5]]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/GNC-1042', ['status' => 'rejected'])
            ->assertRedirect('/seller/orders')
            ->assertSessionHas('success', 'Order rejected.');
    }

    public function test_accepting_reserved_order_marks_payment_paid_without_deducting_stock_twice(): void
    {
        $this->asOwner();
        $this->freezeTime();
        $root = [
            'orders' => ['GNC-1042' => [
                'status' => 'pending',
                'payment_status' => 'submitted',
                'payment_flow' => 'gcash_proof',
                'stock_reserved' => true,
                'items' => [['id' => 'item1', 'name' => 'Shirt', 'quantity' => 2]],
            ]],
            'products' => ['item1' => ['name' => 'Shirt', 'stock_quantity' => 3]],
        ];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([$root, 'root-v1']);
        $database->shouldReceive('putRoot')->once()->withArgs(
            static fn (array $updatedRoot, string $etag): bool => $etag === 'root-v1'
                && ($updatedRoot['orders']['GNC-1042']['status'] ?? null) === 'accepted'
                && ($updatedRoot['orders']['GNC-1042']['payment_status'] ?? null) === 'paid'
                && ($updatedRoot['orders']['GNC-1042']['stock_reserved'] ?? null) === false
                && ($updatedRoot['products']['item1']['stock_quantity'] ?? null) === 3,
        )->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldNotReceive('deductStockForOrder');
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post('/seller/orders/GNC-1042', ['status' => 'accepted'])
            ->assertRedirect('/seller/orders')
            ->assertSessionHas('success', 'Order accepted.');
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

    public function test_order_revision_changes_when_payment_proof_is_submitted(): void
    {
        $this->asOwner();
        $orders = ['GNC-1042' => ['status' => 'pending', 'payment_status' => 'pending']];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('orders')->andReturn(
            $orders,
            ['GNC-1042' => ['status' => 'pending', 'payment_status' => 'submitted']],
        );
        $this->app->instance(FirebaseDatabase::class, $database);

        $initialRevision = $this->get('/seller/orders/revision')->assertOk()->json('revision');
        $updatedRevision = $this->get('/seller/orders/revision')->assertOk()->json('revision');

        $this->assertNotSame($initialRevision, $updatedRevision);
    }

    public function test_owner_can_view_private_payment_proof(): void
    {
        $this->asOwner();
        $proofId = 'a1234567-1234-4123-8123-123456789abc';
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with('orders/GNC-1042')->andReturn([
            ['proof_storage_id' => $proofId],
            'v1',
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);
        $storage = Mockery::mock(FirebaseStorage::class);
        $storage->shouldReceive('getPaymentProof')->once()->with($proofId)
            ->andReturn(['body' => 'private proof image', 'mime' => 'image/png']);
        $this->app->instance(FirebaseStorage::class, $storage);

        $this->get(route('seller.orders.payment-proof', 'GNC-1042'))->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('private proof image');
    }

    public function test_conflicting_order_decisions_do_not_overwrite_the_first_decision(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getRootWithEtag')->twice()->andReturn(
            [['orders' => ['one' => ['status' => 'pending']], 'products' => []], 'v1'],
            [['orders' => ['one' => ['status' => 'accepted']], 'products' => []], 'v2'],
        );
        $database->shouldReceive('putRoot')->once()->withArgs(
            static fn (array $root, string $etag): bool => $etag === 'v1'
                && ($root['orders']['one']['status'] ?? null) === 'rejected'
                && is_string($root['orders']['one']['processed_at'] ?? null),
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
