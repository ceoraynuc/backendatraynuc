<?php

use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\HabitController;
use App\Http\Controllers\Api\V1\LibraryController;
use App\Http\Controllers\Api\V1\PlannerController;
use App\Http\Controllers\Api\V1\PracticeController;
use App\Http\Controllers\Api\V1\SiteController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
| Raynuc Learning REST API v1. Full reference: docs/openapi.yaml (served at /docs/api).
*/
Route::prefix('v1')->name('api.v1.')->group(function () {
    // Deploy check (no secrets): is the app key set, is the database reachable, migrated and seeded?
    Route::get('health', function () {
        $db = ['driver' => config('database.default'), 'ok' => false, 'migrated' => false, 'questions' => 0];
        try {
            DB::connection()->getPdo();
            $db['ok'] = true;
            $db['migrated'] = Schema::hasTable('migrations') && Schema::hasTable('plans');
            $db['questions'] = $db['migrated'] ? DB::table('questions')->count() : 0;
        } catch (Throwable) {
            // reported as ok = false
        }
        $ok = filled(config('app.key')) && $db['ok'] && $db['migrated'];

        return response()->json([
            'status' => $ok ? 'ok' : 'needs_setup',
            'app_key' => filled(config('app.key')),
            'env' => app()->environment(),
            'database' => $db,
            'cache_store' => config('cache.default'),
        ], $ok ? 200 : 503);
    })->withoutMiddleware('throttle:api')->name('health');

    // ---- Auth ----------------------------------------------------------
    Route::prefix('auth')->middleware('throttle:auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);
        Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware('signed')->name('verification.verify');
    });

    // ---- Public catalog & site ----------------------------------------
    Route::get('stats', [CatalogController::class, 'stats']);
    Route::get('entry-tests', [CatalogController::class, 'entryTests']);
    Route::get('entry-tests/{entryTest:slug}', [CatalogController::class, 'entryTest']);
    Route::get('subjects', [CatalogController::class, 'subjects']);
    Route::get('subjects/{slug}', [CatalogController::class, 'subject']);
    Route::get('topics/{slug}/preview', [CatalogController::class, 'topicPreview']);
    Route::get('mocks', [PracticeController::class, 'mocks']);
    Route::get('mocks/{slug}', [PracticeController::class, 'mock']);
    Route::get('events', [EventController::class, 'index']);
    Route::get('events/{slug}', [EventController::class, 'show']);
    Route::get('events/{slug}/leaderboard', [EventController::class, 'leaderboard']);
    Route::get('library', [LibraryController::class, 'index']);
    Route::get('library/{slug}', [LibraryController::class, 'show']);
    Route::get('library/{slug}/file', [LibraryController::class, 'file']);
    Route::get('flashcard-decks', [LibraryController::class, 'decks']);
    Route::get('flashcard-decks/{slug}', [LibraryController::class, 'deck']);
    Route::get('plans', [BillingController::class, 'plans']);
    Route::get('payment-methods', [BillingController::class, 'methods']);
    Route::get('faqs', [SiteController::class, 'faqs']);
    Route::get('announcements', [SiteController::class, 'announcements']);
    Route::get('settings', [SiteController::class, 'settings']);
    Route::get('aggregate-formulas', [SiteController::class, 'formulas']);
    Route::post('aggregate/calculate', [SiteController::class, 'calculate']);
    Route::post('contact', [SiteController::class, 'contact'])->middleware('throttle:auth');
    Route::post('payments/webhook', [BillingController::class, 'webhook'])->name('payments.webhook');

    // ---- Authenticated -------------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::put('auth/me', [AuthController::class, 'updateProfile']);
        Route::post('auth/me', [AuthController::class, 'updateProfile']); // multipart (avatar) from browsers
        Route::put('auth/password', [AuthController::class, 'changePassword']);
        Route::post('auth/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:auth');

        // Practice, adaptive tests, mocks, attempts
        Route::post('practice/sessions', [PracticeController::class, 'startPractice']);
        Route::post('adaptive/sessions', [PracticeController::class, 'startAdaptive']);
        Route::post('mocks/{slug}/start', [PracticeController::class, 'startMock']);
        Route::get('attempts', [PracticeController::class, 'history']);
        Route::get('attempts/{attempt}', [PracticeController::class, 'show']);
        Route::post('attempts/{attempt}/answers', [PracticeController::class, 'answer']);
        Route::post('attempts/{attempt}/submit', [PracticeController::class, 'submit']);

        Route::get('bookmarks', [PracticeController::class, 'bookmarks']);
        Route::post('bookmarks', [PracticeController::class, 'bookmark']);
        Route::delete('bookmarks/{questionId}', [PracticeController::class, 'unbookmark']);
        Route::post('error-reports', [PracticeController::class, 'reportError']);

        // Events
        Route::post('events/{slug}/register', [EventController::class, 'register']);
        Route::post('events/{slug}/start', [EventController::class, 'start']);

        // Analytics
        Route::get('analytics/overview', [AnalyticsController::class, 'overview']);
        Route::get('analytics/subjects', [AnalyticsController::class, 'subjects']);
        Route::get('analytics/topics', [AnalyticsController::class, 'topics']);
        Route::get('analytics/history', [AnalyticsController::class, 'history']);
        Route::get('analytics/study-next', [AnalyticsController::class, 'studyNext']);

        // Day planner + habits (contract: raynuclearning docs/planner-api.md)
        Route::get('planner/blocks', [PlannerController::class, 'index']);
        Route::post('planner/blocks', [PlannerController::class, 'store']);
        Route::put('planner/blocks/{block}', [PlannerController::class, 'update'])->whereNumber('block');
        Route::delete('planner/blocks/{block}', [PlannerController::class, 'destroy'])->whereNumber('block');
        Route::post('planner/blocks/{block}/status', [PlannerController::class, 'status'])->whereNumber('block');
        Route::post('planner/copy', [PlannerController::class, 'copy']);
        Route::get('planner/stats', [PlannerController::class, 'stats']);

        Route::get('habits', [HabitController::class, 'index']);
        Route::post('habits', [HabitController::class, 'store']);
        Route::put('habits/{habit}', [HabitController::class, 'update'])->whereNumber('habit');
        Route::delete('habits/{habit}', [HabitController::class, 'destroy'])->whereNumber('habit');
        Route::post('habits/{habit}/checkins', [HabitController::class, 'checkin'])->whereNumber('habit');
        Route::delete('habits/{habit}/checkins/{date}', [HabitController::class, 'uncheckin'])->whereNumber('habit');

        // Raynuc AI
        Route::middleware('throttle:ai')->group(function () {
            Route::post('ai/explain', [AiController::class, 'explain']);
            Route::post('ai/ask', [AiController::class, 'ask']);
        });
        Route::get('ai/usage', [AiController::class, 'usage']);

        // Billing
        Route::get('billing/subscription', [BillingController::class, 'subscription']);
        Route::get('billing/payments', [BillingController::class, 'payments']);
        Route::post('billing/quote', [BillingController::class, 'quote']);
        Route::middleware('verified')->group(function () {
            Route::post('billing/payments', [BillingController::class, 'submitManual']);
            Route::post('billing/checkout', [BillingController::class, 'checkout']);
        });
    });
});
