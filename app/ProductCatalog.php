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
     * @return array<string, array{name: string, category: string, description: string, image_url: ?string, image_urls: list<string>}>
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

            $products[$id]['image_urls'] = $imageUrls;
            $products[$id]['image_url'] = $imageUrls[0] ?? null;
        }

        return $products;
    }

    /**
     * @param  array{name: string, category: string, description: string, image_url: ?string, image_urls: list<string>}  $product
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
