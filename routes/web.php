<?php

declare(strict_types=1);

use App\Http\Controllers\ChatController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\TranscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): string => '')->name('home');

Route::get('/interviews/{interview}', InterviewController::class)
    ->middleware(['throttle:20,1']) // 20 requests per minute
    ->name('interview');

Route::post('/chat', ChatController::class)
    ->middleware(['throttle:60,1']) // 60 requests per minute
    ->name('chat');

Route::post('/chat/transcription', TranscriptionController::class)
    ->middleware(['throttle:20,1']) // 20 requests per minute
    ->name('chat.transcription');
