<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('logs a customer in and out', function () {
    $user = User::factory()->create(['email' => 'me@fixture.test', 'password' => 'a-long-password']);

    $this->post('/login', ['email' => 'ME@fixture.test', 'password' => 'a-long-password'])->assertRedirect('/account');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

it('says who is logged in on the login page, instead of sending them on without a word', function () {
    $staff = User::factory()->create(['name' => 'Staff Fixture', 'email' => 'staff@fixture.test']);

    $this->actingAs($staff)->get('/login')
        ->assertOk()
        ->assertSee('You are logged in as')
        ->assertSee('staff@fixture.test')
        ->assertSee('Log out to use another account')
        ->assertDontSee('Keep me logged in');

    $this->post('/logout', ['then' => 'login'])->assertRedirect('/login');
    $this->assertGuest();
});

it('sends a logout only to the login page or home', function () {
    $this->actingAs(User::factory()->create())->post('/logout', ['then' => 'https://evil.example'])->assertRedirect('/');
});

it('logs an imported login in with the old MD5 password and moves it to bcrypt', function () {
    $user = User::factory()->create(['password' => null, 'legacy_password_md5' => md5('jan2019')]);

    $this->post('/login', ['email' => $user->email, 'password' => 'jan2019'])->assertRedirect('/account');

    expect($user->fresh()->legacy_password_md5)->toBeNull()
        ->and(Hash::check('jan2019', (string) $user->fresh()->password))->toBeTrue();
});

it('gives the same answer for a wrong password and an unknown address', function () {
    User::factory()->create(['email' => 'me@fixture.test', 'password' => 'a-long-password']);

    $this->post('/login', ['email' => 'me@fixture.test', 'password' => 'wrong'])->assertSessionHasErrors(['email' => 'These details do not match a login.']);
    $this->post('/login', ['email' => 'nobody@fixture.test', 'password' => 'wrong'])->assertSessionHasErrors(['email' => 'These details do not match a login.']);
    $this->assertGuest();
});

it('pauses logins after five wrong passwords', function () {
    User::factory()->create(['email' => 'me@fixture.test', 'password' => 'a-long-password']);

    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => 'me@fixture.test', 'password' => 'wrong']);
    }

    $this->post('/login', ['email' => 'me@fixture.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('refuses a disabled login', function () {
    User::factory()->create(['email' => 'gone@fixture.test', 'password' => 'a-long-password', 'disabled_at' => now()]);

    $this->post('/login', ['email' => 'gone@fixture.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('mails a reset link only to existing logins, with the same answer either way', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'me@fixture.test']);

    $this->post('/forgot-password', ['email' => 'me@fixture.test'])->assertSessionHas('status');
    $this->post('/forgot-password', ['email' => 'nobody@fixture.test'])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class);
    Notification::assertSentTimes(ResetPassword::class, 1);
});

it('sets a new password with the link, which also erases an old MD5 hash', function () {
    $user = User::factory()->create(['email' => 'me@fixture.test', 'password' => null, 'legacy_password_md5' => md5('old')]);
    $token = Password::broker()->createToken($user);

    $this->get("/reset-password/{$token}?email=me@fixture.test")->assertOk()->assertSee('Choose a password');

    $this->post('/reset-password', ['token' => $token, 'email' => 'me@fixture.test', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'])
        ->assertRedirect('/login');

    expect(Hash::check('a-brand-new-password', (string) $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->legacy_password_md5)->toBeNull();

    // The link works once.
    $this->post('/reset-password', ['token' => $token, 'email' => 'me@fixture.test', 'password' => 'another-new-password', 'password_confirmation' => 'another-new-password'])
        ->assertSessionHasErrors('email');
});

it('wants a password of at least 10 characters', function () {
    $user = User::factory()->create(['email' => 'me@fixture.test']);
    $token = Password::broker()->createToken($user);

    $this->post('/reset-password', ['token' => $token, 'email' => 'me@fixture.test', 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors('password');
});
