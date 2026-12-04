<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostingerReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_cron_run_enforces_cron_secret_when_configured(): void
    {
        config()->set('app.cron_secret', 'super_secret_hostinger_token');
        config()->set('queue.default', 'sync');

        $forbidden = $this->getJson(route('cron.run'));
        $forbidden->assertStatus(403);

        $wrong = $this->getJson(route('cron.run', ['token' => 'wrong_token']));
        $wrong->assertStatus(403);

        $authorized = $this->getJson(route('cron.run', ['token' => 'super_secret_hostinger_token']));
        $authorized->assertOk()->assertJsonPath('status', 'success');
    }

    public function test_hostinger_htaccess_and_user_ini_files_exist(): void
    {
        $this->assertFileExists(base_path('.htaccess'));
        $this->assertFileExists(public_path('.htaccess'));
        $this->assertFileExists(public_path('.user.ini'));
        $this->assertFileExists(base_path('deploy-hostinger.sh'));
    }

    public function test_local_http_request_does_not_force_https_asset_urls(): void
    {
        config()->set('app.url', 'https://postsync.cloud');

        $response = $this->get('http://127.0.0.1:8000/');
        $response->assertOk();
        $response->assertDontSee('https://127.0.0.1:8000/build/', false);
    }
}

