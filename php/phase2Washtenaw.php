<?php
declare(strict_types=1);

namespace CharlesRothDotNet\ImportTools;

use CharlesRothDotNet\Alfred\UrlChecker;
use DOMDocument;
use CharlesRothDotNet\Alfred\Str;
use DOMElement;

require "vendor/autoload.php";

if ($argv < 3) {
   fwrite(STDERR, "Usage: php phase3Washtenaw.php yyyy-mm-dd county#\n");
   exit();
}
//$text = FileUtils::loadFileNamedOnCommandLine($argv, 3, "Usage: php phase3Washtenaw.php yyyy-mm-dd county# filename.html");
$text = file_get_contents('php://stdin');
$electionDate = $argv[1];
$countyCode   = $argv[2];

$year = intval($electionDate);
#$electionsBaseUrl = "https://electionresults.ewashtenaw.org/electionreporting/nov$year";
$electionsBaseUrl = "https://electionresults.ewashtenaw.org/electionreporting/aug2026";

$doc = new DOMDocument();
@$doc->loadHTML($text);  // @ disables warnings

$tables = $doc->getElementsByTagName("table");
$table = $tables[2];     // 3rd table has real data, seems constant across years.  May need to make this smarter someday.
if (is_null($table))  $table = $tables[0];  // terrible hack, only for Washtenaw 2025

$trs = $table->getElementsByTagName("tr");
$ignoreThisRace = false;
$race = "";
$candidates = [];
$voteFor = 0;
$precinctPageText = "";

echo "#yyyy-mm-dd\tcounty#\ttitle\tvoteFor#\tcandidateName\tpartyLetter\t#votes\n";

foreach ($trs as $tr) {
   $tds = $tr->getElementsByTagName("td");
   $td0 = $tds[0];
   $bold = Str::contains($td0->getAttribute("class"), "bold");
   $text = trimHtml($td0->textContent);

   if (isTitleRow($td0)) {
      writeCandidates($candidates, $electionDate, $countyCode, $voteFor);  // write the previous races candidates, set up for new race.
      $race = $text;
      $ignoreThisRace = isIgnorableRace($race);
      $candidates = [];
      $voteFor = 0;
      $precinctPageText = $ignoreThisRace
         ? ""
         : getPrecinctDetailPage($tds[1], $electionsBaseUrl);  // From which we'll derive the party.
   }

   else if ($ignoreThisRace) continue;

   else if (! isIgnorableCandidate($text)) {
      $votes = $tds[4]->textContent;
      if (Str::contains($votes, "%"))  $votes = $tds[3]->textContent;  // before early voting column was added!
      $name  = trim(Str::replaceFirst($text, "(Write-In)", ""));
      $party = getCandidateParty($name, $precinctPageText);
      $candidates[] = ["race" => $race, "name" => $name, "votes" => $votes, "party" => $party];
      if ($bold) ++$voteFor;
   }
}
writeCandidates($candidates, $electionDate, $countyCode, $voteFor);


function getPrecinctDetailPage(\DOMElement $td1, string $partyBaseUrl): string {
   $anchors = $td1->getElementsByTagName("a");
   if (count($anchors) == 0)  return "";
   $href = trim($anchors[0]->getAttribute("href"));
   if (empty($href))          return "";
   $body = UrlChecker::getBodyFromUrl($partyBaseUrl . "/" . $href);
   sleep(2);  // There *might* be some rate-limiting going on...
   $count = strlen($body);
   fwrite (STDERR, "Fetching $partyBaseUrl/$href  $count\n");
   return $body;
}

function getCandidateParty(string $name, string $body): string {
   $pos = Str::indexOf($body, $name);
   if ($pos < 0)  return "N";
   $party = Str::substringBetween($body, $name . "<br>(", ")");
   return substr($party . "N", 0, 1);
}

function writeCandidates(array $candidates, string $electionDate, string $countyNum, int $voteFor): void {
   foreach ($candidates as $candidate) {
      echo "$electionDate\t$countyNum\t{$candidate['race']}\t$voteFor\t{$candidate['name']}\t{$candidate['party']}\t{$candidate['votes']}\n";
   }
}

function isTitleRow(\DOMElement $td0): bool {
   $class = $td0->getAttribute("class");
   return Str::contains($class, "headertr");
}

function isIgnorableCandidate(string $candidate): bool {
   $candidate = strtolower($candidate);
   if (empty($candidate)) return true;
   static $ignoreCandidates = ["candidate", "total votes", "unresolved", "rejected", "unassigned"];
   foreach ($ignoreCandidates as $ignore) {
      if (Str::startsWith($candidate, $ignore)) return true;
   }
   return false;
}

function isIgnorableRace(string $title): bool {
   static $ignorableRaces = [
      "straight party", "president/vice", "vice president", "us senator", "united states", "representative in", "rep in",
      "governor", "secretary of state", "attorney general",
      "state senator", "state representative",
      "member of the state board", "regent", "trustee of michigan state", "trustees michigan state",
      "michigan state university",
      "governor of wayne state", "governors wayne state",
      "proposal", "proposition", "amendment", "millage", "question",
      "judge", "justice", "ordinance", "ordianance", "advisory", "suppression"
   ];
   static $ignorableExactMatch = ["library board director"];  // usually an error in the PDF listing!!

   $title = strtolower(trim($title));
   foreach ($ignorableRaces as $ignorableRace) {
      if (Str::contains($title, $ignorableRace)) return true;
   }
   $title = trim(Str::substringBefore($title, "("));
   foreach ($ignorableExactMatch as $ignorableExact) {
      if ($title == $ignorableExact) return true;
   }
   return false;
}

function trimHtml(string $text): string {
   return trim ($text, " \302\240");
}
