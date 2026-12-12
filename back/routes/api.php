<?php

use App\Http\Controllers\Api\AiChatController;
use App\Http\Controllers\Api\AiFeedbackController;
use App\Http\Controllers\Api\AnalyticsEventController;
use App\Http\Controllers\Api\CameraPlanController;
use App\Http\Controllers\Api\CameraPlanVisionController;
use App\Http\Controllers\Api\ContactLeadController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LocalServiceLandingController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\ProjectCategoryController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\PublicContentController;
use App\Http\Controllers\Api\ReviewInvitationController;
use App\Http\Controllers\Api\SeoController;
use App\Http\Controllers\Api\ServiceCalculatorProfileController;
use App\Http\Controllers\Api\ServiceCategoryController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\ServicePackageController;
use App\Http\Controllers\Api\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');
Route::get('/v1/health', HealthController::class)->name('api.v1.health');

Route::post('/camera-plans/vision', CameraPlanVisionController::class)
    ->middleware('throttle:ai-camera-plans')
    ->name('api.camera-plans.vision');

Route::post('/camera-plans', CameraPlanController::class)
    ->middleware('throttle:contact-leads')
    ->name('api.camera-plans.store');

Route::post('/contact-leads', ContactLeadController::class)
    ->middleware('throttle:contact-leads')
    ->name('api.contact-leads.store');

Route::post('/ai/chat', AiChatController::class)
    ->middleware('throttle:ai-chat')
    ->name('api.ai.chat');
Route::post('/ai/messages/{message}/feedback', AiFeedbackController::class)
    ->middleware('throttle:ai-feedback')
    ->name('api.ai.feedback');

Route::get('/review-invitations/{token}', [ReviewInvitationController::class, 'show'])
    ->name('api.review-invitations.show');
Route::post('/review-invitations/{token}/submit', [ReviewInvitationController::class, 'submit'])
    ->middleware('throttle:review-invitations')
    ->name('api.review-invitations.submit');

Route::post('/analytics/events', AnalyticsEventController::class)
    ->middleware('throttle:analytics-events')
    ->name('api.analytics-events.store');

Route::get('/content', PublicContentController::class)->name('api.content');
Route::get('/seo', [SeoController::class, 'index'])->name('api.seo.index');
Route::get('/seo/{key}', [SeoController::class, 'show'])->name('api.seo.show');
Route::get('/settings', [SettingsController::class, 'index'])->name('api.settings.index');
Route::get('/service-categories', ServiceCategoryController::class)
    ->name('api.service-categories.index');
Route::get('/project-categories', ProjectCategoryController::class)
    ->name('api.project-categories.index');

Route::get('/local-service-landings', [LocalServiceLandingController::class, 'index'])
    ->name('api.local-service-landings.index');
Route::get('/local-service-landings/{service}/{location}', [LocalServiceLandingController::class, 'show'])
    ->name('api.local-service-landings.show');

Route::get('/services', [ServiceController::class, 'index'])->name('api.services.index');
Route::get('/services/options', [ServiceController::class, 'options'])->name('api.services.options');
Route::get('/services/{slug}', [ServiceController::class, 'show'])->name('api.services.show');
Route::get('/service-calculator/profiles', ServiceCalculatorProfileController::class)
    ->name('api.service-calculator.profiles');
Route::get('/service-packages', [ServicePackageController::class, 'index'])
    ->name('api.service-packages.index');
Route::get('/service-packages/{slug}/pdf', [ServicePackageController::class, 'pdf'])
    ->middleware('throttle:package-pdf')
    ->name('api.service-packages.pdf');
Route::get('/service-packages/{slug}', [ServicePackageController::class, 'show'])
    ->name('api.service-packages.show');
Route::get('/projects', [ProjectController::class, 'index'])->name('api.projects.index');
Route::get('/projects/{slug}', [ProjectController::class, 'show'])->name('api.projects.show');
Route::get('/pages', [PageController::class, 'index'])->name('api.pages.index');
Route::get('/pages/{slug}', [PageController::class, 'show'])->name('api.pages.show');
