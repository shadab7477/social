<?php

namespace App\Http\Controllers;

use App\Enums\SocialPlatform;
use App\Models\OAuthTransaction;
use App\Models\SocialProfile;
use App\Models\Workspace;
use App\Services\Social\Registry\SocialProviderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ClientConnectController extends Controller
{
    public function __construct(
        protected SocialProviderManager $providerManager
    ) {}

    /**
     * Show client connect landing page for the workspace.
     */
    public function show(string $uuid)
    {
        $workspace = Workspace::where('uuid', $uuid)->where('is_active', true)->firstOrFail();
        $connectedProfiles = SocialProfile::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->get();

        return view('client-connect.show', compact('workspace', 'connectedProfiles'));
    }

    /**
     * Initiate OAuth connect flow for a client via their shareable workspace link.
     */
    public function connect(Request $request, string $uuid, string $platform)
    {
        $workspace = Workspace::where('uuid', $uuid)->where('is_active', true)->firstOrFail();
        $platformEnum = SocialPlatform::tryFrom($platform);

        if (!$platformEnum) {
            abort(404, "Unsupported social platform: {$platform}");
        }

        $clientId = $this->providerManager->resolveClientId($platformEnum);

        if (empty($clientId) && !app()->environment('testing')) {
            return redirect()->route('client-connect.show', ['uuid' => $uuid])
                ->with('error', "{$platformEnum->label()} integration is currently being set up by your agency. Please try another platform or contact your agency admin.");
        }

        $codeVerifier = null;
        if ($platformEnum->supportsPKCE()) {
            $codeVerifier = Str::random(64);
        }

        $stateToken = Str::random(64);
        $callbackPlatform = $this->providerManager->resolveCallbackPlatform($platformEnum);
        $redirectUrl = route('oauth.callback', ['platform' => $callbackPlatform]);

        // Create transaction assigned to the workspace owner
        $transaction = OAuthTransaction::create([
            'state_token' => $stateToken,
            'workspace_id' => $workspace->id,
            'user_id' => $workspace->owner_id,
            'platform' => $callbackPlatform,
            'code_verifier' => $codeVerifier,
            'redirect_url' => $redirectUrl,
            'is_consumed' => false,
            'expires_at' => now()->addMinutes(30),
        ]);

        session([
            'client_connect_uuid' => $uuid,
            'client_connect_state' => $stateToken,
            'client_connect_workspace_id' => $workspace->id,
        ]);

        $oauthProvider = $this->providerManager->getOAuthProvider($platformEnum);
        $authUrl = $oauthProvider->getAuthorizationUrl($transaction);

        return redirect()->away($authUrl);
    }

    /**
     * Show success screen after client connects their account.
     */
    public function success(string $uuid)
    {
        $workspace = Workspace::where('uuid', $uuid)->where('is_active', true)->firstOrFail();
        $connectedProfiles = SocialProfile::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->latest()
            ->get();

        return view('client-connect.success', compact('workspace', 'connectedProfiles'));
    }

    /**
     * Save an Assisted Share Facebook Group or Personal Profile from Client Connect.
     */
    public function storeAssistedFacebook(Request $request, string $uuid)
    {
        $workspace = Workspace::where('uuid', $uuid)->where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'subtype' => ['required', 'in:group,profile'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'target_url' => ['required', 'url', 'max:1024', 'regex:/^https?:\/\/(www\.|m\.|mbasic\.)?(facebook\.com|fb\.com)\/.+/i'],
        ], [
            'target_url.regex' => 'Please enter a valid Facebook Group or Personal Profile URL (e.g. https://www.facebook.com/groups/...).',
        ]);

        SocialProfile::createAssistedFacebookChannel(
            $workspace->id,
            $validated['subtype'],
            $validated['name'],
            $validated['target_url']
        );

        $label = $validated['subtype'] === 'group' ? 'Facebook Group' : 'Personal Profile';

        return redirect()->route('client-connect.success', ['uuid' => $uuid])
            ->with('success', "Your {$label} '{$validated['name']}' has been added for 1-Click Assisted Publishing!");
    }
}

