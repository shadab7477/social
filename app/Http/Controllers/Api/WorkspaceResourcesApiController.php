<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalStatus;
use App\Enums\PostStatus;
use App\Enums\ReportFormat;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Jobs\Analytics\SyncProfileAnalyticsJob;
use App\Models\Approval;
use App\Models\Client;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\Report;
use App\Models\ReportConfig;
use App\Models\SocialProfile;
use App\Models\UsageRecord;
use App\Models\WorkspaceInvitation;
use App\Models\WorkspaceMember;
use App\Services\Approvals\ApprovalService;
use App\Services\Clients\ClientService;
use App\Services\Reports\ReportBuilderService;
use App\Services\Tenancy\WorkspaceManagerService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class WorkspaceResourcesApiController extends Controller
{
    // ==========================================
    // CLIENTS
    // ==========================================

    public function clients(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $query = Client::withCount('profiles')->orderBy('name');
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('client_code', 'like', "%{$search}%"));
        }

        return response()->json([
            'clients' => $query->get()->map(fn (Client $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'client_code' => $c->client_code,
                'contact_person' => $c->contact_person,
                'contact_email' => $c->contact_email,
                'contact_phone' => $c->contact_phone,
                'timezone' => $c->timezone,
                'status' => $c->status,
                'profiles_count' => (int) $c->profiles_count,
            ])->values(),
        ]);
    }

    public function storeClient(Request $request, ClientService $clientService): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'client_code' => ['nullable', 'string', 'max:50'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
        ]);

        $client = $clientService->createClient(app('current_workspace'), $validated);

        return response()->json([
            'message' => 'Client created.',
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'client_code' => $client->client_code,
                'status' => $client->status,
            ],
        ], 201);
    }

    public function destroyClient(int $clientId): JsonResponse
    {
        Client::findOrFail($clientId)->delete();
        return response()->json(['message' => 'Client deleted.']);
    }

    // ==========================================
    // APPROVALS
    // ==========================================

    public function approvals(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'pending');
        $query = Approval::with(['post.client', 'post.author', 'post.variants.socialProfile'])
            ->latest('updated_at');

        if ($status !== '' && $status !== 'all') {
            $statusEnum = ApprovalStatus::tryFrom($status);
            if ($statusEnum) {
                $query->where('status', $statusEnum);
            }
        }

        return response()->json([
            'approvals' => $query->take(40)->get()->map(fn (Approval $a) => [
                'id' => $a->id,
                'post_id' => $a->post_id,
                'status' => $a->status?->value,
                'stage' => $a->current_stage?->value,
                'rejection_reason' => $a->rejection_reason,
                'caption' => $a->post?->base_caption ?? '',
                'title' => $a->post?->title,
                'client_name' => $a->post?->client?->name,
                'author_name' => $a->post?->author?->name,
                'scheduled_at' => $a->post?->scheduled_at?->toIso8601String(),
                'channels' => $a->post?->variants->map(fn ($v) => $v->socialProfile?->name)->filter()->values() ?? [],
            ])->values(),
        ]);
    }

    public function approvePost(int $approvalId, Request $request, ApprovalService $approvalService): JsonResponse
    {
        $approval = Approval::with(['post.client.members'])->findOrFail($approvalId);
        $approvalService->approve($approval, $request->user(), $request->input('note'));

        return response()->json(['message' => 'Post approved.']);
    }

    public function requestChanges(int $approvalId, Request $request, ApprovalService $approvalService): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $approval = Approval::findOrFail($approvalId);
        $approvalService->requestChanges($approval, $request->user(), $validated['reason']);

        return response()->json(['message' => 'Revision requested and post returned to draft.']);
    }

    public function rejectPost(int $approvalId, Request $request, ApprovalService $approvalService): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $approval = Approval::findOrFail($approvalId);
        $approvalService->reject($approval, $request->user(), $validated['reason']);

        return response()->json(['message' => 'Post rejected.']);
    }

    // ==========================================
    // TEAM & ROLES
    // ==========================================

    public function team(): JsonResponse
    {
        $workspace = app('current_workspace');
        $members = WorkspaceMember::where('workspace_id', $workspace->id)->with('user')->get();
        $invitations = WorkspaceInvitation::where('workspace_id', $workspace->id)
            ->whereNull('accepted_at')
            ->latest()
            ->get();

        return response()->json([
            'members' => $members->map(fn (WorkspaceMember $m) => [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name ?? 'Member',
                'email' => $m->user?->email ?? '',
                'role' => $m->role->value,
                'role_label' => $m->role->label(),
                'is_owner' => $m->isOwner(),
            ])->values(),
            'invitations' => $invitations->map(fn (WorkspaceInvitation $inv) => [
                'id' => $inv->id,
                'email' => $inv->email,
                'role' => $inv->role?->value ?? (string) $inv->role,
                'invite_url' => route('invitations.accept', ['token' => $inv->token]),
                'expires_at' => $inv->expires_at?->toIso8601String(),
            ])->values(),
            'roles' => collect(WorkspaceRole::cases())
                ->reject(fn (WorkspaceRole $r) => $r === WorkspaceRole::OWNER)
                ->map(fn (WorkspaceRole $r) => ['value' => $r->value, 'label' => $r->label()])
                ->values(),
        ]);
    }

    public function inviteMember(Request $request, WorkspaceManagerService $workspaceManager): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', 'in:admin,manager,editor,client_viewer'],
        ]);

        $workspace = app('current_workspace');
        $invitation = $workspaceManager->inviteMember(
            $workspace,
            $request->user(),
            $validated['email'],
            WorkspaceRole::from($validated['role'])
        );

        return response()->json([
            'message' => 'Invitation created.',
            'invite_url' => route('invitations.accept', ['token' => $invitation->token]),
        ], 201);
    }

    public function updateMemberRole(int $memberId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'in:admin,manager,editor,client_viewer'],
        ]);

        $workspace = app('current_workspace');
        $member = WorkspaceMember::where('workspace_id', $workspace->id)->findOrFail($memberId);
        if ($member->isOwner()) {
            return response()->json(['message' => 'Primary workspace owner role cannot be changed.'], 422);
        }

        $member->update(['role' => WorkspaceRole::from($validated['role'])]);

        return response()->json(['message' => 'Member role updated.']);
    }

    public function removeMember(int $memberId): JsonResponse
    {
        $workspace = app('current_workspace');
        $member = WorkspaceMember::where('workspace_id', $workspace->id)->findOrFail($memberId);
        if ($member->isOwner()) {
            return response()->json(['message' => 'Primary workspace owner cannot be removed.'], 422);
        }

        $member->delete();
        return response()->json(['message' => 'Team member removed.']);
    }

    // ==========================================
    // REPORTS
    // ==========================================

    public function reports(): JsonResponse
    {
        $workspace = app('current_workspace');
        $reports = Report::with('client')->latest()->take(25)->get()->map(fn (Report $r) => [
            'id' => $r->id,
            'title' => $r->title,
            'format' => $r->format?->value ?? (string) $r->format,
            'status' => $r->status?->value ?? (string) $r->status,
            'client_name' => $r->client?->name,
            'date_from' => $r->date_from?->toDateString(),
            'date_to' => $r->date_to?->toDateString(),
            'download_url' => URL::temporarySignedRoute('api.reports.download', now()->addMinutes(30), [
                'reportId' => $r->id,
                'workspace' => $workspace->id,
            ]),
            'created_at' => $r->created_at?->toIso8601String(),
        ])->values();

        return response()->json(['reports' => $reports]);
    }

    public function generateReport(Request $request, ReportBuilderService $reportService): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:180'],
            'format' => ['required', 'in:pdf,csv'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'client_id' => ['nullable', 'integer'],
        ]);

        $workspace = app('current_workspace');
        $clientId = $validated['client_id'] ?? null;
        $syncProfiles = SocialProfile::with('connection')
            ->where('is_active', true)
            ->when($clientId, fn ($q) => $q->where('client_id', (int) $clientId))
            ->get();
        SyncProfileAnalyticsJob::syncStaleProfiles($syncProfiles);

        $report = $reportService->createReport(
            $request->user(),
            trim($validated['title']),
            $validated['format'] === 'csv' ? ReportFormat::CSV : ReportFormat::PDF,
            Carbon::parse($validated['date_from']),
            Carbon::parse($validated['date_to']),
            $validated['client_id'] ?? null,
            ['agency_name' => $workspace->name]
        );

        return response()->json([
            'message' => 'Report generated.',
            'report' => [
                'id' => $report->id,
                'title' => $report->title,
                'format' => $report->format->value,
                'download_url' => URL::temporarySignedRoute('api.reports.download', now()->addMinutes(30), [
                    'reportId' => $report->id,
                    'workspace' => $workspace->id,
                ]),
            ],
        ], 201);
    }

    public function downloadReport(Request $request, int $reportId)
    {
        $workspaceId = (int) $request->query('workspace');
        $report = Report::where('workspace_id', $workspaceId)->findOrFail($reportId);

        if (!$report->file_path || !Storage::disk('public')->exists($report->file_path)) {
            abort(404, 'The generated report file was not found.');
        }

        $cleanTitle = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $report->title);

        if ($report->format === ReportFormat::PDF && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $html = Storage::disk('public')->get($report->file_path);
            $html = preg_replace('/<link[^>]*>/i', '', $html) ?? $html;
            $accentColor = $report->branding_options['primary_color'] ?? '#4f46e5';
            $html = str_replace('var(--primary-accent)', $accentColor, $html);
            $downloadFilename = "{$cleanTitle}-{$report->date_from->format('Ymd')}-{$report->date_to->format('Ymd')}.pdf";

            return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)
                ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
                ->setPaper('a4', 'portrait')
                ->download($downloadFilename);
        }

        $fullPath = Storage::disk('public')->path($report->file_path);
        $extension = $report->format === ReportFormat::CSV ? 'csv' : 'html';
        $downloadFilename = "{$cleanTitle}-{$report->date_from->format('Ymd')}-{$report->date_to->format('Ymd')}.{$extension}";

        return response()->download($fullPath, $downloadFilename);
    }

    // ==========================================
    // BILLING & USAGE
    // ==========================================

    public function billing(): JsonResponse
    {
        $workspace = app('current_workspace');
        $month = now()->format('Y-m');
        $settings = $workspace->settings ?? [];
        $selectedPlan = $settings['billing_plan'] ?? match ($settings['plan_type'] ?? null) {
            'professional', 'agency' => 'agency_pro',
            'enterprise' => 'enterprise',
            default => 'starter',
        };

        $plans = [
            ['key' => 'starter', 'name' => 'Starter', 'monthly' => 29, 'annual' => 24, 'profiles' => 10, 'members' => 3, 'ai_limit' => 250, 'storage_mb' => 2048],
            ['key' => 'agency_pro', 'name' => 'Agency Pro', 'monthly' => 79, 'annual' => 65, 'profiles' => 50, 'members' => 15, 'ai_limit' => 2000, 'storage_mb' => 10240],
            ['key' => 'enterprise', 'name' => 'Enterprise', 'monthly' => 199, 'annual' => 165, 'profiles' => 250, 'members' => 100, 'ai_limit' => 10000, 'storage_mb' => 51200],
        ];

        $activePlan = collect($plans)->firstWhere('key', $selectedPlan) ?? $plans[0];
        if (isset($settings['max_profiles'])) {
            $activePlan['profiles'] = (int) $settings['max_profiles'];
        }

        return response()->json([
            'selected_plan' => $selectedPlan,
            'billing_cycle' => $settings['billing_cycle'] ?? 'monthly',
            'active_plan' => $activePlan,
            'plans' => $plans,
            'usage' => [
                'profiles' => SocialProfile::count(),
                'members' => $workspace->members()->count(),
                'posts' => Post::where('created_at', '>=', now()->startOfMonth())->count(),
                'ai_requests' => (int) UsageRecord::where('metric_key', 'ai_requests_count')
                    ->where('billing_cycle_month', $month)
                    ->value('usage_count'),
                'storage_mb' => round((MediaAsset::sum('file_size') ?? 0) / (1024 * 1024), 2),
            ],
        ]);
    }

    public function updatePlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'in:starter,agency_pro,enterprise'],
            'billing_cycle' => ['nullable', 'in:monthly,annual'],
        ]);

        $workspace = app('current_workspace');
        $quotas = [
            'starter' => ['plan_type' => 'starter', 'max_profiles' => 10],
            'agency_pro' => ['plan_type' => 'agency', 'max_profiles' => 50],
            'enterprise' => ['plan_type' => 'enterprise', 'max_profiles' => 250],
        ];

        $settings = $workspace->settings ?? [];
        $settings['billing_plan'] = $validated['plan'];
        $settings['plan_type'] = $quotas[$validated['plan']]['plan_type'];
        $settings['max_profiles'] = $quotas[$validated['plan']]['max_profiles'];
        if (!empty($validated['billing_cycle'])) {
            $settings['billing_cycle'] = $validated['billing_cycle'];
        }
        $settings['billing_updated_at'] = now()->toIso8601String();
        $workspace->update(['settings' => $settings]);

        return response()->json(['message' => 'Workspace plan updated.']);
    }

    // ==========================================
    // SETTINGS & PROFILE
    // ==========================================

    public function updateWorkspaceSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'timezone' => ['required', 'timezone'],
            'require_approval_default' => ['nullable', 'boolean'],
        ]);

        $workspace = app('current_workspace');
        $settings = $workspace->settings ?? [];
        $settings['require_approval_default'] = (bool) ($validated['require_approval_default'] ?? false);

        $workspace->update([
            'name' => trim($validated['name']),
            'timezone' => $validated['timezone'],
            'settings' => $settings,
        ]);

        return response()->json([
            'message' => 'Workspace settings saved.',
            'workspace_name' => $workspace->name,
            'timezone' => $workspace->timezone,
        ]);
    }

    public function updateProfileSettings(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email,' . $user->id],
        ]);

        $user->update([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
        ]);

        return response()->json([
            'message' => 'Profile updated.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $passwordInput = $request->has('new_password') ? 'new_password' : 'password';
        $validated = $request->validate([
            'current_password' => ['nullable', 'string'],
            $passwordInput => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        if (!empty($user->password) && !Hash::check((string) ($validated['current_password'] ?? ''), $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->update(['password' => Hash::make($validated[$passwordInput])]);

        return response()->json(['message' => 'Password saved successfully.']);
    }

    // ==========================================
    // AUTOMATIONS
    // ==========================================

    public function automations(): JsonResponse
    {
        $workspace = app('current_workspace');
        $rules = array_values($workspace?->settings['automations'] ?? []);
        $profiles = SocialProfile::where('is_active', true)->orderBy('name')->get(['id', 'name', 'platform']);

        $scheduledCount = Post::where('status', PostStatus::SCHEDULED)->count();
        $publishedCount = Post::where('status', PostStatus::PUBLISHED)->count();
        $reportSchedulesCount = ReportConfig::where('is_active', true)->count();

        $dailyActivity = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $dailyActivity[] = [
                'label' => $day->format('M d'),
                'published' => Post::where('status', PostStatus::PUBLISHED)->whereDate('created_at', $day->toDateString())->count(),
                'scheduled' => Post::where('status', PostStatus::SCHEDULED)->whereDate('scheduled_at', $day->toDateString())->count(),
            ];
        }

        $profileMap = $profiles->keyBy('id');
        $serializedRules = array_map(function (array $rule) use ($profileMap) {
            $targetId = isset($rule['target_profile_id']) ? (int) $rule['target_profile_id'] : null;
            $targetProfile = $targetId ? $profileMap->get($targetId) : null;

            return [
                'id' => (string) ($rule['id'] ?? ''),
                'name' => (string) ($rule['name'] ?? 'Untitled Rule'),
                'type' => (string) ($rule['type'] ?? 'rss_feed'),
                'source_url' => $rule['source_url'] ?? null,
                'target_profile_id' => $targetId,
                'target_profile_name' => $targetProfile?->name,
                'is_active' => (bool) ($rule['is_active'] ?? true),
                'created_at' => $rule['created_at'] ?? null,
            ];
        }, $rules);

        return response()->json([
            'automations' => $serializedRules,
            'profiles' => $profiles->map(fn (SocialProfile $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'platform' => $p->platform->value,
                'platform_label' => $p->platform->label(),
            ])->values(),
            'stats' => [
                'scheduled' => $scheduledCount,
                'published' => $publishedCount,
                'report_schedules' => $reportSchedulesCount,
                'active_rules' => collect($serializedRules)->where('is_active', true)->count(),
            ],
            'daily_activity' => $dailyActivity,
        ]);
    }

    public function storeAutomation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'type' => ['required', 'in:rss_feed,evergreen_queue,auto_analytics'],
            'source_url' => ['nullable', 'url', 'max:255'],
            'target_profile_id' => ['nullable', 'integer'],
        ]);

        $workspace = app('current_workspace');
        $settings = $workspace->settings ?? [];
        $automations = array_values($settings['automations'] ?? []);

        $targetProfileId = null;
        if (!empty($validated['target_profile_id'])) {
            $profile = SocialProfile::where('id', (int) $validated['target_profile_id'])->first();
            $targetProfileId = $profile?->id;
        }

        $newRule = [
            'id' => (string) Str::uuid(),
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'source_url' => $validated['source_url'] ?? null,
            'target_profile_id' => $targetProfileId,
            'is_active' => true,
            'created_at' => now()->toDateTimeString(),
        ];

        $automations[] = $newRule;
        $settings['automations'] = $automations;
        $workspace->update(['settings' => $settings]);

        return response()->json([
            'message' => 'Automation workflow created and enabled.',
            'automation' => $newRule,
        ], 201);
    }

    public function toggleAutomation(string $ruleId): JsonResponse
    {
        $workspace = app('current_workspace');
        $settings = $workspace->settings ?? [];
        $automations = array_values($settings['automations'] ?? []);

        $updated = null;
        foreach ($automations as &$rule) {
            if (($rule['id'] ?? '') === $ruleId) {
                $rule['is_active'] = !((bool) ($rule['is_active'] ?? true));
                $updated = $rule;
                break;
            }
        }
        unset($rule);

        if (!$updated) {
            return response()->json(['message' => 'Automation workflow not found.'], 404);
        }

        $settings['automations'] = $automations;
        $workspace->update(['settings' => $settings]);

        return response()->json([
            'message' => $updated['is_active'] ? 'Automation enabled.' : 'Automation paused.',
            'automation' => $updated,
        ]);
    }

    public function destroyAutomation(string $ruleId): JsonResponse
    {
        $workspace = app('current_workspace');
        $settings = $workspace->settings ?? [];
        $automations = array_values($settings['automations'] ?? []);
        $filtered = array_values(array_filter(
            $automations,
            fn (array $r) => ($r['id'] ?? '') !== $ruleId
        ));

        if (count($filtered) === count($automations)) {
            return response()->json(['message' => 'Automation workflow not found.'], 404);
        }

        $settings['automations'] = $filtered;
        $workspace->update(['settings' => $settings]);

        return response()->json(['message' => 'Automation removed.']);
    }
}

