<?php

use App\Http\Controllers\Admin\KnowledgeBaseController;
use App\Http\Controllers\Admin\VoiceAssistantLogController;
use App\Http\Controllers\VoiceAssistant\LiveSessionController;
use App\Http\Controllers\VoiceAssistant\VoiceAssistantController;
use Illuminate\Support\Facades\Route;

$rpm = max(5, (int) config('voice_assistant.quotas.per_minute_throttle', 15));

Route::prefix('voice-assistant')->name('voice-assistant.')->group(function () use ($rpm) {
    Route::get('config', [VoiceAssistantController::class, 'config'])
        ->middleware('throttle:60,1')
        ->name('config');

    Route::post('conversations', [VoiceAssistantController::class, 'startConversation'])
        ->middleware('throttle:20,1')
        ->name('conversations.start');

    Route::get('conversations/{uuid}', [VoiceAssistantController::class, 'showConversation'])
        ->whereUuid('uuid')
        ->middleware('throttle:30,1')
        ->name('conversations.show');

    Route::delete('conversations/{uuid}', [VoiceAssistantController::class, 'clearConversation'])
        ->whereUuid('uuid')
        ->middleware('throttle:15,1')
        ->name('conversations.clear');

    Route::post('message', [VoiceAssistantController::class, 'message'])
        ->middleware("throttle:{$rpm},1")
        ->name('message');

    Route::post('stream', [VoiceAssistantController::class, 'stream'])
        ->middleware("throttle:{$rpm},1")
        ->name('stream');

    Route::post('audio', [VoiceAssistantController::class, 'transcribeAudio'])
        ->middleware('throttle:10,1')
        ->name('audio');

    Route::post('tts', [VoiceAssistantController::class, 'synthesizeSpeech'])
        ->middleware("throttle:{$rpm},1")
        ->name('tts');

    Route::post('confirm', [VoiceAssistantController::class, 'confirmAction'])
        ->middleware('throttle:20,1')
        ->name('confirm');

    Route::post('client-event', [VoiceAssistantController::class, 'recordClientEvent'])
        ->middleware('throttle:30,1')
        ->name('client-event');

    // Real-time Gemini Live API (ephemeral tokens + server-mediated tool execution)
    Route::prefix('live')->name('live.')->group(function () {
        Route::post('session', [LiveSessionController::class, 'createSession'])
            ->middleware('throttle:8,1')
            ->name('session.create');

        Route::post('tool', [LiveSessionController::class, 'executeTool'])
            ->middleware('throttle:30,1')
            ->name('tool.execute');

        Route::post('state', [LiveSessionController::class, 'updateState'])
            ->middleware('throttle:60,1')
            ->name('state.update');

        Route::delete('session/{uuid}', [LiveSessionController::class, 'endSession'])
            ->whereUuid('uuid')
            ->middleware('throttle:20,1')
            ->name('session.end');
    });
});

// Admin-managed AI Knowledge Base CRUD
Route::prefix('admin/knowledge-base')->name('admin.knowledge-base.')->middleware('admin.auth')->group(function () {
    Route::get('/', [KnowledgeBaseController::class, 'index'])
        ->middleware('permission:voice_assistant.view,admin')
        ->name('index');
    Route::get('create', [KnowledgeBaseController::class, 'create'])
        ->middleware('permission:voice_assistant.manage,admin')
        ->name('create');
    Route::post('/', [KnowledgeBaseController::class, 'store'])
        ->middleware('permission:voice_assistant.manage,admin')
        ->name('store');
    Route::get('{knowledgeBase}/edit', [KnowledgeBaseController::class, 'edit'])
        ->middleware('permission:voice_assistant.manage,admin')
        ->name('edit');
    Route::put('{knowledgeBase}', [KnowledgeBaseController::class, 'update'])
        ->middleware('permission:voice_assistant.manage,admin')
        ->name('update');
    Route::delete('{knowledgeBase}', [KnowledgeBaseController::class, 'destroy'])
        ->middleware('permission:voice_assistant.manage,admin')
        ->name('destroy');
});

// Admin Voice Assistant Usage & Error Monitoring (privacy-safe, zero transcripts)
Route::get('admin/voice-assistant/logs', [VoiceAssistantLogController::class, 'index'])
    ->middleware(['admin.auth', 'permission:voice_assistant.view,admin'])
    ->name('admin.voice-assistant.logs');
