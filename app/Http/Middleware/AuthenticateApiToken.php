<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken() ?: (string) $request->header('X-Api-Token', '');
        $apiToken = ApiToken::findValidToken($bearer);

        if (!$apiToken || !$apiToken->user) {
            return response()->json([
                'message' => 'Unauthenticated. Please log in to obtain a valid API token.',
            ], 401);
        }

        $user = $apiToken->user;
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        // Resolve active workspace for API request (explicit header -> token workspace -> first active workspace)
        $requestedWorkspaceId = $request->header('X-Workspace-Id');
        $workspace = null;

        if ($requestedWorkspaceId && is_numeric($requestedWorkspaceId)) {
            $workspace = $user->workspaces()
                ->where('workspaces.id', (int) $requestedWorkspaceId)
                ->where('workspaces.is_active', true)
                ->where('workspace_members.is_active', true)
                ->first();
        }

        if (!$workspace && $apiToken->workspace_id) {
            $workspace = $user->workspaces()
                ->where('workspaces.id', $apiToken->workspace_id)
                ->where('workspaces.is_active', true)
                ->where('workspace_members.is_active', true)
                ->first();
        }

        if (!$workspace) {
            $workspace = $user->workspaces()
                ->where('workspaces.is_active', true)
                ->where('workspace_members.is_active', true)
                ->first();
        }

        if (!$workspace) {
            return response()->json([
                'message' => 'No active workspace found for this account.',
            ], 403);
        }

        $apiToken->forceFill([
            'workspace_id' => $workspace->id,
            'last_used_at' => now(),
        ])->save();

        $request->attributes->set('api_token', $apiToken);
        $request->attributes->set('current_workspace', $workspace);
        app()->instance('current_workspace', $workspace);

        return $next($request);
    }
}

