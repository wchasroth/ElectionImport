#!/usr/bin/env php
<?php
declare(strict_types=1);

//---mivoter phase3 parsing, JSON -> TSV.  (PHP 8.2 port of phase03ParseJson.py)
//
//   Usage:  php phase03ParseJson.php <countyID>  < input.json  > output.tsv
//
//   Requires the mbstring extension (php-mbstring).
//------------------------------------------------

/** Render a decoded JSON value the way Python's f"{value}" would. */
function pystr(mixed $v): string
{
    if ($v === null)  return 'None';
    if ($v === true)  return 'True';
    if ($v === false) return 'False';
    if (is_float($v)) {
        // Python always shows a decimal point for floats (5.0, not 5).
        $s = (string)$v;
        return (is_finite($v) && !preg_match('/[.eE]/', $s)) ? $s . '.0' : $s;
    }
    if (is_array($v)) return json_encode($v);
    return (string)$v;
}

function party_to_p(?string $party): string
{
    if ($party === null || $party === '') {
        return '?';
    }
    $key = mb_strtolower(mb_substr($party, 0, 5));
    $pmap = [
        'democ' => 'D',
        'green' => 'G',
        'liber' => 'L',
        'natur' => 'A',
        'no pa' => 'N',
        'nonpa' => 'N',
        'repub' => 'R',
        'u.s. ' => 'T',
        'u. s.' => 'T',
        'worki' => 'C',
        'write' => 'W',
        'propo' => '',
    ];
    if (!array_key_exists($key, $pmap)) {
        // Python version raises KeyError here; fail the same way.
        fwrite(STDERR, "Unknown political party: '$party' (key '$key')\n");
        exit(1);
    }
    return $pmap[$key];
}

/** Quote a field like pandas' to_csv (QUOTE_MINIMAL, tab separator). */
function tsv_field(string $s): string
{
    if (strpbrk($s, "\t\"\r\n") !== false) {
        return '"' . str_replace('"', '""', $s) . '"';
    }
    return $s;
}

function phase3(string $json_text, string $countyID): void
{
    try {
        $json_data = json_decode($json_text, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        fwrite(STDERR, "Invalid JSON input: " . $e->getMessage() . "\n");
        exit(1);
    }

    // Create TSV with these columns:
    // yyyy-mm-dd   county#   title   voteFor#   candidateName   partyLetter   #votes
    $rows = [];
    $date = pystr($json_data['electionDate']);

    // For each office or issue...
    foreach ($json_data['results']['ballotItems'] as $Election) {
        $office   = pystr($Election['name']);
        $vote_for = pystr($Election['voteFor']);

        $pctinfo = '';
        if (count($Election['ballotOptions']) > 0) {
            $pctResults = $Election['ballotOptions'][0]['precinctResults'];
            if (count($pctResults) > 0) {
                $pctinfo = (string)$pctResults[0]['name'];
            }
        }

        $commaPos = strpos($pctinfo, ',');
        if ($commaPos !== false && $commaPos > 0) {
            $pctinfo = substr($pctinfo, 0, $commaPos);
        }
        $office = $office . ' {' . $pctinfo . '}';

        // For each candidate or choice...
        foreach ($Election['ballotOptions'] as $option) {
            $rows[] = [
                $date,
                $countyID,
                $office,
                $vote_for,
                pystr($option['name']),
                party_to_p($option['politicalParty']),
                pystr($option['voteCount']),
            ];
        }
    }

    if (count($rows) === 0) {
        echo "\n";   // pandas writes a bare newline for an empty DataFrame
        return;
    }

    $out = fopen('php://stdout', 'w');
    fwrite($out, implode("\t", ['date', 'county', 'office', 'votefor', 'candidate', 'party', 'votes']) . "\n");
    foreach ($rows as $row) {
        fwrite($out, implode("\t", array_map('tsv_field', $row)) . "\n");
    }
    fclose($out);
}

// ---- main ----
if ($argc < 2) {
    fwrite(STDERR, "usage: {$argv[0]} county\n  county  County ID number\n");
    exit(2);
}

$json_text = stream_get_contents(STDIN);
phase3($json_text, $argv[1]);
