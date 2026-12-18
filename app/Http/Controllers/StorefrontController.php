<?php

namespace App\Http\Controllers;

use App\ProductCatalog;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(ProductCatalog $catalog): View
    {
        $sellerProducts = [];
        foreach ($catalog->all() as $product) {
            $product['label'] = ProductCatalog::CATEGORIES[$product['category']];
            $sellerProducts[] = $product;
        }

        return view('storefront', ['sellerProducts' => $sellerProducts]);
    }
}
