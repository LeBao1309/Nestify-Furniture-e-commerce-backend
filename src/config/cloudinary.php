<?php

/*
 * Decision: Keep all Cloudinary-related config here rather than in services.php
 * so that `config('cloudinary.*')` reads are consistent throughout the codebase.
 * The `folder` key is used by MediaService — never hardcode the folder string in code.
 */

return [
    'cloud_name'    => env('CLOUDINARY_CLOUD_NAME'),
    'api_key'       => env('CLOUDINARY_API_KEY'),
    'api_secret'    => env('CLOUDINARY_API_SECRET'),
    'upload_preset' => env('CLOUDINARY_UPLOAD_PRESET', 'furniture_products'),
    'folder'        => env('CLOUDINARY_FOLDER', 'furniture/products'),
    'signed_url_ttl' => 300,
];
