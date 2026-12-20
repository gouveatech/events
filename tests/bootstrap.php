<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$coreAutoload = getenv('GOUVEATECH_CORE_AUTOLOAD');
if ($coreAutoload !== false) {
    if (!is_file($coreAutoload)) {
        throw new RuntimeException('GOUVEATECH_CORE_AUTOLOAD does not point to an autoloader file.');
    }
    require_once $coreAutoload;
}
