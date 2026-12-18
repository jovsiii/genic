<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class SellerItemControllerTest extends TestCase
{
    public function test_guests_and_customers_cannot_manage_items(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.seller_uid' => 'owner']);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('get');
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('seller.items.index'))->assertRedirect('/login');
        $this->actingAs($this->user('customer'))->get(route('seller.items.index'))->assertForbidden();
        $this->post(route('seller.items.store'))->assertForbidden();
    }

    public function test_owner_can_view_saved_items_and_an_escaped_add_item_form(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => '<script>alert(1)</script>',
                'category' => 'tshirts',
                'description' => 'A soft everyday tee.',
                'image_url' => null,
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('seller.items.index'))->assertOk()
            ->assertSee('Item details')
            ->assertSee('Added items')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('name="category"', false)
            ->assertSee('A soft everyday tee.');
    }

    public function test_owner_can_add_a_storefront_item(): void
    {
        $this->asOwner();
        $savedPath = null;
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, mixed $product, ?string $etag = null) use (&$savedPath, &$savedProduct): bool {
                $savedPath = $path;
                $savedProduct = $product;

                return preg_match('/^products\/[0-9a-f-]{36}$/D', $path) === 1 && $etag === null;
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'image_url' => 'https://images.example.com/new-tee.jpg',
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item added to your store.');

        $this->assertIsString($savedPath);
        $this->assertTrue(Str::isUuid(substr($savedPath, strlen('products/'))));
        $this->assertSame([
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'image_url' => 'https://images.example.com/new-tee.jpg',
        ], $savedProduct);
    }

    public function test_item_creation_requires_the_item_details(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'))->assertSessionHasErrors([
            'name' => 'The name field is required.',
            'category' => 'The category field is required.',
            'description' => 'The description field is required.',
        ]);
    }

    public function test_item_creation_rejects_unknown_categories(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'not-a-category',
            'description' => 'An easy everyday layer.',
        ])->assertSessionHasErrors(['category' => 'The selected category is invalid.']);
    }

    public function test_item_creation_rejects_non_https_image_urls(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'image_url' => 'http://images.example.com/new-tee.jpg',
        ])->assertSessionHasErrors(['image_url' => 'The image url field must be a valid URL.']);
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
