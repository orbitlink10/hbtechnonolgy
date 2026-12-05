<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;

class ProductImageController extends Controller
{
    public function __invoke(string $productId, string $filename)
    {
        $disk = Storage::disk('public');
        $root = realpath($disk->path('products'));
        $path = realpath($disk->path('products/'.$productId.'/'.$filename));

        abort_unless($root && $path && is_file($path)
            && str_starts_with($path, $root.DIRECTORY_SEPARATOR), 404);

        return response()->file($path, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
