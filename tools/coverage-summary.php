<?php

declare(strict_types=1);

/**
 * Write a GitHub Actions Markdown summary from PHPUnit's Clover coverage report.
 *
 * Usage: php tools/coverage-summary.php <clover.xml>
 */

$file = $argv[1] ?? '';

if ($file === '') {
    fwrite(STDERR, data: "Usage: php tools/coverage-summary.php <clover.xml>\n");
    exit(2);
}

require __DIR__ . '/clover.php';

$project = clover_project($file);
$metrics = $project->metrics;

$lines = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$methods = (int) $metrics['methods'];
$coveredMethods = (int) $metrics['coveredmethods'];
$classes = (int) $metrics['classes'];
$coveredClasses = 0;
$classMetrics = $project->xpath('package/file/class/metrics');

if ($classMetrics !== false && $classMetrics !== null) {
    foreach ($classMetrics as $classMetric) {
        $classMethods = (int) $classMetric['methods'];
        $classCoveredMethods = (int) $classMetric['coveredmethods'];

        if ($classMethods > 0 && $classCoveredMethods === $classMethods) {
            $coveredClasses++;
        }
    }
}
$linePercentage = covered_percentage($covered, $lines);
$methodPercentage = covered_percentage($coveredMethods, $methods);
$classPercentage = covered_percentage($coveredClasses, $classes);

echo "| Lines | Methods | Classes |\n";
echo "|---|---|---|\n";
echo sprintf(
    "| %.2f%% (%d/%d) | %.2f%% (%d/%d) | %.2f%% (%d/%d) |\n",
    $linePercentage,
    $covered,
    $lines,
    $methodPercentage,
    $coveredMethods,
    $methods,
    $classPercentage,
    $coveredClasses,
    $classes,
);
