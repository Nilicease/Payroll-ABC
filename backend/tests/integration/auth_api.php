<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveApiEnvironment.php';
require_once __DIR__ . '/AuthApiCases.php';

$environment = new LiveApiEnvironment(dirname(__DIR__, 2));
(new AuthApiCases($environment))->run();
