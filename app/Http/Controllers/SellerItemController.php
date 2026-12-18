<?php

namespace App\Http\Controllers;

use App\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SellerItemController extends Controller
{
    public function index(ProductCatalog $catalog): View
    {
        return view('seller.items', [
            'products' => $catalog->all(),
            'categories' => ProductCatalog::CATEGORIES,
        ]);
    }

    public function store(Request $request, ProductCatalog $catalog): RedirectResponse
    {
        $product = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', Rule::in(array_keys(ProductCatalog::CATEGORIES))],
            'description' => ['required', 'string', 'max:500'],
            'image_url' => ['nullable', 'url:https', 'max:2048'],
        ]);

        $product['image_url'] ??= null;
        $catalog->create($product);

        return redirect()->route('seller.items.index')->with('success', 'Item added to your store.');
    }
}
