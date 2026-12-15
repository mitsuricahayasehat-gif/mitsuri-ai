<?php

use App\Http\Controllers\ContentImageController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth'])
    ->get('/admin/content-images/{contentImage}', ContentImageController::class)
    ->name('admin.content-images.show');
