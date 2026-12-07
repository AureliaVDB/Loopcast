<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('sends the browser protection headers on the website and the staff panel', function (string $url) {
    $response = $this->get('http://loopcast.ddev.site'.$url);

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->toContain("form-action 'self'");
    expect($response->headers->has('Strict-Transport-Security'))->toBeFalse();   // only over https
})->with(['/', '/login', '/admin/login']);

it('tells browsers to stick to https once the site is reached over https', function () {
    expect($this->get('https://loopcast.ddev.site/')->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});

it('logs out a login that was disabled while it was logged in', function () {
    $user = User::factory()->create()->assignRole(Role::Customer->value);
    $this->actingAs($user)->get('/account')->assertOk();

    $user->update(['disabled_at' => now()]);

    $this->get('/account')->assertRedirect('/login');
    $this->assertGuest();
});

it('ends all other sessions of a login when its password is reset', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'laptop', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'other-person', 'user_id' => User::factory()->create()->id, 'payload' => '', 'last_activity' => time()],
    ]);

    event(new PasswordReset($user));

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['other-person']);
});

it('makes admin and finance set up two-factor login before using the panel; other staff may choose', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin->value);
    $finance = User::factory()->create()->assignRole(Role::Finance->value);
    $support = User::factory()->create()->assignRole(Role::Support->value);

    $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/multi-factor-authentication/set-up');
    $this->actingAs($finance)->get('/admin/invoices')->assertRedirect('/admin/multi-factor-authentication/set-up');
    $this->actingAs($support)->get('/admin')->assertOk();

    $this->actingAs(User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value))->get('/admin')->assertOk();
});

it('keeps the two-factor secret encrypted in the database and out of the audit log', function () {
    $user = User::factory()->create()->assignRole(Role::Support->value);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    expect(DB::table('users')->where('id', $user->id)->value('app_authentication_secret'))->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($user->fresh()->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP')
        ->and(Activity::all()->pluck('properties')->toJson())->not->toContain('JBSWY3DPEHPK3PXP')
        ->and(Activity::where('description', 'two-factor login turned on')->exists())->toBeTrue();
});
