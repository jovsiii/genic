<?php

namespace App;

use Illuminate\Support\Str;
use RuntimeException;

class ProductCatalog
{
    public const CATEGORIES = [
        'tshirts' => 'T-SHIRTS',
        'longsleeve' => 'LONGSLEEVE',
        'jackets' => 'JACKETS',
        'jorts' => 'JORTS',
        'shorts' => 'SHORTS',
        'cargo-shorts' => 'CARGO SHORTS',
    ];

    public function __construct(private FirebaseDatabase $database) {}

    /**
     * @return array<string, array{name: string, category: string, description: string, image_url: ?string}>
     */
    public function all(): array
    {
        $products = $this->database->get('products') ?? [];
        if (! is_array($products)) {
            throw new RuntimeException('Firebase products data is invalid.');
        }

        foreach ($products as $id => $product) {
            if (! preg_match('/^[A-Za-z0-9_-]+$/', (string) $id)
                || ! is_array($product)
                || ! is_string($product['name'] ?? null)
                || ! is_string($product['category'] ?? null)
                || ! array_key_exists($product['category'], self::CATEGORIES)
                || ! is_string($product['description'] ?? null)
                || ! (is_string($product['image_url'] ?? null) || ($product['image_url'] ?? null) === null)) {
                throw new RuntimeException('Firebase product data is invalid.');
            }
            $products[$id]['image_url'] = $product['image_url'] ?? null;
        }

        return $products;
    }

    /**
     * @param  array{name: string, category: string, description: string, image_url: ?string}  $product
     */
    public function create(array $product): string
    {
        $id = (string) Str::uuid();
        if (! $this->database->put('products/'.$id, $product)) {
            throw new RuntimeException('Could not save product to Firebase.');
        }

        return $id;
    }
}
