<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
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
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get('/seller/orders')->assertRedirect('/login');
        $this->actingAs($this->user('customer'))->get('/seller/orders')->assertForbidden();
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
                'payment_status' => 'unpaid',
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get('/seller/orders')->assertOk()
            ->assertSee('No orders yet.')
            ->assertDontSee('seller-pending-orders-notice', false);
        $this->get('/seller/orders')->assertOk()->assertSee('Shirt')->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('ACCEPT')->assertSee('REJECT')
            ->assertSee('alex@example.com')->assertSee('09171234567')
            ->assertSee('123 Example Street, Quezon City')
            ->assertSee('₱45.99')->assertSee('₱91.98')->assertSee('Payment: Unpaid')
            ->assertSee('You have 1 order waiting for your response.')
            ->assertSee('View storefront')
            ->assertDontSee('Cart (0)')
            ->assertDontSee('href="'.route('cart').'"', false);
    }

    public function test_owner_can_accept_or_reject_pending_orders(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with('orders/one')->andReturn([['status' => 'pending'], 'v1']);
        $database->shouldReceive('put')->once()->with('orders/one', ['status' => 'accepted'], 'v1')->andReturn(true);
        $database->shouldReceive('getWithEtag')->once()->with('orders/two')->andReturn([['status' => 'pending'], 'v2']);
        $database->shouldReceive('put')->once()->with('orders/two', ['status' => 'rejected'], 'v2')->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/seller/orders/one', ['status' => 'accepted'])->assertRedirect('/seller/orders');
        $this->post('/seller/orders/two', ['status' => 'rejected'])->assertRedirect('/seller/orders');
        $this->post('/seller/orders/two', ['status' => 'pending'])->assertSessionHasErrors('status');
    }

    public function test_dashboard_summarizes_orders_by_status(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('orders')->andReturn([
            'one' => ['customer_name' => 'Alex', 'status' => 'pending', 'items' => [['name' => 'Tee', 'quantity' => 1]]],
            'two' => ['customer_name' => 'Sam', 'status' => 'pending', 'items' => [['name' => 'Jacket', 'quantity' => 1]]],
            'three' => ['customer_name' => 'Lee', 'status' => 'accepted', 'items' => [['name' => 'Shorts', 'quantity' => 1]]],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get('/seller/orders')->assertOk()->assertSeeTextInOrder([
            'Total orders', '3', 'Pending', '2', 'Accepted', '1', 'Rejected', '0',
        ])->assertSee('/seller/orders/one', false)->assertDontSee('/seller/orders/three', false);
    }

    public function test_conflicting_order_decisions_do_not_overwrite_the_first_decision(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->twice()->with('orders/one')
            ->andReturn([['status' => 'pending'], 'v1'], [['status' => 'accepted'], 'v2']);
        $database->shouldReceive('put')->once()->with('orders/one', ['status' => 'rejected'], 'v1')->andReturn(false);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/seller/orders/one', ['status' => 'rejected'])
            ->assertRedirect('/seller/orders')->assertSessionHas('error', 'This order has already been processed.');
    }

    public function test_unknown_order_cannot_be_updated(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with('orders/missing')->andReturn([null, 'v1']);
        $database->shouldNotReceive('put');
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
