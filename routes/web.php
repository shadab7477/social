<?php

use App\Http\Controllers\WorkspaceSwitchController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use Illuminate\Support\Facades\Route;

// Public Landing Page & Marketing
Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/pricing', function () {
    return view('welcome');
})->name('pricing');

// Legal & Meta Compliance Pages
Route::redirect('/privacy', '/privacy-policy');
Route::get('/privacy-policy', function () {
    return view('legal.privacy');
})->name('legal.privacy');

Route::get('/terms', function () {
    return view('legal.terms');
})->name('legal.terms');

Route::get('/data-deletion', function () {
    return view('legal.deletion');
})->name('legal.deletion');

Route::get('/deletion-status', function () {
    return view('legal.deletion-status');
})->name('legal.deletion.status');

// Webhooks Endpoints (CSRF Exempt)
Route::get('/webhooks/meta', [\App\Http\Controllers\MetaWebhookController::class, 'verify'])->name('webhooks.meta.verify');
Route::post('/webhooks/meta', [\App\Http\Controllers\MetaWebhookController::class, 'handle'])->name('webhooks.meta.handle');
Route::get('/webhooks/meta/data-deletion', fn () => redirect()->route('legal.deletion'));
Route::post('/webhooks/meta/data-deletion', [\App\Http\Controllers\MetaWebhookController::class, 'dataDeletion'])->name('webhooks.meta.data-deletion');
Route::get('/webhooks/meta/deauthorize', fn () => response()->json(['status' => 'active', 'service' => 'SocialHubPost Meta Deauthorize Endpoint']));
Route::post('/webhooks/meta/deauthorize', [\App\Http\Controllers\MetaWebhookController::class, 'deauthorize'])->name('webhooks.meta.deauthorize');

// Guest Authentication Routes (Livewire 3)
Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
});

// Workspace Team Invitation Acceptance (Public or Auth)
Route::get('/invite/accept/{token}', \App\Http\Controllers\WorkspaceInviteController::class)->name('invitations.accept');

// Public Client Social Account Connect (Client can connect their own Facebook/Instagram/LinkedIn/YouTube)
Route::get('/client-connect/{uuid}', [\App\Http\Controllers\ClientConnectController::class, 'show'])->name('client-connect.show');
Route::get('/client-connect/{uuid}/connect/{platform}', [\App\Http\Controllers\ClientConnectController::class, 'connect'])->name('client-connect.oauth');
Route::post('/client-connect/{uuid}/assisted-facebook', [\App\Http\Controllers\ClientConnectController::class, 'storeAssistedFacebook'])->name('client-connect.assisted-facebook');
Route::get('/client-connect/{uuid}/success', [\App\Http\Controllers\ClientConnectController::class, 'success'])->name('client-connect.success');

// OAuth 2.0 Callback (Public endpoint: handles both dashboard users and external client connect handshakes)
Route::get('/oauth/callback/{platform}', [\App\Http\Controllers\SocialOAuthController::class, 'callback'])->name('oauth.callback');

// Authenticated User Session Termination
Route::post('/logout', function () {
    auth()->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/');
})->name('logout')->middleware('auth');

