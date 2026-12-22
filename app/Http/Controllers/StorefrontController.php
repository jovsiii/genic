<?php

namespace App\Http\Controllers;

use App\ProductCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(ProductCatalog $catalog): View
    {
        $cacheStore = app()->environment('testing') ? 'array' : 'file';
        $catalogData = Cache::store($cacheStore)->remember(
            'storefront.catalog.v1',
            now()->addSeconds(15),
            function () use ($catalog): array {
                $categories = $catalog->categories();
                $sellerProducts = [];
                foreach ($catalog->all() as $id => $product) {
                    $product['id'] = $id;
                    $product['label'] = $categories[$product['category']];
                    $priceCents = $product['price_cents'] ?? null;
                    $product['price_label'] = $priceCents === null
                        ? null
                        : '₱'.number_format($priceCents / 100, 2);
                    $sellerProducts[] = $product;
                }

                return ['sellerProducts' => $sellerProducts, 'categories' => $categories];
            },
        );

        return view('storefront', $catalogData);
    }
}
