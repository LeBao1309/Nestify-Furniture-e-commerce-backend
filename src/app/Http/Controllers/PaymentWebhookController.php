<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function payos(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function stripe(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function cloudinary(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function signMedia(Request $request): JsonResponse
    {
        // Require timestamp, optional folder or other params to sign
        $params = $request->validate([
            'timestamp' => ['required', 'integer'],
            'folder'    => ['nullable', 'string'],
        ]);

        $apiSecret = config('cloudinary.api_secret');

        // Cloudinary requires signing all parameters except file, cloud_name, api_key, resource_type
        ksort($params);
        $stringToSign = [];
        foreach ($params as $key => $value) {
            if ($value !== '' && $value !== null) {
                $stringToSign[] = "{$key}={$value}";
            }
        }
        
        $signature = sha1(implode('&', $stringToSign) . $apiSecret);

        return response()->json([
            'data' => [
                'signature'  => $signature,
                'api_key'    => config('cloudinary.api_key'),
                'cloud_name' => config('cloudinary.cloud_name'),
                'timestamp'  => $params['timestamp'],
            ]
        ]);
    }
}
