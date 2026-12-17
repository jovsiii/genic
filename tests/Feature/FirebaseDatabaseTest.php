<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use Illuminate\Support\Facades\Http;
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
}
