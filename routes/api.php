<?php

use App\Http\Controllers\Api\AnalyticsApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\InboxApiController;
use App\Http\Controllers\Api\MediaApiController;
use App\Http\Controllers\Api\PostApiController;
use App\Http\Controllers\Api\SocialAccountApiController;
use App\Http\Controllers\Api\WorkspaceResourcesApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public Direct & OTP Auth Endpoints
    Route::post('/auth/login', [AuthApiController::class, 'login']);
    Route::post('/auth/login/send-otp', [AuthApiController::class, 'sendLoginOtp']);
    Route::post('/auth/login/verify-otp', [AuthApiController::class, 'verifyLoginOtp']);
    Route::post('/auth/register', [AuthApiController::class, 'register']);
    Route::post('/auth/register/send-otp', [AuthApiController::class, 'sendRegisterOtp']);
    Route::post('/auth/register/verify-otp', [AuthApiController::class, 'verifyRegisterOtp']);
    Route::get('/reports/{reportId}/download', [WorkspaceResourcesApiController::class, 'downloadReport'])
        ->name('api.reports.download')
        ->middleware('signed');

    // Protected Multi-Tenant Bearer API Endpoints
    Route::middleware('api.auth')->group(function () {
        // Auth & Workspaces
        Route::get('/auth/me', [AuthApiController::class, 'me']);
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);
        // Agency Staff Only Endpoints
        Route::middleware('agency_only')->group(function () {
            Route::post('/auth/workspace/switch', [AuthApiController::class, 'switchWorkspace']);
            Route::post('/auth/workspaces', [AuthApiController::class, 'createWorkspace']);

            Route::post('/posts', [PostApiController::class, 'store']);
            Route::post('/posts/ai-generate', [PostApiController::class, 'generateAi']);
            Route::post('/posts/variants/{variantId}/retry', [PostApiController::class, 'retryVariant']);
            Route::post('/posts/variants/{variantId}/mark-assisted', [PostApiController::class, 'markAssistedPosted']);
            Route::post('/posts/{postId}/duplicate', [PostApiController::class, 'duplicatePost']);
            Route::delete('/posts/variants/{variantId}', [PostApiController::class, 'deleteVariant']);
            Route::patch('/calendar/{variantId}/reschedule', [PostApiController::class, 'reschedule']);

            Route::get('/social-accounts', [SocialAccountApiController::class, 'index']);
            Route::post('/social-accounts/assisted-facebook', [SocialAccountApiController::class, 'storeAssistedFacebook']);
            Route::patch('/social-accounts/profiles/{profileId}/toggle-publishing', [SocialAccountApiController::class, 'togglePublishing']);
            Route::patch('/social-accounts/profiles/{profileId}/client', [SocialAccountApiController::class, 'assignClient']);
            Route::delete('/social-accounts/profiles/{profileId}', [SocialAccountApiController::class, 'destroyProfile']);

            Route::get('/media', [MediaApiController::class, 'index']);
            Route::post('/media/upload', [MediaApiController::class, 'upload']);
            Route::post('/media/folders', [MediaApiController::class, 'createFolder']);
            Route::delete('/media/{assetId}', [MediaApiController::class, 'destroy']);

            Route::get('/inbox', [InboxApiController::class, 'index']);
            Route::get('/inbox/{conversationId}', [InboxApiController::class, 'show']);
            Route::post('/inbox/{conversationId}/reply', [InboxApiController::class, 'reply']);
            Route::post('/inbox/{conversationId}/status', [InboxApiController::class, 'toggleStatus']);
            Route::post('/inbox/sync', [InboxApiController::class, 'sync']);

            Route::get('/clients', [WorkspaceResourcesApiController::class, 'clients']);
            Route::post('/clients', [WorkspaceResourcesApiController::class, 'storeClient']);
            Route::delete('/clients/{clientId}', [WorkspaceResourcesApiController::class, 'destroyClient']);

            Route::get('/team', [WorkspaceResourcesApiController::class, 'team']);
            Route::post('/team/invite', [WorkspaceResourcesApiController::class, 'inviteMember']);
            Route::patch('/team/members/{memberId}/role', [WorkspaceResourcesApiController::class, 'updateMemberRole']);
            Route::delete('/team/members/{memberId}', [WorkspaceResourcesApiController::class, 'removeMember']);

            Route::get('/billing', [WorkspaceResourcesApiController::class, 'billing']);
            Route::post('/billing/plan', [WorkspaceResourcesApiController::class, 'updatePlan']);

            Route::get('/automations', [WorkspaceResourcesApiController::class, 'automations']);
            Route::post('/automations', [WorkspaceResourcesApiController::class, 'storeAutomation']);
            Route::patch('/automations/{ruleId}/toggle', [WorkspaceResourcesApiController::class, 'toggleAutomation']);
            Route::delete('/automations/{ruleId}', [WorkspaceResourcesApiController::class, 'destroyAutomation']);

            Route::put('/settings/workspace', [WorkspaceResourcesApiController::class, 'updateWorkspaceSettings']);
        });

        // Shared Workspace Routes (Agency + Client Portal)
        Route::get('/dashboard', [DashboardApiController::class, 'index']);
        Route::get('/posts', [PostApiController::class, 'index']);
        Route::get('/calendar', [PostApiController::class, 'calendar']);
        Route::get('/analytics', [AnalyticsApiController::class, 'index']);
        Route::post('/analytics/sync', [AnalyticsApiController::class, 'sync']);

        Route::get('/approvals', [WorkspaceResourcesApiController::class, 'approvals']);
        Route::post('/approvals/{approvalId}/approve', [WorkspaceResourcesApiController::class, 'approvePost']);
        Route::post('/approvals/{approvalId}/request-changes', [WorkspaceResourcesApiController::class, 'requestChanges']);
        Route::post('/approvals/{approvalId}/reject', [WorkspaceResourcesApiController::class, 'rejectPost']);

        Route::get('/reports', [WorkspaceResourcesApiController::class, 'reports']);
        Route::post('/reports', [WorkspaceResourcesApiController::class, 'generateReport']);

        Route::put('/settings/profile', [WorkspaceResourcesApiController::class, 'updateProfileSettings']);
        Route::put('/settings/password', [WorkspaceResourcesApiController::class, 'updatePassword']);
    });
});
