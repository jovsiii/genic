<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\FirebaseStorage;
use App\Mail\OrderReceived;
use App\ProductCatalog;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class ConsumerOrderControllerTest extends TestCase
{
    public function test_customer_can_add_item_to_cart_and_remain_on_storefront(): void
    {
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->twice()->andReturn([
            'item1' => $this->product(),
        ]);
        $catalog->shouldReceive('categories')->once()->andReturn(['jackets' => 'JACKETS']);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 2,
            'destination' => 'storefront',
        ])->assertRedirect(route('home'))
            ->assertSessionHas('cart', ['item1' => 2])
            ->assertSessionHas('success', 'Weekend Jacket added to your cart.');

        $this->get(route('home'))->assertOk()
            ->assertSee('CART (2)', false)
            ->assertSee('Weekend Jacket added to your cart.');
    }

    public function test_customer_can_place_order_directly_when_adding_a_priced_item(): void
    {
        $this->configureGcash();
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->twice()->andReturn([
            'item1' => $this->product(),
        ]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->post(route('cart.items.store'), [
            'product_id' => 'item1',
            'quantity' => 2,
            'destination' => 'checkout',
        ])->assertRedirect(route('checkout'))
            ->assertSessionHas('cart', ['item1' => 2]);

        $this->get(route('checkout'))->assertOk()
            ->assertSee('PLACE ORDER')
            ->assertSee('aria-label="Remove Weekend Jacket from your order"', false)
            ->assertSee('name="return_to" value="checkout"', false);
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
        $this->freezeTime();
        $this->configureGcash();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        config(['mail.from.address' => 'store-owner@gmail.com']);
        Mail::fake();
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
        $root = [
            'order_sequence' => 1041,
            'orders' => [],
            'products' => ['item1' => [
                'name' => 'Weekend Jacket',
                'sizes' => ['M'],
                'stock_quantity' => 5,
                'stock_by_size' => ['M' => 5],
            ]],
        ];
        $reservedProducts = ['item1' => [
            'name' => 'Weekend Jacket',
            'sizes' => ['M'],
            'stock_quantity' => 3,
            'stock_by_size' => ['M' => 3],
        ]];
        $database->shouldReceive('getRootWithEtag')->once()->andReturn([$root, 'root-v1']);
        $catalog->shouldReceive('deductStockForOrder')->once()
            ->with($root['products'], [[
                'id' => 'item1',
                'name' => 'Weekend Jacket',
                'category' => 'jackets',
                'image_url' => 'https://images.example.com/jacket.jpg',
                'size' => 'M',
                'quantity' => 2,
                'unit_price_cents' => 4599,
                'line_total_cents' => 9198,
            ]])->andReturn($reservedProducts);
        $database->shouldReceive('putRoot')->once()
            ->withArgs(function (array $updatedRoot, string $etag) use (&$savedPath, &$savedOrder): bool {
                $savedPath = 'orders/GNC-1042';
                $savedOrder = $updatedRoot['orders']['GNC-1042'] ?? null;

                return $etag === 'root-v1'
                    && ($updatedRoot['order_sequence'] ?? null) === 1042
                    && ($updatedRoot['products']['item1']['stock_quantity'] ?? null) === 3
                    && is_array($savedOrder);
            })->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('checkout.store'), [
            'customer_name' => 'Alex Customer',
            'customer_phone' => '09171234567',
            'delivery_address' => '123 Example Street, Quezon City',
            'total_cents' => 1,
        ])->assertRedirect(route('checkout.complete'))
            ->assertSessionMissing('cart')
            ->assertSessionHas('last_order_id', 'GNC-1042');

        $this->assertSame('orders/GNC-1042', $savedPath);
        $this->assertSame([
            'customer_name' => 'Alex Customer',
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
            'subtotal_cents' => 9198,
            'shipping_fee_cents' => 5000,
            'total_cents' => 14198,
            'currency' => 'PHP',
            'status' => 'pending',
            'payment_method' => 'gcash',
            'payment_status' => 'pending',
            'payment_flow' => 'gcash_proof',
            'stock_reserved' => true,
        ], array_diff_key($savedOrder, ['created_at' => true]));
        $this->assertSame(now()->toIso8601String(), $savedOrder['created_at']);
        Mail::assertSent(OrderReceived::class, fn (OrderReceived $mail): bool => $mail->hasTo('store-owner@gmail.com')
            && $mail->orderId === 'GNC-1042'
            && $mail->order['total_cents'] === 14198);
        $notification = Mail::sent(OrderReceived::class)->first();
        $this->assertNotNull($notification);
        $renderedNotification = $notification->render();
        $this->assertStringContainsString('GNC-1042', $renderedNotification);
        $this->assertStringContainsString('Alex Customer', $renderedNotification);
        $this->assertStringContainsString('141.98', $renderedNotification);
        $this->assertStringNotContainsString('Email:', $renderedNotification);
    }

    public function test_checkout_shows_the_flat_shipping_fee_and_immediate_gcash_payment(): void
    {
        $this->configureGcash();
        $this->withSession(['cart' => ['item1' => 1]]);
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('all')->once()->andReturn(['item1' => $this->product()]);
        $this->app->instance(ProductCatalog::class, $catalog);

        $this->get(route('checkout'))->assertOk()
            ->assertSee('GCash transfer')
            ->assertSee('receive your GCash payment instructions')
            ->assertDontSee('EMAIL ADDRESS')
            ->assertDontSee('name="customer_email"', false)
            ->assertSee('Flat shipping')
            ->assertSee('₱50.00');
    }

    public function test_order_payment_page_displays_the_amount_qr_and_gcash_account_details(): void
    {
        $this->configureGcash();
        $this->withSession(['last_order_id' => 'GNC-1042']);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with('orders/GNC-1042')->andReturn([[
            'customer_name' => 'Alex Customer',
            'items' => [['name' => 'Weekend Jacket', 'quantity' => 2]],
            'subtotal_cents' => 9198,
            'shipping_fee_cents' => 5000,
            'total_cents' => 14198,
            'status' => 'pending',
            'payment_status' => 'pending',
        ], 'v1']);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('checkout.complete'))->assertOk()
            ->assertSee('GNC-1042')
            ->assertSee('₱141.98')
            ->assertSee('09760000000')
            ->assertSee('Test Account')
            ->assertSee('images/gcash-qr.jpg')
            ->assertSee('download="genic-gcash-qr.jpg"', false)
            ->assertSee('name="reference_number"', false)
            ->assertSee('name="screenshot"', false)
            ->assertSee('PAYMENT SCREENSHOT <span>(OPTIONAL)</span>', false)
            ->assertSee('You can submit without an image.');
    }

    public function test_customer_can_submit_payment_proof_for_their_order(): void
    {
        $this->freezeTime();
        $this->withSession(['last_order_id' => 'GNC-1042']);
        $order = [
            'customer_name' => 'Alex Customer',
            'items' => [['name' => 'Weekend Jacket', 'quantity' => 2]],
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_flow' => 'gcash_proof',
            'stock_reserved' => true,
        ];
        $savedOrder = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with('orders/GNC-1042')->andReturn([$order, 'v1']);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $updatedOrder, string $etag) use (&$savedOrder): bool {
                $savedOrder = $updatedOrder;

                return $path === 'orders/GNC-1042' && $etag === 'v1';
            })->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $storage = Mockery::mock(FirebaseStorage::class);
        $storage->shouldReceive('uploadPaymentProof')->once()
            ->withArgs(fn (string $id, UploadedFile $screenshot): bool => preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
                $id,
            ) === 1 && $screenshot->getClientOriginalName() === 'payment.png');
        $storage->shouldNotReceive('deletePaymentProof');
        $this->app->instance(FirebaseStorage::class, $storage);

        $this->post(route('checkout.payment-proof.store'), [
            'reference_number' => '123456789012',
            'screenshot' => $this->paymentProofImage(),
            'sender_name' => 'Alex Customer',
            'sender_last_four' => '4567',
        ])->assertRedirect(route('checkout.complete'))
            ->assertSessionHas('success', 'Payment details submitted. The seller will verify your payment.');

        $this->assertSame('submitted', $savedOrder['payment_status']);
        $this->assertSame('123456789012', $savedOrder['payment_reference']);
        $this->assertSame('Alex Customer', $savedOrder['sender_name']);
        $this->assertSame('4567', $savedOrder['sender_last_four']);
        $this->assertSame(now()->toIso8601String(), $savedOrder['payment_proof_submitted_at']);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
            $savedOrder['proof_storage_id'],
        );
    }

    public function test_customer_can_submit_payment_reference_without_screenshot(): void
    {
        $this->freezeTime();
        $this->withSession(['last_order_id' => 'GNC-1042']);
        $order = [
            'customer_name' => 'Alex Customer',
            'items' => [['name' => 'Weekend Jacket', 'quantity' => 2]],
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_flow' => 'gcash_proof',
            'stock_reserved' => true,
        ];
        $savedOrder = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with('orders/GNC-1042')->andReturn([$order, 'v1']);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $updatedOrder, string $etag) use (&$savedOrder): bool {
                $savedOrder = $updatedOrder;

                return $path === 'orders/GNC-1042' && $etag === 'v1';
            })->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $storage = Mockery::mock(FirebaseStorage::class);
        $storage->shouldNotReceive('uploadPaymentProof');
        $storage->shouldNotReceive('deletePaymentProof');
        $this->app->instance(FirebaseStorage::class, $storage);

        $this->post(route('checkout.payment-proof.store'), [
            'reference_number' => '123456789012',
        ])->assertRedirect(route('checkout.complete'))
            ->assertSessionHas('success', 'Payment details submitted. The seller will verify your payment.');

        $this->assertSame('submitted', $savedOrder['payment_status']);
        $this->assertSame('123456789012', $savedOrder['payment_reference']);
        $this->assertArrayNotHasKey('proof_storage_id', $savedOrder);
    }

    public function test_payment_proof_requires_reference_number(): void
    {
        $this->withSession(['last_order_id' => 'GNC-1042']);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('getWithEtag');
        $this->app->instance(FirebaseDatabase::class, $database);
        $storage = Mockery::mock(FirebaseStorage::class);
        $storage->shouldNotReceive('uploadPaymentProof');
        $this->app->instance(FirebaseStorage::class, $storage);

        $this->post(route('checkout.payment-proof.store'))->assertSessionHasErrors(['reference_number']);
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

    public function test_customer_can_remove_an_item_from_checkout_and_remain_there(): void
    {
        $this->withSession(['cart' => ['item1--m' => 1, 'item2' => 2]]);

        $this->delete(route('cart.items.destroy', 'item1--m'), ['return_to' => 'checkout'])
            ->assertRedirect(route('checkout'))
            ->assertSessionHas('cart', ['item2' => 2])
            ->assertSessionHas('success', 'Item removed from your order.');
    }

    public function test_customer_cannot_remove_an_item_with_an_unapproved_return_destination(): void
    {
        $this->withSession(['cart' => ['item1' => 1]]);

        $this->delete(route('cart.items.destroy', 'item1'), ['return_to' => 'https://example.com'])
            ->assertSessionHasErrors('return_to')
            ->assertSessionHas('cart', ['item1' => 1]);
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

    private function configureGcash(): void
    {
        config([
            'services.gcash.number' => '09760000000',
            'services.gcash.account_name' => 'Test Account',
        ]);
    }

    private function paymentProofImage(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'payment.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j0XQAAAAASUVORK5CYII='),
        );
    }
}
