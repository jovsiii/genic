<?php

namespace Tests\Feature;

use App\CloudinaryStorage;
use App\FirebaseDatabase;
use App\Models\User;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class SellerItemControllerTest extends TestCase
{
    public function test_owner_is_authorized_by_firebase_uid_with_eloquent_user_provider(): void
    {
        config([
            'auth.providers.users.driver' => 'eloquent',
            'services.firebase.seller_uid' => 'owner',
        ]);
        $owner = new User([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'firebase_uid' => 'owner',
        ]);
        $owner->id = 42;

        $this->actingAs($owner);

        $this->assertTrue(Gate::allows('manage-seller-orders'));
    }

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
        $this->get(route('seller.items.edit', 'item1'))->assertForbidden();
        $this->put(route('seller.items.update', 'item1'))->assertForbidden();
    }

    public function test_owner_can_view_saved_items_and_an_escaped_add_item_form(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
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
            ->assertSee('Filter added items by category')
            ->assertSee('data-seller-category-filter="all"', false)
            ->assertSee('data-seller-category-filter="tshirts"', false)
            ->assertSee('data-seller-product-category="tshirts"', false)
            ->assertSee('View storefront')
            ->assertDontSee('Cart (0)')
            ->assertDontSee('href="'.route('cart').'"', false)
            ->assertSee('name="images[]"', false)
            ->assertSee('multiple', false)
            ->assertSee('id="image-previews"', false)
            ->assertSee('aria-label="Selected item photos"', false)
            ->assertSee('Choose at least one photo')
            ->assertSee('js/seller-items.js', false)
            ->assertDontSee('name="image_url"', false)
            ->assertDontSee('IMAGE URL')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('name="category"', false)
            ->assertSee('value="__new_category__"', false)
            ->assertSee('ADD A CATEGORY')
            ->assertSee('name="new_category"', false)
            ->assertSee('name="sizes[]"', false)
            ->assertSee('AVAILABLE SIZES')
            ->assertSee('A soft everyday tee.');
    }

    public function test_owner_can_add_a_storefront_item(): void
    {
        $this->asOwner();
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldReceive('uploadProductImage')->once()
            ->withArgs(fn (string $id, UploadedFile $image): bool => Str::isUuid($id)
                && $image->getClientOriginalName() === 'tee.png')
            ->andReturn('https://images.example.com/tee.png');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $savedPath = null;
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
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
            'price' => '29.95',
            'stock_quantity' => '7',
            'images' => [UploadedFile::fake()->createWithContent('tee.png', 'image data')],
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item added to your store.');

        $this->assertIsString($savedPath);
        $this->assertTrue(Str::isUuid(substr($savedPath, strlen('products/'))));
        $this->assertSame([
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'stock_quantity' => 7,
            'sizes' => [],
            'stock_by_size' => [],
            'price_cents' => 2995,
            'image_urls' => ['https://images.example.com/tee.png'],
            'image_url' => 'https://images.example.com/tee.png',
        ], $savedProduct);
    }

    public function test_item_creation_requires_the_item_details(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'))->assertSessionHasErrors([
            'name' => 'The name field is required.',
            'category' => 'The category field is required.',
            'description' => 'The description field is required.',
            'price' => 'The price field is required.',
            'images' => 'The images field is required.',
        ]);
    }

    public function test_owner_can_delete_an_item(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()
            ->with('products/item1')
            ->andReturn([['name' => 'The New Tee'], 'v1']);
        $database->shouldReceive('delete')->once()->with('products/item1');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->delete(route('seller.items.destroy', 'item1'))
            ->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item deleted.');
    }

    public function test_item_creation_rejects_a_zero_price(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'price' => '0',
        ])->assertSessionHasErrors([
            'price' => 'The price field must be at least 0.01.',
        ]);
    }

    public function test_item_creation_rejects_negative_stock(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'price' => '29.95',
            'stock_quantity' => -1,
        ])->assertSessionHasErrors('stock_quantity');
    }

    public function test_owner_can_save_available_sizes_for_a_storefront_item(): void
    {
        $this->asOwner();
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldReceive('uploadProductImage')->once()->andReturn('https://images.example.com/sized-tee.png');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $product) use (&$savedProduct): bool {
                $savedProduct = $product;

                return str_starts_with($path, 'products/');
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Sized Tee',
            'category' => 'tshirts',
            'description' => 'An everyday tee in selected sizes.',
            'price' => '29.95',
            'stock_by_size' => ['S' => '2', 'M' => '5', 'L' => '1'],
            'sizes' => ['S', 'M', 'L'],
            'images' => [UploadedFile::fake()->createWithContent('sized-tee.png', 'image data')],
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item added to your store.');

        $this->assertSame(['S', 'M', 'L'], $savedProduct['sizes']);
        $this->assertSame(['S' => 2, 'M' => 5, 'L' => 1], $savedProduct['stock_by_size']);
        $this->assertSame(8, $savedProduct['stock_quantity']);
    }

    public function test_item_creation_rejects_unavailable_sizes(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Sized Tee',
            'category' => 'tshirts',
            'description' => 'An everyday tee.',
            'price' => '29.95',
            'sizes' => ['CUSTOM'],
        ])->assertSessionHasErrors([
            'sizes.0' => 'The selected sizes.0 is invalid.',
        ]);
    }

    public function test_item_creation_rejects_unknown_categories(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'not-a-category',
            'description' => 'An easy everyday layer.',
            'price' => '29.95',
        ])->assertSessionHasErrors(['category' => 'The selected category is invalid.']);
    }

    public function test_owner_can_create_a_shared_category_and_see_it_as_a_storefront_filter(): void
    {
        $this->asOwner();
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldReceive('uploadProductImage')->once()->andReturn('https://images.example.com/hoodie.png');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $savedCategory = null;
        $savedProduct = null;
        $categoryKey = null;
        $categoryList = [];
        $categoryReads = 0;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('categories')->andReturnUsing(
            function () use (&$categoryList, &$categoryReads): array {
                if ($categoryReads++ === 0) {
                    return [];
                }

                return $categoryList;
            },
        );
        $database->shouldReceive('get')->once()->with('products')->andReturnUsing(
            function () use (&$savedProduct): array {
                return ['item1' => $savedProduct];
            },
        );
        $database->shouldReceive('put')->twice()
            ->withArgs(function (string $path, mixed $value, ?string $etag = null) use (&$categoryKey, &$categoryList, &$savedCategory, &$savedProduct): bool {
                if (str_starts_with($path, 'categories/')) {
                    $categoryKey = substr($path, strlen('categories/'));
                    $savedCategory = $value;
                    $categoryList[$categoryKey] = $value;

                    return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $categoryKey) === 1
                        && $value === 'Hoodies <script>alert(1)</script>'
                        && $etag === null;
                }

                if (str_starts_with($path, 'products/')) {
                    $savedProduct = $value;

                    return $etag === null;
                }

                return false;
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Weekend Hoodie',
            'category' => '__new_category__',
            'new_category' => 'Hoodies <script>alert(1)</script>',
            'description' => 'A soft weekend layer.',
            'price' => '54.00',
            'stock_quantity' => '4',
            'images' => [UploadedFile::fake()->createWithContent('hoodie.png', 'image data')],
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item added to your store.');

        $this->assertSame('Hoodies <script>alert(1)</script>', $savedCategory);
        $this->assertSame($categoryKey, $savedProduct['category']);
        $this->get(route('home'))->assertOk()
            ->assertSee('data-filter="'.$categoryKey.'"', false)
            ->assertSee('Hoodies &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Weekend Hoodie');
    }

    public function test_owner_can_edit_item_details_without_changing_existing_photos(): void
    {
        $this->asOwner();
        $original = [
            'name' => 'Original Jacket',
            'category' => 'jackets',
            'description' => 'An older catalog item.',
            'price_cents' => 9999,
            'image_url' => 'https://images.example.com/front.jpg',
            'image_urls' => [
                'https://images.example.com/front.jpg',
                'https://images.example.com/back.jpg',
            ],
        ];
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn(['item1' => $original]);
        $database->shouldReceive('getWithEtag')->once()->with('products/item1')->andReturn([$original, 'etag-1']);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $product, ?string $etag = null) use (&$savedProduct): bool {
                $savedProduct = $product;

                return $path === 'products/item1' && $etag === 'etag-1';
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->put(route('seller.items.update', 'item1'), [
            'name' => 'Updated Jacket',
            'category' => 'jackets',
            'description' => 'A refreshed description.',
            'price' => '125.50',
            'keep_image_urls' => $original['image_urls'],
            'stock_by_size' => ['L' => '3', 'XL' => '5'],
            'sizes' => ['L', 'XL'],
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item updated.');

        $this->assertSame([
            ...$original,
            'name' => 'Updated Jacket',
            'description' => 'A refreshed description.',
            'price_cents' => 12550,
            'sizes' => ['L', 'XL'],
            'stock_by_size' => ['L' => 3, 'XL' => 5],
            'stock_quantity' => 8,
        ], $savedProduct);
    }

    public function test_owner_can_open_an_item_edit_form_with_saved_values_and_photo_controls(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => 'Original Jacket',
                'category' => 'jackets',
                'description' => 'An older catalog item.',
                'price_cents' => 9999,
                'image_url' => 'https://images.example.com/front.jpg',
                'image_urls' => ['https://images.example.com/front.jpg'],
                'sizes' => ['M', 'L'],
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('seller.items.edit', 'item1'))->assertOk()
            ->assertSee('Edit an')
            ->assertSee('value="Original Jacket"', false)
            ->assertSee('value="99.99"', false)
            ->assertSee('An older catalog item.', false)
            ->assertSee('name="sizes[]" value="M" checked', false)
            ->assertSee('name="keep_image_urls[]" value="https://images.example.com/front.jpg" checked', false)
            ->assertSee('front.jpg', false)
            ->assertSee('name="images[]"', false)
            ->assertSee('ADD NEW PHOTOS')
            ->assertSee(route('seller.items.update', 'item1'), false);
    }

    public function test_item_edits_cannot_change_existing_photos(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => 'Original Jacket',
                'category' => 'jackets',
                'description' => 'An older catalog item.',
                'price_cents' => 9999,
                'image_url' => 'https://images.example.com/front.jpg',
                'image_urls' => ['https://images.example.com/front.jpg'],
            ],
        ]);
        $database->shouldNotReceive('getWithEtag');
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->put(route('seller.items.update', 'item1'), [
            'name' => 'Updated Jacket',
            'category' => 'jackets',
            'description' => 'A refreshed description.',
            'price' => '125.50',
            'image_urls' => ['https://images.example.com/changed.jpg'],
        ])->assertSessionHasErrors('image_urls');
    }

    public function test_owner_can_remove_saved_photos_and_upload_new_photos_while_editing(): void
    {
        $this->asOwner();
        $original = [
            'name' => 'Original Jacket',
            'category' => 'jackets',
            'description' => 'An older catalog item.',
            'price_cents' => 9999,
            'image_url' => 'https://images.example.com/front.jpg',
            'image_urls' => [
                'https://images.example.com/front.jpg',
                'https://images.example.com/back.jpg',
            ],
        ];
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldReceive('uploadProductImage')->once()
            ->withArgs(fn (string $id, UploadedFile $image): bool => Str::isUuid($id)
                && $image->getClientOriginalName() === 'side.png')
            ->andReturn('https://images.example.com/side.png');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn(['item1' => $original]);
        $database->shouldReceive('getWithEtag')->once()->with('products/item1')->andReturn([$original, 'etag-1']);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $product, ?string $etag = null) use (&$savedProduct): bool {
                $savedProduct = $product;

                return $path === 'products/item1' && $etag === 'etag-1';
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->put(route('seller.items.update', 'item1'), [
            'name' => 'Updated Jacket',
            'category' => 'jackets',
            'description' => 'A refreshed description.',
            'price' => '125.50',
            'keep_image_urls' => ['https://images.example.com/back.jpg'],
            'images' => [UploadedFile::fake()->createWithContent('side.png', 'image data')],
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item updated.');

        $this->assertSame([
            'https://images.example.com/back.jpg',
            'https://images.example.com/side.png',
        ], $savedProduct['image_urls']);
        $this->assertSame('https://images.example.com/back.jpg', $savedProduct['image_url']);
    }

    public function test_item_edit_requires_at_least_one_existing_or_new_photo(): void
    {
        $this->asOwner();
        $original = [
            'name' => 'Original Jacket',
            'category' => 'jackets',
            'description' => 'An older catalog item.',
            'price_cents' => 9999,
            'image_url' => 'https://images.example.com/front.jpg',
            'image_urls' => ['https://images.example.com/front.jpg'],
        ];
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldNotReceive('uploadProductImage');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn(['item1' => $original]);
        $database->shouldNotReceive('getWithEtag');
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->put(route('seller.items.update', 'item1'), [
            'name' => 'Updated Jacket',
            'category' => 'jackets',
            'description' => 'A refreshed description.',
            'price' => '125.50',
            'keep_image_urls' => [],
        ])->assertSessionHasErrors([
            'images' => 'Keep at least one existing photo or upload a new photo.',
        ]);
    }

    public function test_item_edit_rejects_a_photo_url_that_does_not_belong_to_the_item(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => 'Original Jacket',
                'category' => 'jackets',
                'description' => 'An older catalog item.',
                'price_cents' => 9999,
                'image_url' => 'https://images.example.com/front.jpg',
                'image_urls' => ['https://images.example.com/front.jpg'],
            ],
        ]);
        $database->shouldNotReceive('getWithEtag');
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->put(route('seller.items.update', 'item1'), [
            'name' => 'Updated Jacket',
            'category' => 'jackets',
            'description' => 'A refreshed description.',
            'price' => '125.50',
            'keep_image_urls' => ['https://example.com/external.jpg'],
        ])->assertSessionHasErrors('keep_image_urls.0');
    }

    public function test_owner_can_reuse_a_saved_custom_category_for_another_item(): void
    {
        $this->asOwner();
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldReceive('uploadProductImage')->once()->andReturn('https://images.example.com/another-hoodie.png');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn(['hoodies' => 'Hoodies']);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $product) use (&$savedProduct): bool {
                $savedProduct = $product;

                return str_starts_with($path, 'products/');
            })
            ->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Another Hoodie',
            'category' => 'hoodies',
            'description' => 'Another soft layer.',
            'price' => '39.50',
            'stock_quantity' => '3',
            'images' => [UploadedFile::fake()->createWithContent('another-hoodie.png', 'image data')],
        ])->assertRedirect(route('seller.items.index'))
            ->assertSessionHas('success', 'Item added to your store.');

        $this->assertSame('hoodies', $savedProduct['category']);
    }

    public function test_owner_cannot_create_a_category_without_letters_or_numbers(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Weekend Hoodie',
            'category' => '__new_category__',
            'new_category' => '!!!',
            'description' => 'A soft weekend layer.',
            'price' => '54.00',
            'images' => [UploadedFile::fake()->createWithContent('hoodie.png', 'image data')],
        ])->assertSessionHasErrors([
            'new_category' => 'Enter a category name containing letters or numbers.',
        ]);
    }

    public function test_item_creation_rejects_url_based_images(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'The New Tee',
            'category' => 'tshirts',
            'description' => 'An easy everyday layer.',
            'image_url' => 'https://images.example.com/new-tee.jpg',
        ])->assertSessionHasErrors(['image_url' => 'The image url field is prohibited.']);
    }

    public function test_owner_can_upload_a_picture_and_see_it_on_the_storefront(): void
    {
        $this->asOwner();
        $this->configureCloudinary();
        Http::preventStrayRequests();
        $url = 'https://res.cloudinary.com/test-cloud/image/upload/product-images/example.png';
        Http::fake(['https://api.cloudinary.com/v1_1/test-cloud/image/upload' => Http::response(['secure_url' => $url])]);
        $image = UploadedFile::fake()->createWithContent('tee.png', 'image data');
        $saved = [];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('categories')->andReturn([], []);
        $database->shouldReceive('put')->once()->andReturnUsing(function (string $path, array $product) use (&$saved): bool {
            $saved[substr($path, strlen('products/'))] = $product;

            return true;
        });
        $database->shouldReceive('get')->once()->with('products')->andReturnUsing(function () use (&$saved): array {
            return $saved;
        });
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Picture Tee',
            'category' => 'tshirts',
            'description' => 'A new tee.',
            'price' => '29.95',
            'stock_quantity' => '9',
            'images' => [$image],
        ])->assertRedirect(route('seller.items.index'))->assertSessionHas('success');

        $this->assertSame($url, array_values($saved)[0]['image_url']);
        $this->assertSame([$url], array_values($saved)[0]['image_urls']);
        $this->get(route('home'))->assertOk()
            ->assertSee('Picture Tee')
            ->assertSee('class="seller-product-photo"  src="'.$url.'"', false)
            ->assertSee('data-product-images="[&quot;'.$url.'&quot;]"', false);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-key:test-secret'))
            && $request->hasFile('file', 'image data', 'product-image')
            && collect($request->data())->contains(fn (array $part): bool => $part['name'] === 'public_id'
                && str_starts_with($part['contents'], 'product-images/')
                && Str::isUuid(substr($part['contents'], strlen('product-images/')))));
    }

    public function test_owner_can_upload_multiple_photos_and_show_them_in_the_consumer_gallery(): void
    {
        $this->asOwner();
        $this->configureCloudinary();
        Http::preventStrayRequests();
        $frontUrl = 'https://res.cloudinary.com/test-cloud/image/upload/product-images/front.png';
        $backUrl = 'https://res.cloudinary.com/test-cloud/image/upload/product-images/back.png';
        $sideUrl = 'https://res.cloudinary.com/test-cloud/image/upload/product-images/side.png';
        Http::fakeSequence('https://api.cloudinary.com/v1_1/test-cloud/image/upload')
            ->push(['secure_url' => $frontUrl])
            ->push(['secure_url' => $backUrl])
            ->push(['secure_url' => $sideUrl]);
        $savedProduct = null;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('categories')->andReturn([], []);
        $database->shouldReceive('put')->once()
            ->withArgs(function (string $path, array $product) use (&$savedProduct): bool {
                $savedProduct = $product;

                return str_starts_with($path, 'products/');
            })
            ->andReturn(true);
        $database->shouldReceive('get')->once()->with('products')->andReturnUsing(
            function () use (&$savedProduct): array {
                return ['item1' => $savedProduct];
            },
        );
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Two-Sided Jacket',
            'category' => 'jackets',
            'description' => 'A jacket with photos of both sides.',
            'price' => '89.00',
            'stock_quantity' => '2',
            'images' => [
                UploadedFile::fake()->createWithContent('front.png', 'front image data'),
                UploadedFile::fake()->createWithContent('back.png', 'back image data'),
                UploadedFile::fake()->createWithContent('side.png', 'side image data'),
            ],
        ])->assertRedirect(route('seller.items.index'))->assertSessionHas('success');

        $this->assertSame($frontUrl, $savedProduct['image_url']);
        $this->assertSame([$frontUrl, $backUrl, $sideUrl], $savedProduct['image_urls']);
        $this->get(route('home'))->assertOk()
            ->assertSee('data-product-images="[&quot;'.$frontUrl.'&quot;,&quot;'.$backUrl.'&quot;,&quot;'.$sideUrl.'&quot;]"', false);

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->hasFile('file', 'front image data', 'product-image'));
        Http::assertSent(fn (Request $request): bool => $request->hasFile('file', 'back image data', 'product-image'));
        Http::assertSent(fn (Request $request): bool => $request->hasFile('file', 'side image data', 'product-image'));
    }

    public function test_item_creation_rejects_url_images_when_uploaded_photos_are_present(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldNotReceive('uploadProductImage');
        $this->app->instance(CloudinaryStorage::class, $storage);

        $this->post(route('seller.items.store'), [
            'name' => 'Tee',
            'category' => 'tshirts',
            'description' => 'A tee.',
            'image_url' => 'https://example.com/image.jpg',
            'images' => [UploadedFile::fake()->createWithContent('tee.png', 'image data')],
        ])->assertSessionHasErrors('image_url');
    }

    public function test_a_failed_picture_upload_does_not_save_the_item(): void
    {
        $this->asOwner();
        $this->configureCloudinary();
        Http::preventStrayRequests();
        Http::fake(['https://api.cloudinary.com/v1_1/test-cloud/image/upload' => Http::response([], 401)]);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Tee',
            'category' => 'tshirts',
            'description' => 'A tee.',
            'price' => '25.00',
            'images' => [UploadedFile::fake()->createWithContent('tee.png', 'image data')],
        ])->assertInternalServerError();
        Http::assertSentCount(1);
    }

    public function test_a_partial_gallery_upload_does_not_save_and_logs_images_for_cleanup(): void
    {
        $this->asOwner();
        $this->configureCloudinary();
        Http::preventStrayRequests();
        Http::fakeSequence('https://api.cloudinary.com/v1_1/test-cloud/image/upload')
            ->push(['secure_url' => 'https://res.cloudinary.com/test-cloud/image/upload/product-images/front.png'])
            ->push([], 503);
        Log::spy();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Two-Sided Jacket',
            'category' => 'jackets',
            'description' => 'A jacket with photos of both sides.',
            'price' => '89.00',
            'images' => [
                UploadedFile::fake()->createWithContent('front.png', 'front image data'),
                UploadedFile::fake()->createWithContent('back.png', 'back image data'),
            ],
        ])->assertInternalServerError();

        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_a_missing_cloudinary_configuration_does_not_save_the_item(): void
    {
        $this->asOwner();
        config(['services.cloudinary.cloud_name' => null]);
        Http::preventStrayRequests();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Tee',
            'category' => 'tshirts',
            'description' => 'A tee.',
            'price' => '25.00',
            'images' => [UploadedFile::fake()->createWithContent('tee.png', 'image data')],
        ])->assertInternalServerError();
        Http::assertNothingSent();
    }

    public function test_an_invalid_cloudinary_image_url_does_not_save_the_item(): void
    {
        $this->asOwner();
        $this->configureCloudinary();
        Http::preventStrayRequests();
        Http::fake(['https://api.cloudinary.com/v1_1/test-cloud/image/upload' => Http::response(['secure_url' => 'http://example.com/image.png'])]);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), [
            'name' => 'Tee',
            'category' => 'tshirts',
            'description' => 'A tee.',
            'price' => '25.00',
            'images' => [UploadedFile::fake()->createWithContent('tee.png', 'image data')],
        ])->assertInternalServerError();
        Http::assertSentCount(1);
    }

    public function test_unsupported_or_oversized_pictures_are_rejected(): void
    {
        $this->asOwner();
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldNotReceive('uploadProductImage');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $details = ['name' => 'Tee', 'category' => 'tshirts', 'description' => 'A tee.', 'price' => '25.00'];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with('categories')->andReturn([], []);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post(route('seller.items.store'), $details + [
            'images' => [UploadedFile::fake()->createWithContent('document.txt', 'not an image')],
        ])->assertSessionHasErrors('images.0');
        $this->post(route('seller.items.store'), $details + [
            'images' => [UploadedFile::fake()->createWithContent('large.png', 'image data')->size(2049)],
        ])->assertSessionHasErrors('images.0');
    }

    public function test_a_text_file_disguised_as_a_picture_is_rejected(): void
    {
        $this->asOwner();
        $storage = Mockery::mock(CloudinaryStorage::class);
        $storage->shouldNotReceive('uploadProductImage');
        $this->app->instance(CloudinaryStorage::class, $storage);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldNotReceive('put');
        $this->app->instance(FirebaseDatabase::class, $database);
        $file = UploadedFile::fake()->createWithContent('fake.png', 'not an image');
        $disguisedFile = new UploadedFile($file->getRealPath(), 'fake.png', 'image/png', null, true);

        $this->post(route('seller.items.store'), [
            'name' => 'Tee',
            'category' => 'tshirts',
            'description' => 'A tee.',
            'price' => '25.00',
            'images' => [$disguisedFile],
        ])->assertSessionHasErrors('images.0');
    }

    public function test_items_without_a_firebase_image_url_still_display(): void
    {
        $this->asOwner();
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => ['name' => 'No Picture', 'category' => 'tshirts', 'description' => 'A tee.'],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('seller.items.index'))->assertOk()->assertSee('No Picture')->assertSee('IMAGE COMING SOON');
    }

    public function test_legacy_single_photo_products_remain_in_the_consumer_gallery(): void
    {
        $url = 'https://images.example.com/legacy-tee.jpg';
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => 'Legacy Tee',
                'category' => 'tshirts',
                'description' => 'An older catalog item.',
                'image_url' => $url,
            ],
        ]);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->get(route('home'))->assertOk()
            ->assertSee('Legacy Tee')
            ->assertSee('data-product-images="[&quot;'.$url.'&quot;]"', false);
    }

    private function configureCloudinary(): void
    {
        config([
            'services.cloudinary.cloud_name' => 'test-cloud',
            'services.cloudinary.api_key' => 'test-key',
            'services.cloudinary.api_secret' => 'test-secret',
        ]);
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
