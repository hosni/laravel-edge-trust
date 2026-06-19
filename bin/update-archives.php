#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hosni\EdgeTrust\Console\UpdateArchivesCommand;
use Symfony\Component\Console\Application;

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

$application = new Application('EdgeTrust Archive Updater', '0.1.0');
$application->addCommand(new UpdateArchivesCommand($root));
$application->setDefaultCommand('edge-trust:update-archives', true);
$application->run();
