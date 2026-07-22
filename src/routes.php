<?php

use Aditkuma\LaravelBulkUpload\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::post('/uploads', [UploadController::class, 'store']);
Route::get('/uploads/{upload}', [UploadController::class, 'show']);
Route::get('/uploads/{upload}/errors', [UploadController::class, 'errors']);
Route::get('/uploads/{upload}/errors/export', [UploadController::class, 'exportErrors']);
