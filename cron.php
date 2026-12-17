<?php
/**
 * NexUse — the scheduled task entry point.
 *
 * Run this on a timer. It is the only part of NexUse that acts without somebody
 * clicking something: it chases due dates, marks overdue rentals, escalates the
 * ones that stay out, expires unanswered requests, queries stale listings and
 * recalculates trust scores.
 *
 * Windows (Task Scheduler), hourly:
 *     php C:\path\to\NexUse\cron.php
 *
 * Linux (crontab), hourly:
 *     0 * * * * /usr/bin/php /path/to/NexUse/cron.php >> /var/log/nexuse-cron.log 2>&1
 *
 * It refuses to run over HTTP: this file sits outside public/, so the web server
 * cannot reach it anyway, and the check is there in case somebody moves it.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs from the command line.\n");
}

require __DIR__ . '/bootstrap.php';

use App\Core\TaskRunner;

$started = microtime(true);
$result  = TaskRunner::run('schedule');
$seconds = round(microtime(true) - $started, 2);

echo '[' . date('Y-m-d H:i:s') . '] run #' . $result['run_id']
    . ' — ' . $result['actions'] . ' action' . ($result['actions'] === 1 ? '' : 's')
    . ' in ' . $seconds . "s\n";

foreach ($result['lines'] as $line) {
    echo '    · ' . $line . "\n";
}

if ($result['actions'] === 0) {
    echo "    · nothing was due\n";
}
