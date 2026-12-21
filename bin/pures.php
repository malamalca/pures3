#!/usr/bin/php -q
<?php
// Check platform requirements
require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\CommandRunner;

// Build the runner with an application and root executable name.
$runner = new CommandRunner();
try {
    $runner->run($argv);
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
// Zavrnjen vhod ne sme biti videti kot uspeh (izhodna koda 0).
exit(\App\Core\Command::exitCode());
