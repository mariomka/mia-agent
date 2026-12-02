<?php

declare(strict_types=1);

use App\Http\Controllers\ChatController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\TranscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): string => '')->name('home');

Route::get('/interviews/{interview}', InterviewController::class)
    ->middleware(['throttle:interview-page'])
    ->name('interview');

Route::post('/chat', ChatController::class)
    ->middleware(['throttle:chat'])
    ->name('chat');

Route::post('/chat/transcription', TranscriptionController::class)
    ->middleware(['throttle:transcription'])
    ->name('chat.transcription');
