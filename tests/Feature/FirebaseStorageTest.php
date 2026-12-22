<?php

namespace Tests\Feature;

use App\FirebaseServiceAccount;
use App\FirebaseStorage;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class FirebaseStorageTest extends TestCase
{
    public function test_image_upload_sends_the_file_to_the_configured_bucket(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake(['https://storage.googleapis.com/upload/storage/v1/b/example.firebasestorage.app/o*' => Http::response([], 200)]);
        $file = UploadedFile::fake()->createWithContent('tee.png', 'image data');
        $id = 'a1234567-1234-4123-8123-123456789abc';

        app(FirebaseStorage::class)->uploadProductImage($id, $file);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request->hasHeader('Content-Type', 'image/png')
            && $request->body() === 'image data'
            && str_contains($request->url(), 'name=product-images%2F'.$id)
            && str_contains($request->url(), 'ifGenerationMatch=0'));
    }

    public function test_payment_proof_upload_uses_a_private_storage_object_name(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake(['https://storage.googleapis.com/upload/storage/v1/b/example.firebasestorage.app/o*' => Http::response([], 200)]);
        $file = UploadedFile::fake()->createWithContent('payment.png', 'image data');
        $id = 'a1234567-1234-4123-8123-123456789abc';

        app(FirebaseStorage::class)->uploadPaymentProof($id, $file);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request->hasHeader('Content-Type', 'image/png')
            && $request->body() === 'image data'
            && str_contains($request->url(), 'name=payment-proofs%2F'.$id)
            && str_contains($request->url(), 'ifGenerationMatch=0'));
    }

    public function test_public_image_route_serves_the_stored_picture(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake([
            'https://storage.googleapis.com/storage/v1/b/example.firebasestorage.app/o/*' => Http::response('image bytes', 200, ['Content-Type' => 'image/png']),
        ]);
        $id = 'a1234567-1234-4123-8123-123456789abc';

        $this->get(route('product-images.show', $id))->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('image bytes');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && str_contains($request->url(), 'product-images%2F'.$id)
            && str_contains($request->url(), 'alt=media'));
    }

    public function test_missing_picture_returns_not_found(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake([
            'https://storage.googleapis.com/storage/v1/b/example.firebasestorage.app/o/*' => Http::response('', 404),
        ]);

        $this->get(route('product-images.show', 'a1234567-1234-4123-8123-123456789abc'))->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_payment_proof_can_be_retrieved_from_private_storage(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake([
            'https://storage.googleapis.com/storage/v1/b/example.firebasestorage.app/o/*' => Http::response('proof bytes', 200, ['Content-Type' => 'image/jpeg']),
        ]);
        $id = 'a1234567-1234-4123-8123-123456789abc';

        $proof = app(FirebaseStorage::class)->getPaymentProof($id);

        $this->assertSame(['body' => 'proof bytes', 'mime' => 'image/jpeg'], $proof);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && str_contains($request->url(), 'payment-proofs%2F'.$id)
            && str_contains($request->url(), 'alt=media'));
    }

    public function test_payment_proof_cleanup_deletes_its_private_storage_object(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake([
            'https://storage.googleapis.com/storage/v1/b/example.firebasestorage.app/o/*' => Http::response([], 204),
        ]);
        $id = 'a1234567-1234-4123-8123-123456789abc';

        app(FirebaseStorage::class)->deletePaymentProof($id);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && str_contains($request->url(), 'payment-proofs%2F'.$id));
    }

    public function test_storage_upload_failures_are_reported(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake(['https://storage.googleapis.com/upload/storage/v1/b/example.firebasestorage.app/o*' => Http::response([], 403)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Firebase Storage upload failed with status 403.');

        app(FirebaseStorage::class)->uploadProductImage(
            'a1234567-1234-4123-8123-123456789abc',
            UploadedFile::fake()->createWithContent('tee.png', 'image data'),
        );
    }

    public function test_unexpected_content_type_is_not_served_as_an_image(): void
    {
        $this->configureStorage();
        Http::preventStrayRequests();
        Http::fake([
            'https://storage.googleapis.com/storage/v1/b/example.firebasestorage.app/o/*' => Http::response('<script>bad</script>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->get(route('product-images.show', 'a1234567-1234-4123-8123-123456789abc'))
            ->assertInternalServerError();
        Http::assertSentCount(1);
    }

    public function test_invalid_bucket_is_rejected_before_credentials_are_used(): void
    {
        config(['services.firebase.storage_bucket' => 'https://example.com/bucket']);
        $credentials = Mockery::mock(FirebaseServiceAccount::class);
        $credentials->shouldNotReceive('accessToken');
        $this->app->instance(FirebaseServiceAccount::class, $credentials);
        Http::preventStrayRequests();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Firebase Storage bucket is not configured or is invalid.');

        app(FirebaseStorage::class)->getProductImage('a1234567-1234-4123-8123-123456789abc');
    }

    private function configureStorage(): void
    {
        config(['services.firebase.storage_bucket' => 'example.firebasestorage.app']);
        $credentials = Mockery::mock(FirebaseServiceAccount::class);
        $credentials->shouldReceive('accessToken')
            ->with(['https://www.googleapis.com/auth/devstorage.read_write'])
            ->andReturn('test-token');
        $this->app->instance(FirebaseServiceAccount::class, $credentials);
    }
}
