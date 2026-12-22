<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Mockery;
use Tests\TestCase;

class ProductCatalogInventoryTest extends TestCase
{
    public function test_legacy_products_without_stock_start_at_zero(): void
    {
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('categories')->andReturn([]);
        $database->shouldReceive('get')->once()->with('products')->andReturn([
            'item1' => [
                'name' => 'Legacy Jacket',
                'category' => 'jackets',
                'description' => 'An older catalog item.',
                'price_cents' => 4599,
                'image_url' => null,
            ],
        ]);
        $catalog = new ProductCatalog($database);

        $this->assertSame(0, $catalog->all()['item1']['stock_quantity']);
    }

    public function test_order_quantities_for_multiple_sizes_are_aggregated_before_deduction(): void
    {
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('getWithEtag');
        $database->shouldNotReceive('put');
        $catalog = new ProductCatalog($database);

        $result = $catalog->deductStockForOrder(['item1' => ['name' => 'Jacket', 'stock_quantity' => 6]], [
            ['id' => 'item1', 'name' => 'Jacket', 'size' => 'S', 'quantity' => 2],
            ['id' => 'item1', 'name' => 'Jacket', 'size' => 'M', 'quantity' => 2],
        ]);

        $this->assertSame(['item1' => ['name' => 'Jacket', 'stock_quantity' => 2]], $result);
    }

    public function test_insufficient_stock_does_not_modify_products(): void
    {
        $products = ['item1' => ['name' => 'Jacket', 'stock_quantity' => 1]];
        $catalog = new ProductCatalog(Mockery::mock(FirebaseDatabase::class));

        $result = $catalog->deductStockForOrder($products, [
            ['id' => 'item1', 'name' => 'Jacket', 'quantity' => 2],
        ]);

        $this->assertSame('Not enough stock remains for Jacket.', $result);
        $this->assertSame(['item1' => ['name' => 'Jacket', 'stock_quantity' => 1]], $products);
    }

    public function test_orders_without_product_references_cannot_be_accepted(): void
    {
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldNotReceive('getWithEtag');
        $database->shouldNotReceive('put');
        $catalog = new ProductCatalog($database);

        $result = $catalog->deductStockForOrder([], [
            ['name' => 'Legacy Jacket', 'quantity' => 1],
        ]);

        $this->assertSame(
            'This order contains an item without a product reference and cannot be accepted.',
            $result,
        );
    }
}
