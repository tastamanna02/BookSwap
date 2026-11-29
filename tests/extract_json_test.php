<?php
/**
 * Unit Tests for AiClient::extractJson()
 */

declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR . 'AiClient.php';

$cases = [
    [
        'name'     => '1. Plain JSON object',
        'input'    => '{"description":"Clean textbook copy.","category_id":1}',
        'expected' => ['description' => 'Clean textbook copy.', 'category_id' => 1],
    ],
    [
        'name'     => '2. Fenced ```json block',
        'input'    => "```json\n{\"q\":\"algorithms\",\"price_max\":500,\"swap_only\":false}\n```",
        'expected' => ['q' => 'algorithms', 'price_max' => 500, 'swap_only' => false],
    ],
    [
        'name'     => '3. Prose before and after JSON',
        'input'    => "Sure! Here is the extracted filter:\n{\"q\":\"clean code\",\"category_id\":4}\nLet me know if you need anything else.",
        'expected' => ['q' => 'clean code', 'category_id' => 4],
    ],
    [
        'name'     => '4. Two separate {...} objects (returns first valid)',
        'input'    => "First result: {\"a\":1,\"b\":2} and second example: {\"c\":3}",
        'expected' => ['a' => 1, 'b' => 2],
    ],
    [
        'name'     => '5. Braces and escaped quotes inside string values',
        'input'    => 'Output: {"text":"Use {braces} and \\"}escaped\\" safely","ok":true} done.',
        'expected' => ['text' => 'Use {braces} and "}escaped" safely', 'ok' => true],
    ],
    [
        'name'     => '6. Invalid JSON / non-object returns null',
        'input'    => 'No valid JSON here: {broken: true, missing_quotes}',
        'expected' => null,
    ],
];

$passed = 0;
$failed = 0;

foreach ($cases as $case) {
    $actual = AiClient::extractJson($case['input']);
    $ok = ($actual === $case['expected']);
    if ($ok) {
        $passed++;
        echo "[PASS] {$case['name']}\n";
    } else {
        $failed++;
        echo "[FAIL] {$case['name']}\n";
        echo '  Expected: ' . var_export($case['expected'], true) . "\n";
        echo '  Actual:   ' . var_export($actual, true) . "\n";
    }
}

echo "\nTotal: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
