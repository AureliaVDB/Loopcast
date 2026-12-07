<?php

use App\Console\Commands\AutomationCredentialsCommand;
use App\Services\Automation\AutomationTokens;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    config(['loopcast.n8n.webhook_secret' => 'test-webhook-secret']);
    $this->file = storage_path('framework/testing/n8n-credentials.json');
    File::delete($this->file);
});

afterEach(fn () => File::delete($this->file));

it('never prints tokens: it needs an output file', function () {
    $this->artisan('automation:credentials')->assertFailed()->expectsOutputToContain('never printed');
});

it('writes one credential per workflow, plus the webhook secret and SMTP, readable only by the owner', function () {
    $this->artisan('automation:credentials', ['--output' => $this->file])->assertSuccessful();

    $credentials = collect(json_decode(File::get($this->file), true))->keyBy('id');
    expect($credentials->keys()->all())->toEqualCanonicalizing(array_values(AutomationCredentialsCommand::CREDENTIAL_IDS))
        ->and(fileperms($this->file) & 0777)->toBe(0600)
        ->and($credentials['lcWebhookSecret1']['data'])->toBe(['name' => 'X-Loopcast-Token', 'value' => 'test-webhook-secret']);

    // Each token works and has exactly its workflow's abilities; the database only keeps a hash.
    $plain = substr($credentials['lcApiOnboarding1']['data']['value'], strlen('Bearer '));
    $token = PersonalAccessToken::findToken($plain);
    expect($token->abilities)->toBe(AutomationTokens::WORKFLOWS['onboarding'])
        ->and($token->expires_at->isAfter(now()->addMonths(11)))->toBeTrue()
        ->and(PersonalAccessToken::where('token', $plain)->exists())->toBeFalse();
});

it('makes the workflow JSON refer to exactly these credentials, with no secret in it', function () {
    $ids = array_values(AutomationCredentialsCommand::CREDENTIAL_IDS);

    foreach (File::glob(base_path('n8n/workflows/*.json')) as $file) {
        $json = File::get($file);
        $workflow = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        foreach ($workflow['nodes'] as $node) {
            foreach ($node['credentials'] ?? [] as $credential) {
                expect($ids)->toContain($credential['id']);
            }
        }
        expect($json)->not->toMatch('/Bearer\s+\d+\|/')->not->toContain('X-Loopcast-Token":"');
    }
});
