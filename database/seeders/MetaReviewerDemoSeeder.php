<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\User;
use App\Services\Tenancy\WorkspaceManagerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MetaReviewerDemoSeeder extends Seeder
{
    public const DEMO_EMAIL = 'reviewer@socialhubpost.com';
    public const DEMO_PASSWORD = 'MetaReview#2026';

    /**
     * Create or reset a clean demo agency account for Meta App Review testers.
     */
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => self::DEMO_EMAIL],
            [
                'name' => 'Meta App Reviewer',
                'password' => Hash::make(self::DEMO_PASSWORD),
                'is_super_admin' => false,
                'timezone' => 'Asia/Kolkata',
            ]
        );
        if (!$user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $workspace = $user->ownedWorkspaces()->first();
        if (!$workspace) {
            $workspace = app(WorkspaceManagerService::class)->createWorkspace(
                $user,
                'Meta App Review Sandbox',
                'Asia/Kolkata',
                'INR'
            );
        }

        Client::updateOrCreate(
            [
                'workspace_id' => $workspace->id,
                'client_code' => 'META-REV',
            ],
            [
                'name' => 'Meta Review Test Client',
                'notes' => 'Dedicated sandbox client for Meta App Review permission verification.',
                'status' => 'active',
            ]
        );
    }
}
