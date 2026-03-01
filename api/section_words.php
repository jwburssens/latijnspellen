<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$sectionsPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sections.json';
$wordsPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'words.json';

function json_error(string $message, int $statusCode = 400): void
{
    http_response_code($statusCode);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_file(string $filePath, string $label): array
{
    if (!file_exists($filePath)) {
        json_error($label . ' not found.', 500);
    }

    $raw = file_get_contents($filePath);
    if ($raw === false) {
        json_error('Could not read ' . $label . '.', 500);
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        json_error($label . ' is not valid JSON.', 500);
    }

    return $decoded;
}

function request_value(string $key): string
{
    $value = $_POST[$key] ?? $_GET[$key] ?? '';
    return trim((string)$value);
}

function require_selection(array $schools): array
{
    $school = request_value('school');
    $year = request_value('year');
    $chapter = request_value('chapter');
    $section = request_value('section');

    if ($school === '' || $year === '' || $chapter === '' || $section === '') {
        json_error('school, year, chapter, and section are required.');
    }

    if (!isset($schools[$school]) || !is_array($schools[$school])) {
        json_error('School not found.');
    }
    if (!isset($schools[$school][$year]) || !is_array($schools[$school][$year])) {
        json_error('Year not found.');
    }
    if (!isset($schools[$school][$year][$chapter]) || !is_array($schools[$school][$year][$chapter])) {
        json_error('Chapter not found.');
    }
    if (!isset($schools[$school][$year][$chapter][$section]) || !is_array($schools[$school][$year][$chapter][$section])) {
        json_error('Section not found.');
    }

    return [
        'school' => $school,
        'year' => $year,
        'chapter' => $chapter,
        'section' => $section,
    ];
}

function ensure_highscore_path(array &$sectionsData, string $game, array $selection): void
{
    if (!isset($sectionsData['highscores']) || !is_array($sectionsData['highscores'])) {
        $sectionsData['highscores'] = [];
    }
    if (!isset($sectionsData['highscores'][$game]) || !is_array($sectionsData['highscores'][$game])) {
        $sectionsData['highscores'][$game] = [];
    }

    $school = $selection['school'];
    $year = $selection['year'];
    $chapter = $selection['chapter'];
    $section = $selection['section'];

    if (!isset($sectionsData['highscores'][$game][$school]) || !is_array($sectionsData['highscores'][$game][$school])) {
        $sectionsData['highscores'][$game][$school] = [];
    }
    if (!isset($sectionsData['highscores'][$game][$school][$year]) || !is_array($sectionsData['highscores'][$game][$school][$year])) {
        $sectionsData['highscores'][$game][$school][$year] = [];
    }
    if (!isset($sectionsData['highscores'][$game][$school][$year][$chapter]) || !is_array($sectionsData['highscores'][$game][$school][$year][$chapter])) {
        $sectionsData['highscores'][$game][$school][$year][$chapter] = [];
    }
    if (!isset($sectionsData['highscores'][$game][$school][$year][$chapter][$section]) || !is_array($sectionsData['highscores'][$game][$school][$year][$chapter][$section])) {
        $sectionsData['highscores'][$game][$school][$year][$chapter][$section] = [];
    }
}

function get_highscores(array $sectionsData, string $game, array $selection): array
{
    return $sectionsData['highscores'][$game][$selection['school']][$selection['year']][$selection['chapter']][$selection['section']] ?? [];
}

function write_sections_json(string $sectionsPath, array $sectionsData): void
{
    $sectionsData['updated_at'] = date('Y-m-d');

    $encoded = json_encode($sectionsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        json_error('Could not encode sections.json.', 500);
    }

    $written = file_put_contents($sectionsPath, $encoded . PHP_EOL, LOCK_EX);
    if ($written === false) {
        json_error('Could not write sections.json.', 500);
    }
}

$sectionsData = read_json_file($sectionsPath, 'sections.json');
$wordsData = read_json_file($wordsPath, 'words.json');

$schools = $sectionsData['schools'] ?? null;
if (!is_array($schools)) {
    json_error('sections.json is missing a valid schools object.', 500);
}

$action = request_value('action');
if ($action === '') {
    $action = 'structure';
}

if ($action === 'structure') {
    echo json_encode([
        'ok' => true,
        'updated_at' => $sectionsData['updated_at'] ?? null,
        'version' => $sectionsData['version'] ?? null,
        'schools' => $schools,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'section') {
    $selection = require_selection($schools);
    $wordKeys = $schools[$selection['school']][$selection['year']][$selection['chapter']][$selection['section']];

    $resultWords = [];
    $missingWords = [];

    foreach ($wordKeys as $wordKey) {
        if (!is_string($wordKey) || trim($wordKey) === '') {
            continue;
        }

        $key = trim($wordKey);
        $attributes = $wordsData[$key] ?? null;

        if (!is_array($attributes)) {
            $missingWords[] = $key;
            $resultWords[] = [
                'latin' => $key,
                'found' => false,
                'attributes' => null,
            ];
            continue;
        }

        $resultWords[] = [
            'latin' => $key,
            'found' => true,
            'attributes' => [
                'nl' => (string)($attributes['nl'] ?? ''),
                'genitivum' => (string)($attributes['genitivum'] ?? ''),
                'geslacht' => (string)($attributes['geslacht'] ?? ''),
            ],
        ];
    }

    echo json_encode([
        'ok' => true,
        'selection' => $selection,
        'count' => count($resultWords),
        'missing_words' => $missingWords,
        'words' => $resultWords,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'highscores_get') {
    $game = request_value('game');
    if ($game === '') {
        json_error('game is required for highscores_get.');
    }

    $selection = require_selection($schools);
    $scores = get_highscores($sectionsData, $game, $selection);

    echo json_encode([
        'ok' => true,
        'game' => $game,
        'selection' => $selection,
        'scores' => array_values($scores),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'highscores_add') {
    $game = request_value('game');
    $name = request_value('name');
    $scoreRaw = request_value('score');

    if ($game === '' || $name === '' || $scoreRaw === '') {
        json_error('game, name, and score are required for highscores_add.');
    }

    if (!is_numeric($scoreRaw)) {
        json_error('score must be numeric for highscores_add.');
    }

    $selection = require_selection($schools);
    $score = (int)$scoreRaw;
    if ($score < 0) {
        $score = 0;
    }

    $cleanName = mb_substr($name, 0, 32);

    ensure_highscore_path($sectionsData, $game, $selection);

    $school = $selection['school'];
    $year = $selection['year'];
    $chapter = $selection['chapter'];
    $section = $selection['section'];

    $scores = $sectionsData['highscores'][$game][$school][$year][$chapter][$section];

    $scores[] = [
        'name' => $cleanName,
        'score' => $score,
        'created_at' => date('Y-m-d H:i:s'),
    ];

    usort(
        $scores,
        static function (array $left, array $right): int {
            $leftScore = (int)($left['score'] ?? 0);
            $rightScore = (int)($right['score'] ?? 0);

            if ($leftScore === $rightScore) {
                $leftTime = (string)($left['created_at'] ?? '');
                $rightTime = (string)($right['created_at'] ?? '');
                return strcmp($leftTime, $rightTime);
            }

            return $rightScore <=> $leftScore;
        }
    );

    $scores = array_slice($scores, 0, 3);
    $sectionsData['highscores'][$game][$school][$year][$chapter][$section] = $scores;

    write_sections_json($sectionsPath, $sectionsData);

    echo json_encode([
        'ok' => true,
        'game' => $game,
        'selection' => $selection,
        'scores' => array_values($scores),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

json_error('Unsupported action. Use action=structure, action=section, action=highscores_get, or action=highscores_add.');
