#!/usr/bin/env php
<?php
declare(strict_types=1);

// Pretty-print JSON.  Reads from stdin, writes to stdout.
//   Usage:  php jsonpp.php < input.json > output.json

ini_set('serialize_precision', '-1');   // print floats exactly as written (e.g. 0.1, not 0.1000000000000000055)

$input = stream_get_contents(STDIN);

try {
    // Decode as objects (not assoc arrays) so that {} stays {} rather than becoming [].
    $data = json_decode($input, false, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, "Invalid JSON: " . $e->getMessage() . "\n");
    exit(1);
}

echo json_encode(
    $data,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
), "\n";
