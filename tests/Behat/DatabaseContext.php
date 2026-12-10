<?php

namespace App\Tests\Behat;

use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\AfterScenarioScope;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeSuite;
use Symfony\Component\Process\Process;

final class DatabaseContext implements Context
{
    private const READ_ONLY_TAG = 'lecture';

    #[BeforeSuite]
    public static function resetBeforeSuite(): void
    {
        self::resetDatabase();
    }

    #[AfterScenario]
    public function resetAfterScenario(AfterScenarioScope $scope): void
    {
        if ($scope->getFeature()->hasTag(self::READ_ONLY_TAG) || $scope->getScenario()->hasTag(self::READ_ONLY_TAG)) {
            return;
        }

        self::resetDatabase();
    }

    private static function resetDatabase(): void
    {
        $process = new Process(
            [PHP_BINARY, 'bin/console', 'doctrine:fixtures:load', '--env=test', '--no-interaction'],
            dirname(__DIR__, 2),
        );
        $process->setTimeout(180);
        $process->mustRun();
    }
}
