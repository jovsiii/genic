<?php

namespace App;

use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ProductCatalog
{
    public const NEW_CATEGORY_OPTION = '__new_category__';

    public const CATEGORIES = [
        'tshirts' => 'T-SHIRTS',
        'longsleeve' => 'LONGSLEEVE',
        'jackets' => 'JACKETS',
        'jorts' => 'JORTS',
        'shorts' => 'SHORTS',
        'cargo-shorts' => 'CARGO SHORTS',
    ];

    public const SIZES = [
        'XS',
        'S',
        'M',
        'L',
        'XL',
        'XXL',
        '3XL',
        '28',
        '30',
        '32',
        '34',
        '36',
        '38',
        '40',
        'ONE SIZE',
    ];

    private ?array $categoryList = null;

    public function __construct(private FirebaseDatabase $database) {}

    /**
     * @return array<string, string>
     */
    public function categories(): array
    {
        if ($this->categoryList !== null) {
            return $this->categoryList;
        }

        $customCategories = $this->database->get('categories') ?? [];
        if (! is_array($customCategories) || ($customCategories !== [] && array_is_list($customCategories))) {
            throw new RuntimeException('Firebase category data is invalid.');
        }

        foreach ($customCategories as $key => $label) {
            if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $key)
                || ! is_string($label)
                || trim($label) === ''
                || array_key_exists($key, self::CATEGORIES)) {
                throw new RuntimeException('Firebase category data is invalid.');
            }
        }

        return $this->categoryList = array_merge(self::CATEGORIES, $customCategories);
    }

    public function createCategory(string $label): string
    {
        $label = trim($label);
        $key = Str::slug($label);
        if ($key === '') {
            throw new InvalidArgumentException('Enter a category name containing letters or numbers.');
        }

        if (ctype_digit($key)) {
            $key = 'category-'.$key;
        }

        foreach ($this->categories() as $existingKey => $existingLabel) {
            if (strcasecmp($existingLabel, $label) === 0) {
                return (string) $existingKey;
            }

            if ($existingKey === $key) {
                throw new InvalidArgumentException('A category with a similar name already exists.');
            }
        }

        if (! $this->database->put('categories/'.$key, $label)) {
            throw new RuntimeException('Could not save product category to Firebase.');
        }

        $this->categoryList[$key] = $label;

        return $key;
    }

    /**
     * @return array<string, array{name: string, category: string, description: string, price_cents: ?int, image_url: ?string, image_urls: list<string>, sizes: list<string>, stock_quantity: int, stock_by_size: array<string, int>}>
     */
    public function all(): array
    {
        $categories = $this->categories();
        $products = $this->database->get('products') ?? [];
        if (! is_array($products)) {
            throw new RuntimeException('Firebase products data is invalid.');
        }

        foreach ($products as $id => $product) {
            if (! preg_match('/^[A-Za-z0-9_-]+$/', (string) $id)
                || ! is_array($product)
                || ! is_string($product['name'] ?? null)
                || ! is_string($product['category'] ?? null)
                || ! array_key_exists($product['category'], $categories)
                || ! is_string($product['description'] ?? null)
                || ! (is_int($product['price_cents'] ?? null) || ($product['price_cents'] ?? null) === null)
                || (($product['price_cents'] ?? null) !== null && $product['price_cents'] < 1)
                || ! (is_string($product['image_url'] ?? null) || ($product['image_url'] ?? null) === null)) {
                throw new RuntimeException('Firebase product data is invalid.');
            }

            if (array_key_exists('image_urls', $product)) {
                $imageUrls = $product['image_urls'];
                if (! is_array($imageUrls) || ! array_is_list($imageUrls)) {
                    throw new RuntimeException('Firebase product image data is invalid.');
                }

                foreach ($imageUrls as $imageUrl) {
                    if (! is_string($imageUrl)) {
                        throw new RuntimeException('Firebase product image data is invalid.');
                    }
                }
            } else {
                $imageUrls = ($product['image_url'] ?? null) === null ? [] : [$product['image_url']];
            }

            if ($imageUrls === [] && ($product['image_url'] ?? null) !== null) {
                $imageUrls[] = $product['image_url'];
            }

            $sizes = $product['sizes'] ?? [];
            if (! is_array($sizes) || ! array_is_list($sizes)) {
                throw new RuntimeException('Firebase product size data is invalid.');
            }

            foreach ($sizes as $size) {
                if (! is_string($size) || ! in_array($size, self::SIZES, true)) {
                    throw new RuntimeException('Firebase product size data is invalid.');
                }
            }

            if ($sizes !== []) {
                $stockBySize = $this->normalizeStockBySize($sizes, $product['stock_by_size'] ?? []);
                $stockQuantity = array_sum($stockBySize);
            } else {
                $stockQuantity = $product['stock_quantity'] ?? 0;
                if (! is_int($stockQuantity) || $stockQuantity < 0) {
                    throw new RuntimeException('Firebase product stock data is invalid.');
                }
                $stockBySize = [];
            }

            $products[$id]['image_urls'] = $imageUrls;
            $products[$id]['image_url'] = $imageUrls[0] ?? null;
            $products[$id]['price_cents'] = $product['price_cents'] ?? null;
            $products[$id]['sizes'] = $sizes;
            $products[$id]['stock_quantity'] = $stockQuantity;
            $products[$id]['stock_by_size'] = $stockBySize;
        }

        return $products;
    }

    /**
     * @param  array{name: string, category: string, description: string, price_cents: int, image_url: ?string, image_urls: list<string>, sizes: list<string>, stock_quantity: int, stock_by_size: array<string, int>}  $product
     */
    public function create(array $product): string
    {
        $id = (string) Str::uuid();
        if (! $this->database->put('products/'.$id, $product)) {
            throw new RuntimeException('Could not save product to Firebase.');
        }

        return $id;
    }

    /**
     * @param  array{name: string, category: string, description: string, price_cents: int, sizes: list<string>, stock_quantity?: int, stock_by_size?: array<string, int>}  $details
     */
    public function update(string $id, array $details): bool
    {
        [$product, $etag] = $this->database->getWithEtag('products/'.$id);
        if ($product === null) {
            return false;
        }

        if (! is_array($product)) {
            throw new RuntimeException('Firebase product data is invalid.');
        }

        if (! $this->database->put('products/'.$id, array_replace($product, $details), $etag)) {
            throw new RuntimeException('The item changed while it was being edited. Reload and try again.');
        }

        return true;
    }

    public function delete(string $id): bool
    {
        [$product] = $this->database->getWithEtag('products/'.$id);
        if ($product === null) {
            return false;
        }

        if (! is_array($product)) {
            throw new RuntimeException('Firebase product data is invalid.');
        }

        $this->database->delete('products/'.$id);

        return true;
    }

    /**
     * @param  array<string, mixed>  $products
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>|string
     */
    public function deductStockForOrder(array $products, array $items): array|string
    {
        $requirements = $this->orderStockRequirements($items);
        if ($requirements === null) {
            return 'This order contains an item without a product reference and cannot be accepted.';
        }

        foreach ($requirements as $id => $sizeRequirements) {
            $product = $products[$id] ?? null;
            if (! is_array($product)) {
                $firstRequirement = array_values($sizeRequirements)[0];

                return $firstRequirement['name'].' is no longer in the catalog.';
            }

            $sizes = $product['sizes'] ?? [];
            if (! is_array($sizes) || ! array_is_list($sizes)) {
                throw new RuntimeException('Firebase product size data is invalid.');
            }

            $stockBySize = $this->normalizeStockBySize($sizes, $product['stock_by_size'] ?? []);
            foreach ($sizeRequirements as $requirement) {
                if ($requirement['size'] === null) {
                    if ($sizes !== []) {
                        return 'Choose a size for '.$requirement['name'].' before accepting this order.';
                    }

                    $stockQuantity = $product['stock_quantity'] ?? 0;
                    if (! is_int($stockQuantity) || $stockQuantity < 0) {
                        throw new RuntimeException('Firebase product stock data is invalid.');
                    }
                } else {
                    if (! in_array($requirement['size'], $sizes, true)) {
                        return $requirement['name'].' is no longer available in size '.$requirement['size'].'.';
                    }

                    $stockQuantity = $stockBySize[$requirement['size']];
                }

                if ($stockQuantity < $requirement['quantity']) {
                    return 'Not enough stock remains for '.$requirement['name'].($requirement['size'] === null
                        ? '.'
                        : ' in size '.$requirement['size'].'.');
                }
            }
        }

        foreach ($requirements as $id => $sizeRequirements) {
            $sizes = $products[$id]['sizes'] ?? [];
            $stockBySize = $this->normalizeStockBySize($sizes, $products[$id]['stock_by_size'] ?? []);
            foreach ($sizeRequirements as $requirement) {
                if ($requirement['size'] === null) {
                    $products[$id]['stock_quantity'] -= $requirement['quantity'];

                    continue;
                }

                $stockBySize[$requirement['size']] -= $requirement['quantity'];
            }

            if ($sizes !== []) {
                $products[$id]['stock_by_size'] = $stockBySize;
                $products[$id]['stock_quantity'] = array_sum($stockBySize);
            }
        }

        return $products;
    }

    /**
     * @param  array<string, mixed>  $products
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>|string
     */
    public function restoreStockForOrder(array $products, array $items): array|string
    {
        $requirements = $this->orderStockRequirements($items);
        if ($requirements === null) {
            return 'This order contains an item without a product reference and cannot be returned to stock.';
        }

        foreach ($requirements as $id => $sizeRequirements) {
            $product = $products[$id] ?? null;
            if (! is_array($product)) {
                $firstRequirement = array_values($sizeRequirements)[0];

                return $firstRequirement['name'].' is no longer in the catalog.';
            }

            $sizes = $product['sizes'] ?? [];
            if (! is_array($sizes) || ! array_is_list($sizes)) {
                throw new RuntimeException('Firebase product size data is invalid.');
            }

            $stockBySize = $this->normalizeStockBySize($sizes, $product['stock_by_size'] ?? []);
            foreach ($sizeRequirements as $requirement) {
                if ($requirement['size'] === null) {
                    if ($sizes !== []) {
                        return 'Choose a size for '.$requirement['name'].' before returning it to stock.';
                    }

                    $stockQuantity = $product['stock_quantity'] ?? 0;
                    if (! is_int($stockQuantity) || $stockQuantity < 0) {
                        throw new RuntimeException('Firebase product stock data is invalid.');
                    }

                    continue;
                }

                if (! in_array($requirement['size'], $sizes, true)) {
                    return $requirement['name'].' is no longer available in size '.$requirement['size'].'.';
                }
            }
        }

        foreach ($requirements as $id => $sizeRequirements) {
            $sizes = $products[$id]['sizes'] ?? [];
            $stockBySize = $this->normalizeStockBySize($sizes, $products[$id]['stock_by_size'] ?? []);
            foreach ($sizeRequirements as $requirement) {
                if ($requirement['size'] === null) {
                    $products[$id]['stock_quantity'] = ($products[$id]['stock_quantity'] ?? 0) + $requirement['quantity'];

                    continue;
                }

                $stockBySize[$requirement['size']] += $requirement['quantity'];
            }

            if ($sizes !== []) {
                $products[$id]['stock_by_size'] = $stockBySize;
                $products[$id]['stock_quantity'] = array_sum($stockBySize);
            }
        }

        return $products;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, array<string, array{quantity: int, name: string, size: ?string}>>|null
     */
    private function orderStockRequirements(array $items): ?array
    {
        $requirements = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null)
                || ! is_int($item['quantity'] ?? null) || $item['quantity'] < 1) {
                throw new RuntimeException('Firebase order item data is invalid.');
            }

            $id = $item['id'] ?? null;
            if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
                return null;
            }

            $size = $item['size'] ?? null;
            if ($size !== null && (! is_string($size) || $size === '')) {
                throw new RuntimeException('Firebase order item size data is invalid.');
            }

            $sizeKey = $size ?? '';
            $requirements[$id][$sizeKey] ??= ['quantity' => 0, 'name' => $item['name'], 'size' => $size];
            $requirements[$id][$sizeKey]['quantity'] += $item['quantity'];
        }

        return $requirements;
    }

    /**
     * @param  list<string>  $sizes
     * @return array<string, int>
     */
    private function normalizeStockBySize(array $sizes, mixed $stockBySize): array
    {
        if (! is_array($stockBySize)) {
            throw new RuntimeException('Firebase product stock data is invalid.');
        }

        $normalizedStock = [];
        foreach ($stockBySize as $size => $quantity) {
            $sizeName = (string) $size;
            if (! in_array($sizeName, $sizes, true) || ! is_int($quantity) || $quantity < 0) {
                throw new RuntimeException('Firebase product stock data is invalid.');
            }

            $normalizedStock[$sizeName] = $quantity;
        }

        foreach ($sizes as $size) {
            $normalizedStock[$size] ??= 0;
        }

        return $normalizedStock;
    }
}
