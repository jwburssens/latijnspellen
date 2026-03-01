<?php

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST') {
    http_response_code(405);
    echo '<h1>Method Not Allowed</h1><p>Use the admin form to submit data.</p>';
    exit;
}

$accessKeyword = trim((string)($_POST['access_keyword'] ?? ''));
$requiredKeyword = 'LATIJN-ADMIN';

if ($accessKeyword === '' || !hash_equals($requiredKeyword, $accessKeyword)) {
    http_response_code(403);
    echo '<h1>Forbidden</h1><p>Incorrect access keyword. Data was not saved.</p>';
    exit;
}

$school = trim((string)($_POST['school'] ?? ''));
$year = trim((string)($_POST['year'] ?? ''));
$chapter = trim((string)($_POST['chapter'] ?? ''));
$section = trim((string)($_POST['section'] ?? ''));

if ($school === '' || $year === '' || $chapter === '' || $section === '') {
    http_response_code(400);
    echo '<h1>Missing required fields</h1><p>school, year, chapter, and section are required.</p>';
    exit;
}

$latinRows = $_POST['latin'] ?? [];
$genderRows = $_POST['gender'] ?? [];
$genitivumRows = $_POST['genitivum'] ?? [];
$vervoegingRows = $_POST['vervoeging'] ?? [];
$translationRows = $_POST['translation'] ?? [];
$translation2Rows = $_POST['translation2'] ?? [];
$extraInfoRows = $_POST['extra_info'] ?? [];

if (!is_array($latinRows) || !is_array($translationRows)) {
    http_response_code(400);
    echo '<h1>Invalid form data</h1><p>Word rows are missing or invalid.</p>';
    exit;
}

$maxRows = max(
    count($latinRows),
    count($genderRows),
    count($genitivumRows),
    count($vervoegingRows),
    count($translationRows),
    count($translation2Rows),
    count($extraInfoRows)
);

$entries = [];
$sectionWordKeys = [];

for ($index = 0; $index < $maxRows; $index++) {
    $latin = trim((string)($latinRows[$index] ?? ''));
    $gender = trim((string)($genderRows[$index] ?? ''));
    $genitivum = trim((string)($genitivumRows[$index] ?? ''));
    $vervoeging = trim((string)($vervoegingRows[$index] ?? ''));
    $translation = trim((string)($translationRows[$index] ?? ''));
    $translation2 = trim((string)($translation2Rows[$index] ?? ''));
    $extraInfo = trim((string)($extraInfoRows[$index] ?? ''));

    $lineNumber = $index + 1;

    $rowHasAnyData =
        $latin !== '' ||
        $gender !== '' ||
        $genitivum !== '' ||
        $vervoeging !== '' ||
        $translation !== '' ||
        $translation2 !== '' ||
        $extraInfo !== '';

    if (!$rowHasAnyData) {
        continue;
    }

    if ($latin === '') {
        http_response_code(400);
        echo '<h1>Invalid row</h1><p>Row ' . htmlspecialchars((string)$lineNumber, ENT_QUOTES, 'UTF-8') . ': latin is required.</p>';
        exit;
    }

    if ($translation === '') {
        http_response_code(400);
        echo '<h1>Invalid row</h1><p>Row ' . htmlspecialchars((string)$lineNumber, ENT_QUOTES, 'UTF-8') . ': vertaling is required when latin is filled.</p>';
        exit;
    }

    if ($translation2 !== '' && $translation === '') {
        http_response_code(400);
        echo '<h1>Invalid row</h1><p>Row ' . htmlspecialchars((string)$lineNumber, ENT_QUOTES, 'UTF-8') . ': vertaling2 requires vertaling.</p>';
        exit;
    }

    $entries[$latin] = [
        'geslacht' => $gender,
        'genitivum' => $genitivum,
        'vervoeging' => $vervoeging,
        'vertaling' => $translation,
        'vertaling2' => $translation2,
        'extra_info' => $extraInfo,
        'nl' => $translation,
        'gender' => $gender,
    ];

    $sectionWordKeys[] = $latin;
}

if ($entries === []) {
    http_response_code(400);
    echo '<h1>No valid entries</h1><p>Add at least one valid word row.</p>';
    exit;
}

$sectionWordKeys = array_values(array_unique($sectionWordKeys));

$wordsFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'words.json';
$sectionsFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sections.json';

if (!file_exists($wordsFile)) {
    $created = file_put_contents($wordsFile, "{}\n", LOCK_EX);
    if ($created === false) {
        http_response_code(500);
        echo '<h1>Data file missing</h1><p>Could not create data/words.json.</p>';
        exit;
    }
}

