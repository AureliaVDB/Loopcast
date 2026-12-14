<?php

use App\Demo\DemoTools;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

it('registers the demo commands only on a local copy and in the tests', function () {
    expect(DemoTools::allowedIn('local'))->toBeTrue()
        ->and(DemoTools::allowedIn('testing'))->toBeTrue()
        ->and(DemoTools::allowedIn('production'))->toBeFalse()
        ->and(DemoTools::allowedIn('staging'))->toBeFalse();

    expect(array_keys(Artisan::all()))->toContain('demo:simulate', 'bank:demo-statement', 'support:send-test', 'automation:try-token');
});

it('lists every command in app/Demo, and keeps none of them among the real commands', function () {
    $inFolder = collect(File::files(app_path('Demo/Commands')))
        ->map(fn ($file) => 'App\\Demo\\Commands\\'.$file->getFilenameWithoutExtension())->sort()->values()->all();

    expect($inFolder)->toEqual(collect(DemoTools::COMMANDS)->sort()->values()->all());

    foreach (File::files(app_path('Console/Commands')) as $file) {
        expect($file->getContents())->not->toContain('demo:simulate')->not->toContain('support:send-test')
            ->not->toContain('bank:demo-statement')->not->toContain('automation:try-token');
    }
});
