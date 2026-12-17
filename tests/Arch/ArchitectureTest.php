<?php

declare(strict_types=1);

/*
 * The README says the extraction core is plain PHP: validators, schemas, the
 * cascade and the Claude client, with no framework. This keeps it true.
 * Configuration, paths and storage are wired in AppServiceProvider.
 */
arch('the extraction core does not depend on Laravel')
    ->expect('App\Extraction')
    ->not->toUse(['Illuminate', 'App\Demo', 'App\Eval', 'App\Http', 'App\Jobs', 'App\Models'])
    ->not->toUse(['config', 'app', 'resolve', 'resource_path', 'base_path', 'storage_path', 'env', 'now', 'cache', 'logger']);

arch('the eval does not depend on the web demo')
    ->expect('App\Eval')
    ->not->toUse(['App\Http', 'App\Jobs']);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('strict types everywhere')
    ->expect('App')
    ->toUseStrictTypes();
