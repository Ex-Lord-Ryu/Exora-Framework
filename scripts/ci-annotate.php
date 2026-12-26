<?php

// Turns failures in a JUnit report into GitHub annotations, so they can be read
// on the pull request without opening the log.
$report = $argv[1] ?? 'build/junit.xml';

if (!is_file($report) || ($xml = simplexml_load_file($report)) === false) {
    echo '::error::No test report: PHPUnit stopped before writing one.', PHP_EOL;

    exit;
}

foreach (array_slice($xml->xpath('//testcase[failure or error]') ?: [], 0, 10) as $case) {
    $message = (string) ($case->failure[0] ?? $case->error[0]);
    $message = str_replace(['%', "\r", "\n"], ['%25', '', '%0A'], substr($message, 0, 1500));

    echo '::error title=', $case['class'], '::', $case['name'], '%0A', $message, PHP_EOL;
}
