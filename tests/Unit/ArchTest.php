<?php

declare(strict_types=1);

arch()->preset()->php();

// The preset limits controllers to resource methods; the rest of its controller rules are re-applied below.
arch()->preset()->laravel()->ignoring('App\Http\Controllers');

arch('controller suffix')
    ->expect('App\Http\Controllers')
    ->classes()
    ->toHaveSuffix('Controller');

arch('debug and env helpers in controllers')
    ->expect('App\Http\Controllers')
    ->not->toUse(['dd', 'ddd', 'dump', 'env', 'exit', 'ray']);

arch()->preset()->security()->ignoring('assert');

arch()
    ->expect('App')
    ->toUseStrictTypes();

arch()
    ->expect('App')
    ->toUseStrictEquality();

// `final` is enforced by Pint's final_class fixer: nunomaduro/mock-final-classes strips it at test time, so arch() cannot check it.

arch('sleep')
    ->expect([
        'sleep',
        'usleep',
    ])->not->toBeUsed();

arch('controllers')
    ->expect('App\Http\Controllers')
    ->not->toBeUsed();
