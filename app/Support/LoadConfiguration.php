<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration as BaseLoadConfiguration;

/**
 * Keeps the Pathfinder catalogs in config/enums (races, classes, traits...) out of the
 * config repository. They are data files that the code requires by path; loading all of
 * them on every boot cost about 6 MB each time and exhausted the memory of the test suite.
 */
class LoadConfiguration extends BaseLoadConfiguration
{
    protected function getConfigurationFiles(Application $app)
    {
        return array_filter(
            parent::getConfigurationFiles($app),
            static fn (string $key): bool => ! str_starts_with($key, 'enums.'),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
