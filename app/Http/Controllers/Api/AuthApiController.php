<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
