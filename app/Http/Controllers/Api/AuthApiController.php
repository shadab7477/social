<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Client;
use App\Models\ClientMember;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AuthApiController extends Controller
{
    /**
     * Direct Email + Password Login (returns Bearer token + active workspace).
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        if (!$user || empty($user->password) || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password.'],
            ]);
        }

        $workspaces = $user->workspaces()
            ->where('workspaces.is_active', true)
            ->where('workspace_members.is_active', true)
            ->get();

        $activeWorkspace = $workspaces->first();
        if (!$activeWorkspace) {
            return response()->json([
                'message' => 'No active workspace is assigned to this account.',
            ], 403);
        }

        $issued = ApiToken::issue(
            $user,
            $activeWorkspace,
            $validated['device_name'] ?? 'SocialHubPost Mobile'
        );

        return response()->json([
            'token' => $issued['plain_text_token'],
            'user' => $this->serializeUser($user),
            'workspace' => $this->serializeWorkspace($activeWorkspace, $user),
            'workspaces' => $workspaces->map(fn (Workspace $ws) => $this->serializeWorkspace($ws, $user))->values(),
        ]);
    }

    /**
     * Direct Email + Password + Workspace Signup (no OTP gate, immediate workspace provisioning).
     */
    public function register(Request $request, WorkspaceManagerService $workspaceManager): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'workspace_name' => ['required', 'string', 'min:2', 'max:120'],
            'timezone' => ['nullable', 'string', 'timezone', 'max:64'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $timezone = $validated['timezone'] ?? 'Asia/Kolkata';

        ApiToken::ensureTableExists();

        [$user, $workspace, $issued] = DB::transaction(function () use ($validated, $timezone, $workspaceManager) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
                'timezone' => $timezone,
            ]);

            $workspace = $workspaceManager->createWorkspace(
                $user,
                trim($validated['workspace_name']),
                $timezone
            );

            $issued = ApiToken::issue(
                $user,
                $workspace,
                $validated['device_name'] ?? 'SocialHubPost Mobile'
            );

            return [$user, $workspace, $issued];
        });

        return response()->json([
            'token' => $issued['plain_text_token'],
            'user' => $this->serializeUser($user),
            'workspace' => $this->serializeWorkspace($workspace, $user),
            'workspaces' => [$this->serializeWorkspace($workspace, $user)],
        ], 201);
    }

    /**
     * Send a 6-digit OTP to an existing user or invited client email for login.
     */
    public function sendLoginOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();
        $clientExists = Client::withoutGlobalScopes()
            ->whereRaw('LOWER(contact_email) = ?', [$email])
            ->exists();

        if (!$user && !$clientExists) {
            throw ValidationException::withMessages([
                'email' => ['No account or invited client found for this email address.'],
            ]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put("auth_otp_{$email}", $code, now()->addMinutes(10));

        try {
            Mail::html(
                "<div style='font-family:sans-serif;max-width:480px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;'>
                    <h2 style='margin:0 0 12px;color:#064e3b;'>Your SocialHubPost Login Code</h2>
                    <p style='color:#475569;'>Use this 6-digit verification code to sign in. It expires in 10 minutes.</p>
                    <div style='font-size:32px;font-weight:800;letter-spacing:6px;background:#eef6df;padding:16px;text-align:center;border-radius:10px;color:#064e3b;margin:16px 0;'>{$code}</div>
                    <p style='font-size:12px;color:#94a3b8;'>If you did not request this code, ignore this email.</p>
                </div>",
                function ($msg) use ($email) {
                    $msg->to($email)->subject('Your SocialHubPost Login Code');
                }
            );
        } catch (\Throwable $e) {
            Log::warning("API login OTP send failed for {$email}: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to send OTP email: ' . $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'message' => "A 6-digit login code has been sent to {$email}.",
        ]);
    }

    /**
     * Verify 6-digit login OTP and issue mobile Bearer token.
     */
    public function verifyLoginOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'otp_code' => ['required', 'string', 'digits:6'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $cachedCode = Cache::get("auth_otp_{$email}");

        if (!$cachedCode || trim($validated['otp_code']) !== (string) $cachedCode) {
            throw ValidationException::withMessages([
                'otp_code' => ['Invalid or expired verification code.'],
            ]);
        }

        Cache::forget("auth_otp_{$email}");

        $user = User::where('email', $email)->first();
        $matchingClients = Client::withoutGlobalScopes()
            ->whereRaw('LOWER(contact_email) = ?', [$email])
            ->get();

        if (!$user && $matchingClients->isNotEmpty()) {
            $firstClient = $matchingClients->first();
            $user = User::create([
                'name' => $firstClient->contact_person ?: $firstClient->name,
                'email' => $email,
                'password' => null,
                'email_verified_at' => now(),
                'timezone' => $firstClient->timezone ?: 'Asia/Kolkata',
            ]);
        }

        if (!$user) {
            return response()->json(['message' => 'Account could not be resolved.'], 404);
        }

        foreach ($matchingClients as $client) {
            WorkspaceMember::firstOrCreate(
                ['workspace_id' => $client->workspace_id, 'user_id' => $user->id],
                ['role' => WorkspaceRole::CLIENT_VIEWER, 'is_active' => true, 'joined_at' => now()]
            );
            ClientMember::firstOrCreate(
                ['client_id' => $client->id, 'user_id' => $user->id],
                ['can_approve' => true]
            );
        }

        $workspaces = $user->workspaces()
            ->where('workspaces.is_active', true)
            ->where('workspace_members.is_active', true)
            ->get();

        $activeWorkspace = $workspaces->first();
        if (!$activeWorkspace) {
            return response()->json([
                'message' => 'No active workspace is assigned to this account.',
            ], 403);
        }

        $issued = ApiToken::issue(
            $user,
            $activeWorkspace,
            $validated['device_name'] ?? 'SocialHubPost Mobile'
        );

        return response()->json([
            'token' => $issued['plain_text_token'],
            'user' => $this->serializeUser($user),
            'workspace' => $this->serializeWorkspace($activeWorkspace, $user),
            'workspaces' => $workspaces->map(fn (Workspace $ws) => $this->serializeWorkspace($ws, $user))->values(),
        ]);
    }

    /**
     * Validate signup payload (password optional for passwordless OTP flow) and send 6-digit email OTP.
     */
    public function sendRegisterOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'workspace_name' => ['required', 'string', 'min:2', 'max:120'],
            'timezone' => ['nullable', 'string', 'timezone', 'max:64'],
        ]);

        $email = strtolower(trim($validated['email']));
        $code = (string) random_int(100000, 999999);
        Cache::put("register_otp_{$email}", $code, now()->addMinutes(10));

        try {
            Mail::html(
                "<div style='font-family:sans-serif;max-width:480px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;'>
                    <h2 style='margin:0 0 12px;color:#064e3b;'>Verify Your Email for SocialHubPost</h2>
                    <p style='color:#475569;'>Enter this 6-digit code to verify your email and create workspace <strong>" . e($validated['workspace_name']) . "</strong>:</p>
                    <div style='font-size:32px;font-weight:800;letter-spacing:6px;background:#eef6df;padding:16px;text-align:center;border-radius:10px;color:#064e3b;margin:16px 0;'>{$code}</div>
                    <p style='font-size:12px;color:#94a3b8;'>Code expires in 10 minutes.</p>
                </div>",
                function ($msg) use ($email) {
                    $msg->to($email)->subject('Verify Your Email - SocialHubPost');
                }
            );
        } catch (\Throwable $e) {
            Log::warning("API register OTP send failed for {$email}: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to send verification email: ' . $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'message' => "6-digit verification code sent to {$email}.",
        ]);
    }

    /**
     * Verify signup OTP, create account & workspace (with or without password), and issue Bearer token.
     */
    public function verifyRegisterOtp(Request $request, WorkspaceManagerService $workspaceManager): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'workspace_name' => ['required', 'string', 'min:2', 'max:120'],
            'otp_code' => ['required', 'string', 'digits:6'],
            'timezone' => ['nullable', 'string', 'timezone', 'max:64'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $cachedCode = Cache::get("register_otp_{$email}");

        if (!$cachedCode || trim($validated['otp_code']) !== (string) $cachedCode) {
            throw ValidationException::withMessages([
                'otp_code' => ['Invalid or expired verification code.'],
            ]);
        }

        Cache::forget("register_otp_{$email}");

        $timezone = $validated['timezone'] ?? 'Asia/Kolkata';

        ApiToken::ensureTableExists();

        [$user, $workspace, $issued] = DB::transaction(function () use ($validated, $email, $timezone, $workspaceManager) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => $email,
                'password' => !empty($validated['password']) ? Hash::make($validated['password']) : null,
                'email_verified_at' => now(),
                'timezone' => $timezone,
            ]);

            $workspace = $workspaceManager->createWorkspace(
                $user,
                trim($validated['workspace_name']),
                $timezone
            );

            $issued = ApiToken::issue(
                $user,
                $workspace,
                $validated['device_name'] ?? 'SocialHubPost Mobile'
            );

            return [$user, $workspace, $issued];
        });

        return response()->json([
            'token' => $issued['plain_text_token'],
            'user' => $this->serializeUser($user),
            'workspace' => $this->serializeWorkspace($workspace, $user),
            'workspaces' => [$this->serializeWorkspace($workspace, $user)],
        ], 201);
    }

    /**
     * Return authenticated user, active workspace, and all accessible workspaces.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        /** @var Workspace $workspace */
        $workspace = app('current_workspace');
        $workspaces = $user->workspaces()
            ->where('workspaces.is_active', true)
            ->where('workspace_members.is_active', true)
            ->get();

        return response()->json([
            'user' => $this->serializeUser($user),
            'workspace' => $this->serializeWorkspace($workspace, $user),
            'workspaces' => $workspaces->map(fn (Workspace $ws) => $this->serializeWorkspace($ws, $user))->values(),
        ]);
    }

    /**
     * Switch active workspace for the current mobile token.
     */
    public function switchWorkspace(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workspace_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $workspace = $user->workspaces()
            ->where('workspaces.id', $validated['workspace_id'])
            ->where('workspaces.is_active', true)
            ->where('workspace_members.is_active', true)
            ->first();

        if (!$workspace) {
            return response()->json(['message' => 'Workspace not found or unauthorized.'], 403);
        }

        /** @var ApiToken|null $apiToken */
        $apiToken = $request->attributes->get('api_token');
        if ($apiToken) {
            $apiToken->update(['workspace_id' => $workspace->id]);
        }

        app()->instance('current_workspace', $workspace);

        return response()->json([
            'workspace' => $this->serializeWorkspace($workspace, $user),
        ]);
    }

    /**
     * Create a new client workspace and switch into it.
     */
    public function createWorkspace(Request $request, WorkspaceManagerService $workspaceManager): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'timezone' => ['nullable', 'string', 'timezone', 'max:64'],
        ]);

        $user = $request->user();
        $workspace = $workspaceManager->createWorkspace(
            $user,
            trim($validated['name']),
            $validated['timezone'] ?? ($user->timezone ?: 'Asia/Kolkata')
        );

        /** @var ApiToken|null $apiToken */
        $apiToken = $request->attributes->get('api_token');
        if ($apiToken) {
            $apiToken->update(['workspace_id' => $workspace->id]);
        }

        $workspaces = $user->workspaces()
            ->where('workspaces.is_active', true)
            ->where('workspace_members.is_active', true)
            ->get();

        return response()->json([
            'workspace' => $this->serializeWorkspace($workspace, $user),
            'workspaces' => $workspaces->map(fn (Workspace $ws) => $this->serializeWorkspace($ws, $user))->values(),
        ], 201);
    }

    /**
     * Revoke current mobile API token.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken|null $apiToken */
        $apiToken = $request->attributes->get('api_token');
        $apiToken?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => $user->timezone ?: 'Asia/Kolkata',
            'is_super_admin' => (bool) $user->is_super_admin,
            'has_password' => !empty($user->password),
            'avatar_url' => $user->avatar_url,
        ];
    }

    private function serializeWorkspace(Workspace $workspace, User $user): array
    {
        $role = $workspace->getMemberRole($user);

        return [
            'id' => $workspace->id,
            'uuid' => $workspace->uuid,
            'name' => $workspace->name,
            'slug' => $workspace->slug,
            'timezone' => $workspace->timezone ?: 'Asia/Kolkata',
            'plan_type' => $workspace->plan_type,
            'max_profiles' => $workspace->max_profiles,
            'role' => $role?->value,
            'role_label' => $role?->label(),
            'is_client_viewer' => $user->isClientViewer($workspace),
            'require_approval_default' => (bool) data_get($workspace->settings, 'require_approval_default', false),
        ];
    }
}

