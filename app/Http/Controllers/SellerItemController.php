<?php

namespace App\Http\Controllers;

use App\CloudinaryStorage;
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

    public function store(Request $request, ProductCatalog $catalog, CloudinaryStorage $storage): RedirectResponse
    {
        $product = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', Rule::in(array_keys(ProductCatalog::CATEGORIES))],
            'description' => ['required', 'string', 'max:500'],
            'image_url' => ['nullable', 'url:https', 'max:2048'],
            'images' => ['nullable', 'array', 'prohibits:image_url'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $images = $product['images'] ?? [];
        unset($product['images']);
        $product['image_urls'] = [];
        $product['image_url'] ??= null;
        $imageIds = [];

        try {
            foreach ($images as $image) {
                $imageId = (string) Str::uuid();
                $imageIds[] = $imageId;
                $product['image_urls'][] = $storage->uploadProductImage($imageId, $image);
            }

            if ($product['image_urls'] === [] && $product['image_url'] !== null) {
                $product['image_urls'][] = $product['image_url'];
            }

            $product['image_url'] = $product['image_urls'][0] ?? null;
            $catalog->create($product);
        } catch (Throwable $exception) {
            foreach ($imageIds as $imageId) {
                Log::warning('A Cloudinary product image may need cleanup after item creation failed.', ['image_id' => $imageId]);
            }

            throw $exception;
        }

        return redirect()->route('seller.items.index')->with('success', 'Item added to your store.');
    }
}
