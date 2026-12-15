<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Craft;
use Yii;

/**
 * Counts the SQL statements a callback runs, using Yii's DB profiling.
 */
class QueryCounter
{
    private static array $report = [];

    public static function count(Closure $callback): int
    {
        $logger = Yii::getLogger();
        $db = Craft::$app->getDb();
        $previous = [$logger->flushInterval, $db->enableLogging, $db->enableProfiling];

        $logger->flushInterval = 0;
        $db->enableLogging = true;
        $db->enableProfiling = true;
        $offset = count($logger->getProfiling());

        try {
            $callback();
            $profiles = array_slice($logger->getProfiling(), $offset);
        } finally {
            [$logger->flushInterval, $db->enableLogging, $db->enableProfiling] = $previous;
        }

        return count(array_filter($profiles, fn(array $profile) => preg_match('/^\s*(SELECT|INSERT|UPDATE|DELETE|REPLACE)\b/i', (string)$profile['info'])));
    }

    /**
     * Records a measurement for the performance report written after the suite.
     */
    public static function record(string $scenario, array $counts): void
    {
        self::$report[$scenario] = $counts;
        $path = dirname(__DIR__, 2) . '/.cache/verbb-tests/performance.json';
        @file_put_contents($path, json_encode(self::$report, JSON_PRETTY_PRINT));
    }
}
