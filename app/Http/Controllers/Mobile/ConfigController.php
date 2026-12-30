<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Mobile\GoogleIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Asked each time the app opens, before anyone signs in. */
class ConfigController extends Controller
{
    public function __invoke(Request $request, GoogleIdentity $google): JsonResponse
    {
        $platform = $request->query('platform') === 'ios' ? 'ios' : 'android';

        return response()->json([
            'minimumVersion' => config("calling.mobile.minimum_version.{$platform}"),
            'latestVersion' => config("calling.mobile.latest_version.{$platform}"),
            'storeUrl' => config("calling.mobile.store_url.{$platform}"),
            'billingUrl' => route('billing'),
            'deleteRequestUrl' => route('delete-request'),
            'termsUrl' => route('terms'),
            'privacyUrl' => route('privacy'),
            'callingRulesUrl' => route('calling-rules'),
            // What cannot be used yet, so the app can hide it instead of failing.
            'features' => ['googleSignIn' => $google->available(), 'callMeWithCode' => false, 'answerInApp' => false],
        ]);
    }
}
