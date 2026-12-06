<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;

function legacyUser(string $password = 'fixture2019'): User
{
    return User::factory()->create(['password' => null, 'legacy_password_md5' => md5($password)]);
}

it('lets an imported login in with the old password once, and moves it to bcrypt', function () {
    $user = legacyUser();

    expect(Auth::attempt(['email' => $user->email, 'password' => 'fixture2019']))->toBeTrue();

    $user->refresh();
    expect($user->legacy_password_md5)->toBeNull()
        ->and(Hash::isHashed((string) $user->password))->toBeTrue()
        ->and(Hash::check('fixture2019', (string) $user->password))->toBeTrue()
        ->and(str_starts_with((string) $user->password, '$2y$'))->toBeTrue();   // bcrypt

    // The next login goes through bcrypt like any other.
    Auth::logout();
    expect(Auth::attempt(['email' => $user->email, 'password' => 'fixture2019']))->toBeTrue();
});

it('changes nothing on a wrong password', function () {
    $user = legacyUser();

    expect(Auth::attempt(['email' => $user->email, 'password' => 'wrong']))->toBeFalse()
        ->and(Auth::attempt(['email' => $user->email, 'password' => '']))->toBeFalse();

    expect($user->fresh()->legacy_password_md5)->toBe(md5('fixture2019'))
        ->and($user->fresh()->password)->toBeNull();
});

it('accepts an MD5 hash stored in upper case (phpMyAdmin exports both)', function () {
    $user = User::factory()->create(['password' => null, 'legacy_password_md5' => strtoupper(md5('fixture2019'))]);

    expect(Auth::attempt(['email' => $user->email, 'password' => 'fixture2019']))->toBeTrue();
});

it('ignores the MD5 hash once a real password exists', function () {
    $user = User::factory()->create(['password' => 'a-new-long-password', 'legacy_password_md5' => md5('fixture2019')]);

    expect(Auth::attempt(['email' => $user->email, 'password' => 'fixture2019']))->toBeFalse()
        ->and(Auth::attempt(['email' => $user->email, 'password' => 'a-new-long-password']))->toBeTrue();
});

it('erases the MD5 hash when the password is reset', function () {
    $user = legacyUser();
    $user->forceFill(['password' => 'a-new-long-password'])->save();

    event(new PasswordReset($user));

    expect($user->fresh()->legacy_password_md5)->toBeNull();
});

it('never writes a password or hash into the audit log', function () {
    $user = legacyUser();
    Auth::attempt(['email' => $user->email, 'password' => 'fixture2019']);

    $logged = Activity::where('subject_type', User::class)->where('subject_id', $user->id)->get()->toJson();

    expect($logged)->not->toContain(md5('fixture2019'))
        ->not->toContain('legacy_password_md5')
        ->not->toContain('"password"');
});
