<?php

namespace App\Http\Controllers;

use App\FirebaseStorage;
use Illuminate\Http\Response;

class ProductImageController extends Controller
{
    public function show(string $image, FirebaseStorage $storage): Response
    {
        $file = $storage->getProductImage($image);
        abort_if($file === null, 404);

        return response($file['body'], 200, [
            'Content-Type' => $file['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
