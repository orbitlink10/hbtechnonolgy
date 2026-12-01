<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\MerchantFeedService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MerchantFeedController extends Controller
{
    public function __invoke(Request $request, MerchantFeedService $feed): Response
    {
        abort_unless(setting('seo.merchant_feed_enabled', config('tajira.feeds.merchant_enabled', false)), 404);
        $token = (string) config('tajira.feeds.merchant_token');
        if ($token !== '' && ! hash_equals($token, (string) $request->query('token'))) {
            abort(403);
        }

        return response($feed->xml(true), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
