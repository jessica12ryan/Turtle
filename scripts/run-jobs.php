#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Run scheduled Turtle maintenance jobs.
 *
 * Usage:
 *   php scripts/run-jobs.php --once
 *   php scripts/run-jobs.php --loop [--interval=60]
 */

$root = dirname(__DIR__);
require $root . '/www/autoload.php';
require $root . '/www/functions.php';

loadEnvFile($root . '/.env');
\App\Core\Logger::apply();

$argv = $_SERVER['argv'] ?? [];
$once = in_array('--once', $argv, true);
$loop = in_array('--loop', $argv, true) || !$once;
$interval = 60;
foreach ($argv as $arg) {
    if (is_string($arg) && str_starts_with($arg, '--interval=')) {
        $interval = max(5, (int) substr($arg, strlen('--interval=')));
    }
}

$run = static function (): void {
    try {
        \App\Core\ScheduledJobs::runDue(false);
    } catch (\Throwable $e) {
        \App\Core\Logger::error('Scheduled jobs runner failed: ' . $e->getMessage());
        fwrite(STDERR, '[turtle-jobs] ' . $e->getMessage() . "\n");
    }
};

if ($once || !$loop) {
    $run();
    exit(0);
}

while (true) {
    $run();
    sleep($interval);
}
