<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SeoDiscoveryController;

Route::get('/sitemap.xml', [SeoDiscoveryController::class, 'sitemap']);
Route::get('/robots.txt', [SeoDiscoveryController::class, 'robots']);

Route::get('/', function () {
    return view('welcome');
});
