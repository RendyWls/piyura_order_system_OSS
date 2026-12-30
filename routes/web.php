<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BrandingController;

Route::get('/branding/{slug}/manifest.webmanifest', [BrandingController::class, 'manifest'])->name('branding.manifest');
Route::get('/branding/{slug}/icons/{size}/{variant}.png', [BrandingController::class, 'icon'])
    ->whereNumber('size')->whereIn('variant', ['any', 'maskable'])->name('branding.icon');

Route::view('/{any?}', 'app')->where('any', '^(?!api(?:/|$)).*$');
