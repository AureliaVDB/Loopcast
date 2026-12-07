<?php

use App\Services\Backup\Backups;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['loopcast.backup.password' => 'test-only-backup-password-0123', 'loopcast.backup.verify_database' => 'backup_verify_test']);
    Storage::fake('backups');
    Storage::fake('s3');
    Storage::fake('local');
    Storage::disk('s3')->put('videos/1/lesson-one.mp4', 'fake video bytes');
    Storage::disk('local')->put('invoices/2026/2026-0284.pdf', '%PDF fake');
    Storage::disk('local')->put('livewire-tmp/half-upload.mp4', 'skipped');
});

it('makes one encrypted zip with the database, the files and a manifest, and proves it restores', function () {
    $this->artisan('backup:run')->assertSuccessful()->expectsOutputToContain('2 files');

    $name = Backups::all()->sole();
    $path = Storage::disk('backups')->path($name);

    // Without the password nothing can be read.
    $zip = new ZipArchive;
    $zip->open($path);
    expect($zip->getFromName('manifest.json'))->toBeFalse()
        ->and($zip->statName('database.dump')['encryption_method'])->toBe(ZipArchive::EM_AES_256)
        ->and($zip->locateName('files/local/livewire-tmp/half-upload.mp4'))->toBeFalse();
    $zip->setPassword('test-only-backup-password-0123');
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    expect($manifest['files'])->toBe(2)->and($manifest['database']['tables'])->toHaveKey('invoices');
    $zip->close();

    $this->artisan('backup:verify')->assertSuccessful()->expectsOutputToContain('restores completely');
});

it('refuses to back up without a password, and fails the check with the wrong one', function () {
    config(['loopcast.backup.password' => '']);
    $this->artisan('backup:run')->assertFailed()->expectsOutputToContain('BACKUP_PASSWORD is not set');

    config(['loopcast.backup.password' => 'test-only-backup-password-0123']);
    $this->artisan('backup:run')->assertSuccessful();
    config(['loopcast.backup.password' => 'another-password-that-is-wrong']);
    $this->artisan('backup:verify')->assertFailed()->expectsOutputToContain('wrong BACKUP_PASSWORD');
});

it('keeps 7 daily, 4 weekly and 12 monthly backups', function () {
    $now = Carbon::parse('2026-12-07 03:00');
    $names = [];
    foreach (range(0, 400) as $daysAgo) {
        foreach (['020000', '140000'] as $time) {   // two backups a day
            $names[] = 'loopcast-backup-'.$now->copy()->subDays($daysAgo)->format('Y-m-d').'-'.$time.'.zip';
        }
    }

    $kept = array_values(array_diff($names, Backups::toDelete($names, $now)));
    $days = collect($kept)->map(fn (string $n) => substr($n, 16, 10))->unique();

    expect($kept)->toContain('loopcast-backup-2026-12-07-140000.zip')       // the newest
        ->not->toContain('loopcast-backup-2026-12-07-020000.zip')            // one per day
        ->and($days->filter(fn (string $d) => $d >= '2026-11-30')->count())->toBe(8)
        ->and($days->filter(fn (string $d) => $d < '2025-12-06'))->toBeEmpty()
        ->and(count($kept))->toBeLessThanOrEqual(7 + 1 + 4 + 13);
});

it('asks before restoring, and changes nothing when the answer is no', function () {
    $this->artisan('backup:run')->assertSuccessful();
    $name = Backups::all()->sole();

    $this->artisan('backup:restore')
        ->expectsOutputToContain($name)
        ->expectsConfirmation('Replace the current database and files with this backup? Everything since the backup is lost.', 'no')
        ->assertFailed();

    config(['loopcast.backup.password' => 'another-password-that-is-wrong']);
    $this->artisan('backup:restore', ['--force' => true])->assertFailed()->expectsOutputToContain('wrong BACKUP_PASSWORD');
});
