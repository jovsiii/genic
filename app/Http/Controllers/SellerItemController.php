<?php

namespace App\Http\Controllers;

use App\FirebaseStorage;
use App\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class SellerItemController extends Controller
{
    public function index(ProductCatalog $catalog): View
    {
        return view('seller.items', [
            'products' => $catalog->all(),
            'categories' => ProductCatalog::CATEGORIES,
        ]);
    }

    public function store(Request $request, ProductCatalog $catalog, FirebaseStorage $storage): RedirectResponse
    {
        $product = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', Rule::in(array_keys(ProductCatalog::CATEGORIES))],
            'description' => ['required', 'string', 'max:500'],
            'image_url' => ['nullable', 'url:https', 'max:2048'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'prohibits:image_url'],
        ]);

        $image = $product['image'] ?? null;
        unset($product['image']);
        $product['image_url'] ??= null;
        $imageId = null;
        if ($image !== null) {
            $imageId = (string) Str::uuid();
            $storage->uploadProductImage($imageId, $image);
            $product['image_url'] = route('product-images.show', $imageId, absolute: false);
        }

        try {
            $catalog->create($product);
        } catch (Throwable $exception) {
            if ($imageId !== null) {
                Log::warning('A product image may need cleanup after the product save failed.', ['image_id' => $imageId]);
            }

            throw $exception;
        }

        return redirect()->route('seller.items.index')->with('success', 'Item added to your store.');
    }
}