if (!file_exists($sectionsFile)) {
    $created = file_put_contents($sectionsFile, "{\"version\":1,\"updated_at\":\"\",\"schools\":{}}\n", LOCK_EX);
    if ($created === false) {
        http_response_code(500);
        echo '<h1>Data file missing</h1><p>Could not create data/sections.json.</p>';
        exit;
    }
}

$wordsRaw = file_get_contents($wordsFile);
if ($wordsRaw === false) {
    http_response_code(500);
    echo '<h1>Read error</h1><p>Could not read data/words.json.</p>';
    exit;
}

$sectionsRaw = file_get_contents($sectionsFile);
if ($sectionsRaw === false) {
    http_response_code(500);
    echo '<h1>Read error</h1><p>Could not read data/sections.json.</p>';
    exit;
}

$wordsRaw = trim($wordsRaw);
$sectionsRaw = trim($sectionsRaw);

if ($wordsRaw === '') {
    $wordsRaw = '{}';
}
if ($sectionsRaw === '') {
    $sectionsRaw = '{"version":1,"updated_at":"","schools":{}}';
}

$wordsData = json_decode($wordsRaw, true);
$sectionsData = json_decode($sectionsRaw, true);

if (!is_array($wordsData)) {
    http_response_code(500);
    echo '<h1>JSON error</h1><p>data/words.json is invalid JSON.</p>';
    exit;
}
if (!is_array($sectionsData)) {
    http_response_code(500);
    echo '<h1>JSON error</h1><p>data/sections.json is invalid JSON.</p>';
    exit;
}

foreach ($entries as $latin => $entry) {
    $wordsData[$latin] = $entry;
}

if ($wordsData !== []) {
    ksort($wordsData, SORT_NATURAL | SORT_FLAG_CASE);
}

if (!isset($sectionsData['version']) || !is_int($sectionsData['version'])) {
    $sectionsData['version'] = 1;
}
if (!isset($sectionsData['updated_at']) || !is_string($sectionsData['updated_at'])) {
    $sectionsData['updated_at'] = '';
}
if (!isset($sectionsData['schools']) || !is_array($sectionsData['schools'])) {
    $sectionsData['schools'] = [];
}

if (!isset($sectionsData['schools'][$school]) || !is_array($sectionsData['schools'][$school])) {
    $sectionsData['schools'][$school] = [];
}
if (!isset($sectionsData['schools'][$school][$year]) || !is_array($sectionsData['schools'][$school][$year])) {
    $sectionsData['schools'][$school][$year] = [];
}
if (!isset($sectionsData['schools'][$school][$year][$chapter]) || !is_array($sectionsData['schools'][$school][$year][$chapter])) {
    $sectionsData['schools'][$school][$year][$chapter] = [];
}

$sectionsData['schools'][$school][$year][$chapter][$section] = $sectionWordKeys;
$sectionsData['updated_at'] = date('Y-m-d');

$encodedWords = json_encode($wordsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
$encodedSections = json_encode($sectionsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

if ($encodedWords === false || $encodedSections === false) {
    http_response_code(500);
    echo '<h1>JSON encode error</h1><p>Could not encode updated data.</p>';
    exit;
}

$wordsWrite = file_put_contents($wordsFile, $encodedWords . PHP_EOL, LOCK_EX);
$sectionsWrite = file_put_contents($sectionsFile, $encodedSections . PHP_EOL, LOCK_EX);

if ($wordsWrite === false || $sectionsWrite === false) {
    http_response_code(500);
    echo '<h1>Write error</h1><p>Could not write one or more data files.</p>';
    exit;
}

$schoolSafe = htmlspecialchars($school, ENT_QUOTES, 'UTF-8');
$yearSafe = htmlspecialchars($year, ENT_QUOTES, 'UTF-8');
$chapterSafe = htmlspecialchars($chapter, ENT_QUOTES, 'UTF-8');
$sectionSafe = htmlspecialchars($section, ENT_QUOTES, 'UTF-8');
$countSafe = htmlspecialchars((string)count($sectionWordKeys), ENT_QUOTES, 'UTF-8');

echo '<h1>Data saved</h1>';
echo '<p>Saved <strong>' . $countSafe . '</strong> words for <strong>' . $schoolSafe . '</strong> / <strong>' . $yearSafe . '</strong> / <strong>' . $chapterSafe . '</strong> / <strong>' . $sectionSafe . '</strong>.</p>';
echo '<p>Updated <strong>data/words.json</strong> and <strong>data/sections.json</strong>.</p>';
echo '<p><a href="insert_words.html">Add more data</a></p>';
