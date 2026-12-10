<?php

declare(strict_types=1);

/**
 * Reading PHPUnit's Clover coverage report, for the coverage tools (coverage-minimum.php,
 * coverage-summary.php).
 */

/**
 * The project of a Clover coverage report: its <project> element, whose <metrics> are those
 * of the whole project. Exits with status 2, saying so, when the file isn't a Clover report
 * with them.
 *
 * @param string $file the Clover report's path
 *
 * @return SimpleXMLElement its <project> element, which has <metrics>
 */
function clover_project(string $file): SimpleXMLElement
{
    $clover = is_file($file) ? simplexml_load_file($file) : false;
    $projects = $clover === false ? [] : $clover->xpath('/coverage/project[metrics]');

    if ($projects === null || $projects === false || $projects === []) {
        fwrite(STDERR, data: "{$file}: no Clover coverage report, or no metrics in it\n");
        exit(2);
    }

    return $projects[0];
}

/**
 * The share of a count covered, as a percentage: 100 when there is nothing to cover.
 *
 * @param int $covered how many are covered
 * @param int $total how many there are
 *
 * @return float the percentage covered, from 0 to 100
 */
function covered_percentage(int $covered, int $total): float
{
    return $total === 0 ? 100.0 : (100 * $covered) / $total;
}
