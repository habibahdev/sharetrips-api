<?php

use App\Tests\Behat\ApiContext;
use App\Tests\Behat\DatabaseContext;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

$profile = new Profile('default')
    ->withSuite(
        new Suite('default')
            ->withPaths('%paths.base%/features')
            ->withContexts(
                ApiContext::class,
                DatabaseContext::class
            )
    );
return new Config()->withProfile($profile);
