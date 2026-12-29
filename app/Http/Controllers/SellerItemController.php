<?php

namespace App\Http\Controllers;

use App\CloudinaryStorage;
use App\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class SellerItemController extends Controller
{
    public function index(ProductCatalog $catalog): View
    {
        $products = $catalog->all();

        return view('seller.items', [
            'products' => $products,
            'categories' => $catalog->categories(),
            'newCategoryOption' => ProductCatalog::NEW_CATEGORY_OPTION,
            'sizes' => ProductCatalog::SIZES,
            'editProduct' => null,
        ]);
    }

    public function edit(string $item, ProductCatalog $catalog): View
    {
        $products = $catalog->all();
        abort_unless(array_key_exists($item, $products), 404);

        return view('seller.items', [
            'products' => $products,
            'categories' => $catalog->categories(),
            'newCategoryOption' => ProductCatalog::NEW_CATEGORY_OPTION,
            'sizes' => ProductCatalog::SIZES,
            'editProduct' => $products[$item],
            'editProductId' => $item,
        ]);
    }

    public function store(Request $request, ProductCatalog $catalog, CloudinaryStorage $storage): RedirectResponse
    {
        $categories = $catalog->categories();
        $product = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', Rule::in([...array_keys($categories), ProductCatalog::NEW_CATEGORY_OPTION])],
            'new_category' => ['exclude_unless:category,'.ProductCatalog::NEW_CATEGORY_OPTION, 'required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'image_url' => ['prohibited'],
            'images' => ['required', 'array', 'min:1'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ...$this->sizeValidationRules(),
            ...$this->stockValidationRules($request),
        ]);

        if ($product['category'] === ProductCatalog::NEW_CATEGORY_OPTION) {
            try {
                $product['category'] = $catalog->createCategory($product['new_category']);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['new_category' => $exception->getMessage()]);
            }
        }

        unset($product['new_category']);
        $product['sizes'] = array_values(array_unique($product['sizes'] ?? []));
        $product = $this->normalizeStockData($product);
        $product['price_cents'] = $this->priceToCents((string) $product['price']);
        unset($product['price']);
        $images = $product['images'] ?? [];
        unset($product['images']);
        $product['image_urls'] = [];
        $product['image_url'] = null;
        $imageIds = [];

        try {
            foreach ($images as $image) {
                $imageId = (string) Str::uuid();
                $imageIds[] = $imageId;
                $product['image_urls'][] = $storage->uploadProductImage($imageId, $image);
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

    public function update(Request $request, string $item, ProductCatalog $catalog, CloudinaryStorage $storage): RedirectResponse
    {
        $products = $catalog->all();
        $existingProduct = $products[$item] ?? null;
        abort_unless($existingProduct !== null, 404);
        $existingImageUrls = $existingProduct['image_urls'];
        $product = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', Rule::in(array_keys($catalog->categories()))],
            'description' => ['required', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'image_url' => ['prohibited'],
            'image_urls' => ['prohibited'],
            'keep_image_urls' => ['sometimes', 'array'],
            'keep_image_urls.*' => ['required', 'string', 'distinct', Rule::in($existingImageUrls)],
            'images' => ['sometimes', 'array', 'max:10'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ...$this->sizeValidationRules(),
            ...$this->stockValidationRules($request),
        ]);

        $keptImageUrls = $product['keep_image_urls'] ?? [];
        $images = $product['images'] ?? [];
        if ($keptImageUrls === [] && $images === []) {
            throw ValidationException::withMessages([
                'images' => 'Keep at least one existing photo or upload a new photo.',
            ]);
        }

        $product['sizes'] = array_values(array_unique($product['sizes'] ?? []));
        $product = $this->normalizeStockData($product);
        $product['price_cents'] = $this->priceToCents((string) $product['price']);
        unset($product['price'], $product['keep_image_urls'], $product['images']);

        $uploadedImageIds = [];
        try {
            foreach ($images as $image) {
                $imageId = (string) Str::uuid();
                $uploadedImageIds[] = $imageId;
                $keptImageUrls[] = $storage->uploadProductImage($imageId, $image);
            }

            $product['image_urls'] = array_values($keptImageUrls);
            $product['image_url'] = $product['image_urls'][0] ?? null;
            abort_unless($catalog->update($item, $product), 404);
        } catch (Throwable $exception) {
            foreach ($uploadedImageIds as $imageId) {
                Log::warning('A Cloudinary product image may need cleanup after item update failed.', ['image_id' => $imageId]);
            }

            throw $exception;
        }

        return redirect()->route('seller.items.index')->with('success', 'Item updated.');
    }

    public function destroy(string $item, ProductCatalog $catalog): RedirectResponse
    {
        abort_unless($catalog->delete($item), 404);

        return redirect()->route('seller.items.index')->with('success', 'Item deleted.');
    }

    private function priceToCents(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function sizeValidationRules(): array
    {
        return [
            'sizes' => ['nullable', 'array', 'max:'.count(ProductCatalog::SIZES)],
            'sizes.*' => ['required', 'string', 'distinct', Rule::in(ProductCatalog::SIZES)],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function stockValidationRules(Request $request): array
    {
        $hasSizes = is_array($request->input('sizes')) && $request->input('sizes') !== [];

        if ($hasSizes) {
            return [
                'stock_quantity' => ['prohibited'],
                'stock_by_size' => ['required', 'array'],
                'stock_by_size.*' => ['required', 'integer', 'min:0', 'max:999999'],
            ];
        }

        return [
            'stock_quantity' => ['sometimes', 'integer', 'min:0', 'max:999999'],
            'stock_by_size' => ['prohibited'],
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function normalizeStockData(array $product): array
    {
        if ($product['sizes'] === []) {
            $product['stock_quantity'] = (int) ($product['stock_quantity'] ?? 0);
            $product['stock_by_size'] = [];

            return $product;
        }

        $submittedStock = $product['stock_by_size'];
        $stockBySize = [];
        foreach ($product['sizes'] as $size) {
            if (! array_key_exists($size, $submittedStock)) {
                throw ValidationException::withMessages([
                    'stock_by_size.'.$size => 'Enter the available stock for size '.$size.'.',
                ]);
            }

            $stockBySize[$size] = (int) $submittedStock[$size];
        }

        foreach ($submittedStock as $size => $quantity) {
            if (! in_array((string) $size, $product['sizes'], true)) {
                throw ValidationException::withMessages([
                    'stock_by_size' => 'Enter stock only for the sizes selected for this item.',
                ]);
            }
        }

        $product['stock_by_size'] = $stockBySize;
        $product['stock_quantity'] = array_sum($stockBySize);

        return $product;
    }
}
