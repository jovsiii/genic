<?php

namespace App;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseStorage
{
    private const SCOPE = 'https://www.googleapis.com/auth/devstorage.read_write';

    public function __construct(private FirebaseServiceAccount $serviceAccount) {}

    public function uploadProductImage(string $id, UploadedFile $image): void
    {
        $this->uploadImage('product-images/'.$id, $image, 'product image');
    }

    public function uploadPaymentProof(string $id, UploadedFile $image): void
    {
        $this->uploadImage($this->paymentProofObjectName($id), $image, 'payment proof image');
    }

    /** @return array{body: string, mime: string}|null */
    public function getProductImage(string $id): ?array
    {
        return $this->getImage('product-images/'.$id);
    }

    /** @return array{body: string, mime: string}|null */
    public function getPaymentProof(string $id): ?array
    {
        return $this->getImage($this->paymentProofObjectName($id));
    }

    public function deletePaymentProof(string $id): void
    {
        $url = 'https://storage.googleapis.com/storage/v1/b/'.$this->bucket().'/o/'
            .rawurlencode($this->paymentProofObjectName($id));
        $response = Http::connectTimeout(3)->timeout(30)
            ->withToken($this->serviceAccount->accessToken([self::SCOPE]))
            ->delete($url);

        if (! $response->successful() && ! $response->notFound()) {
            throw new RuntimeException('Firebase Storage payment proof cleanup failed with status '.$response->status().'.');
        }
    }

    private function uploadImage(string $objectName, UploadedFile $image, string $description): void
    {
        $url = 'https://storage.googleapis.com/upload/storage/v1/b/'.$this->bucket().'/o';
        $contents = $image->get();
        $mime = $image->getMimeType();
        if ($contents === false || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Could not read the uploaded '.$description.'.');
        }

        $response = Http::connectTimeout(3)->timeout(30)
            ->withToken($this->serviceAccount->accessToken([self::SCOPE]))
            ->withQueryParameters([
                'uploadType' => 'media',
                'name' => $objectName,
                'ifGenerationMatch' => 0,
            ])
            ->withBody($contents, $mime)
            ->post($url);

        if (! $response->successful()) {
            throw new RuntimeException('Firebase Storage upload failed with status '.$response->status().'.');
        }
    }

    /** @return array{body: string, mime: string}|null */
    private function getImage(string $objectName): ?array
    {
        $url = 'https://storage.googleapis.com/storage/v1/b/'.$this->bucket().'/o/'.rawurlencode($objectName);
        $response = Http::connectTimeout(3)->timeout(30)
            ->withToken($this->serviceAccount->accessToken([self::SCOPE]))
            ->get($url, ['alt' => 'media']);

        if ($response->notFound()) {
            return null;
        }
        if (! $response->successful()) {
            throw new RuntimeException('Firebase Storage download failed with status '.$response->status().'.');
        }

        $mime = $response->header('Content-Type');
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Firebase Storage image content type is invalid.');
        }

        return ['body' => $response->body(), 'mime' => $mime];
    }

    private function paymentProofObjectName(string $id): string
    {
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id)) {
            throw new RuntimeException('Payment proof storage identifier is invalid.');
        }

        return 'payment-proofs/'.$id;
    }

    private function bucket(): string
    {
        $bucket = config('services.firebase.storage_bucket');
        if (! is_string($bucket) || ! preg_match('/^[a-z0-9][a-z0-9._-]{1,220}[a-z0-9]$/D', $bucket)) {
            throw new RuntimeException('Firebase Storage bucket is not configured or is invalid.');
        }

        return $bucket;
    }
}
