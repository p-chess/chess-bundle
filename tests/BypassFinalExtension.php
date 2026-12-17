<?php

namespace PChess\ChessBundle\Tests;

use DG\BypassFinals;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

final class BypassFinalExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        // only final needs bypassing: stripping readonly breaks PHPUnit's own readonly classes loaded later
        BypassFinals::enable(bypassReadOnly: false);
    }
}
