<?php

namespace App\Http\Controllers;

use App\ProductCatalog;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(ProductCatalog $catalog): View
    {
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

        return view('storefront', ['sellerProducts' => $sellerProducts, 'categories' => $categories]);
    }
}
