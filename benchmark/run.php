#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Exora benchmark: measures boot time and memory for a "hello world" request.
 *
 *   php benchmark/run.php [iterations]
 *
 * Targets from the roadmap:
 *   - hello world memory under 2 MB
 *   - framework boot under 5 ms
 */

require __DIR__ . '/../vendor/autoload.php';

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Core\Log\LogManager;

$iterations = (int) ($argv[1] ?? 200);
$iterations = max(1, $iterations);

$base = sys_get_temp_dir() . '/exora-bench-' . getmypid();
mkdir($base . '/config', 0775, true);
file_put_contents($base . '/config/app.php', "<?php return ['env' => 'production', 'debug' => false, 'name' => 'Exora'];");

$bootTimes = [];
$handleTimes = [];
$peakMemory = 0;
$sampleMemory = 0;

for ($i = 0; $i < $iterations; $i++) {
    Application::setInstance(null);
    gc_collect_cycles();
    $memoryBefore = memory_get_usage();

    $start = hrtime(true);
    $app = new Application($base);
    $app->instance('config', new Repository(['app' => ['env' => 'production', 'debug' => false, 'name' => 'Exora']]));
    $app->instance('log', new class ($app) extends LogManager {
        public function channel(?string $name = null): \Psr\Log\LoggerInterface
        {
            return new \Psr\Log\NullLogger();
        }
    });

    $router = new Router();
    $app->instance(Router::class, $router);
    $router->get('/', fn (): array => ['message' => 'Hello Exora']);
    $kernel = new HttpKernel($app, $router, new Handler(false));

    $bootTimes[] = (hrtime(true) - $start) / 1_000_000;

    $handleStart = hrtime(true);
    $response = $kernel->handle(Request::create('/', 'GET'));
    $handleTimes[] = (hrtime(true) - $handleStart) / 1_000_000;

    if ($response->getStatusCode() !== 200) {
        fwrite(STDERR, "Unexpected status {$response->getStatusCode()}\n");
        exit(1);
    }

    $used = memory_get_usage() - $memoryBefore;
    $sampleMemory = max($sampleMemory, $used);
    $peakMemory = max($peakMemory, memory_get_peak_usage(true));
}

$average = static fn (array $values): float => array_sum($values) / max(1, count($values));
$percentile = static function (array $values, float $p): float {
    sort($values);
    $index = (int) floor(($p / 100) * (count($values) - 1));

    return $values[$index] ?? 0.0;
};

$bootAvg = $average($bootTimes);
$bootP95 = $percentile($bootTimes, 95);
$handleAvg = $average($handleTimes);
$handleP95 = $percentile($handleTimes, 95);
$sampleMb = $sampleMemory / 1024 / 1024;
$peakMb = $peakMemory / 1024 / 1024;

printf("Exora benchmark (%d iterations, PHP %s, OPcache %s)\n", $iterations, PHP_VERSION, function_exists('opcache_get_status') && @opcache_get_status() !== false ? 'on' : 'off');
printf("  Boot (Application + Router + Kernel): avg %.3f ms, p95 %.3f ms\n", $bootAvg, $bootP95);
printf("  Handle GET / (hello world):            avg %.3f ms, p95 %.3f ms\n", $handleAvg, $handleP95);
printf("  Memory per request:                    %.3f MB (peak %.3f MB)\n", $sampleMb, $peakMb);

$failed = false;

if ($bootAvg > 5.0) {
    fwrite(STDERR, "FAIL: boot target is under 5 ms.\n");
    $failed = true;
}

if ($sampleMb > 2.0) {
    fwrite(STDERR, "FAIL: memory target is under 2 MB.\n");
    $failed = true;
}

// Clean up.
@unlink($base . '/config/app.php');
@rmdir($base . '/config');
@rmdir($base);

if ($failed) {
    exit(1);
}

echo "OK: benchmark targets met.\n";
