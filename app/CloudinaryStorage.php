<?php

namespace App;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CloudinaryStorage
{
    public function uploadProductImage(string $id, UploadedFile $image): string
    {
        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        if (! is_string($cloudName) || ! preg_match('/^[a-zA-Z0-9_-]+$/D', $cloudName)
            || ! is_string($apiKey) || $apiKey === ''
            || ! is_string($apiSecret) || $apiSecret === '') {
            throw new RuntimeException('Cloudinary credentials are not configured or are invalid.');
        }

        $contents = $image->get();
        $mime = $image->getMimeType();
        if ($contents === false || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Could not read the uploaded product image.');
        }

        $response = Http::connectTimeout(3)->timeout(30)
            ->withBasicAuth($apiKey, $apiSecret)
            ->attach('file', $contents, 'product-image', ['Content-Type' => $mime])
            ->post('https://api.cloudinary.com/v1_1/'.$cloudName.'/image/upload', [
                'public_id' => 'product-images/'.$id,
                'overwrite' => 'false',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Cloudinary upload failed with status '.$response->status().'.');
        }

        $url = $response->json('secure_url');
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false
            || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Cloudinary returned an invalid image URL.');
        }

        return $url;
    }
}
