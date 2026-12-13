<?php

declare(strict_types=1);

/**
 * HSLU: Run a single cron job immediately, like "Run" in Administration > Cron Jobs.
 *
 * Usage (from the ILIAS root, as the web server user):
 *   php hslu/run-cron-job.php <user> <client_id> <job_id>
 *
 * Example:
 *   sudo -u elearning php hslu/run-cron-job.php root hslu crevento_daily_import
 *   (plugin jobs: plain job_id or pl__<PluginName>__<job_id>, e.g. pl__EventoImport__crevento_daily_import)
 *
 * Same rules as the web UI: the job must be active and manually executable,
 * and it is skipped if it is still flagged as running.
 */

chdir(__DIR__ . '/..');

require_once './vendor/composer/vendor/autoload.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php {$argv[0]} <user> <client_id> <job_id>\n");
    exit(2);
}

[, $user, $client_id, $job_id] = $argv;

$cron = new ilCronStartUp($client_id, $user);

try {
    $cron->authenticate();

    global $DIC;

    // Plugin jobs must be addressed as pl__<PluginName>__<job_id> (as the web UI does).
    // Accept the plain job_id too and add the prefix if cron_job lists it as a plugin job.
    if (!str_starts_with($job_id, 'pl__')) {
        $db = $DIC->database();
        $res = $db->queryF(
            'SELECT component FROM cron_job WHERE job_id = %s AND class = %s',
            [ilDBConstants::T_TEXT, ilDBConstants::T_TEXT],
            [$job_id, 'Plugins']
        );
        if ($row = $db->fetchAssoc($res)) {
            $job_id = 'pl__' . $row['component'] . '__' . $job_id;
            echo "Plugin job, using ID '$job_id'\n";
        }
    }

    $ran = $DIC->cron()->manager()->runJobManual($job_id, $DIC->user());

    if ($ran) {
        echo "Job '$job_id' ran. Check its status in Administration > Cron Jobs or in the ILIAS log.\n";
        exit(0);
    }

    fwrite(STDERR, "Job '$job_id' did not run: unknown, inactive, not manually executable, or still flagged as running. See the ILIAS log.\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
} finally {
    $cron->logout();
}