// Protected Multi-Tenant SaaS Workspace Routes
Route::middleware(['auth', 'workspace'])->group(function () {
    // Client Portal & Shared Routes (scoped automatically for client_viewer role)
    Route::get('/dashboard', \App\Livewire\Dashboard\WorkspaceDashboard::class)->name('dashboard');
    Route::get('/calendar', \App\Livewire\Calendar\ContentCalendar::class)->name('calendar');
    Route::get('/posts', \App\Livewire\Posts\PostList::class)->name('posts.index');
    Route::get('/analytics', \App\Livewire\Analytics\AnalyticsDashboard::class)->name('analytics.index');
    Route::get('/reports', \App\Livewire\Reports\ReportBuilder::class)->name('reports.index');
    Route::get('/reports/{report}/download', [\App\Http\Controllers\ReportDownloadController::class, 'download'])->name('reports.download');
    Route::get('/approvals', \App\Livewire\Approvals\ApprovalCenter::class)->name('approvals.index');

    // Agency Staff Only Routes (blocked for client_viewer accounts)
    Route::middleware('agency_only')->group(function () {
        Route::post('/workspace/switch/{workspaceId}', WorkspaceSwitchController::class)->name('workspace.switch');
        Route::post('/workspaces/create', \App\Http\Controllers\WorkspaceCreateController::class)->name('workspaces.create');
        Route::get('/composer', \App\Livewire\Composer\PostComposer::class)->name('composer');
        Route::get('/media', \App\Livewire\MediaLibrary\MediaManager::class)->name('media.index');
        Route::get('/social-accounts', \App\Livewire\SocialAccounts\AccountManager::class)->name('social-accounts.index');
        Route::get('/extension/download', function () {
            $extensionDir = base_path('chrome-extension');
            abort_unless(is_dir($extensionDir), 404, 'Extension package not found.');

            $zipPath = storage_path('app/socialhubpost-chrome-extension-' . uniqid() . '.zip');
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                abort(500, 'Could not build extension archive.');
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($extensionDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($files as $file) {
                if (!$file->isDir()) {
                    $relativePath = 'socialhubpost-extension/' . ltrim(str_replace([$extensionDir, '\\'], ['', '/'], $file->getPathname()), '/');
                    $zip->addFile($file->getPathname(), $relativePath);
                }
            }
            $zip->close();

            return response()->download($zipPath, 'socialhubpost-chrome-extension.zip')->deleteFileAfterSend(true);
        })->name('extension.download');
        Route::get('/oauth/connect/{platform}', [\App\Http\Controllers\SocialOAuthController::class, 'connect'])->name('oauth.connect');
        Route::get('/inbox', \App\Livewire\Inbox\UnifiedInbox::class)->name('inbox.index');
        Route::get('/clients', \App\Livewire\Clients\ClientManager::class)->name('clients.index');
        Route::get('/team', \App\Livewire\Team\MemberManager::class)->name('team.index');
        Route::get('/automations', \App\Livewire\Automations\AutomationManager::class)->name('automations.index');
        Route::get('/billing', \App\Livewire\Billing\BillingManager::class)->name('billing.index');
        Route::get('/settings', \App\Livewire\Settings\WorkspaceSettings::class)->name('settings.index');
    });
});

// Super Administrator Platform Master Control Panel
Route::middleware(['auth', 'super_admin'])->prefix('admin')->group(function () {
    Route::get('/', \App\Livewire\Admin\AdminDashboard::class)->name('admin.dashboard');
});

// Background Cron Runner Trigger (for Hostinger shared/cloud hosting cron URL)
Route::get('/cron/run', function (\Illuminate\Http\Request $request) {
    $expectedSecret = config('app.cron_secret');
    if (!empty($expectedSecret)) {
        $provided = (string) ($request->query('token') ?? $request->header('X-Cron-Secret', ''));
        if (!hash_equals((string) $expectedSecret, $provided)) {
            abort(403, 'Invalid cron token.');
        }
    }

    \Illuminate\Support\Facades\Artisan::call('schedule:run');
    $scheduleOutput = trim(\Illuminate\Support\Facades\Artisan::output());

    $queueOutput = '';
    if (config('queue.default') !== 'sync') {
        \Illuminate\Support\Facades\Artisan::call('queue:work', [
            '--queue' => 'publishing,default',
            '--stop-when-empty' => true,
            '--max-time' => 45,
            '--tries' => 3,
        ]);
        $queueOutput = trim(\Illuminate\Support\Facades\Artisan::output());
    }

    return response()->json([
        'status' => 'success',
        'message' => 'Scheduler and queue executed successfully',
        'schedule_output' => $scheduleOutput,
        'queue_output' => $queueOutput,
    ]);
})->name('cron.run');

// Storage Asset Serving Fallback (ensures uploaded media works even without symlinks or on shared hosting)
Route::get('/storage/{path}', function (string $path) {
    $cleanPath = str_replace(['../', '..\\'], '', $path);
    $fullPath = storage_path('app/public/' . ltrim($cleanPath, '/\\'));

    if (!file_exists($fullPath) || is_dir($fullPath)) {
        abort(404);
    }

    $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    $mimeType = match ($extension) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
        'mp4' => 'video/mp4',
        'mov' => 'video/quicktime',
        'pdf' => 'application/pdf',
        default => mime_content_type($fullPath) ?: 'application/octet-stream',
    };

    return response()->file($fullPath, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->where('path', '.*')->name('storage.local');

