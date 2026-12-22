<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\FirebaseServiceAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class FirebaseDatabaseTest extends TestCase
{
    public function test_invalid_database_url_is_rejected_before_credentials_are_sent(): void
    {
        config(['services.firebase.database_url' => 'https://example.com']);
        Http::preventStrayRequests();
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Firebase database configuration or path is invalid.');

        app(FirebaseDatabase::class)->get('users/example');
    }

    public function test_missing_credentials_fail_explicitly(): void
    {
        config([
            'services.firebase.database_url' => 'https://example.firebaseio.com',
            'services.firebase.service_account_path' => null,
            'services.firebase.service_account_json' => null,
        ]);
        Http::preventStrayRequests();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Firebase service-account credentials are not configured.');

        app(FirebaseDatabase::class)->get('users/example');
    }

    public function test_root_etag_reads_and_writes_use_the_database_root_url(): void
    {
        config(['services.firebase.database_url' => 'https://example.firebaseio.com']);
        Http::preventStrayRequests();
        Http::fakeSequence('https://example.firebaseio.com/.json')
            ->push(['orders' => []], 200, ['ETag' => 'root-v1'])
            ->push(['orders' => ['one' => ['status' => 'accepted']]], 200);
        $credentials = Mockery::mock(FirebaseServiceAccount::class);
        $credentials->shouldReceive('accessToken')->twice()->andReturn('test-token');
        $database = new FirebaseDatabase($credentials);

        [$root, $etag] = $database->getRootWithEtag();
        $saved = $database->putRoot(['orders' => ['one' => ['status' => 'accepted']]], $etag);

        $this->assertSame(['orders' => []], $root);
        $this->assertSame('root-v1', $etag);
        $this->assertTrue($saved);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://example.firebaseio.com/.json'
            && $request->hasHeader('X-Firebase-ETag', 'true'));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === 'https://example.firebaseio.com/.json'
            && $request->hasHeader('if-match', 'root-v1'));
    }
}
