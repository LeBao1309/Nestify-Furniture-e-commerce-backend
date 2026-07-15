<?php
/**
 * Standalone PHP test for SeoScoreCalculator parity with fixture.
 * Run: php test-seoscore-fixture.php
 */

// Simple namespace simulation for standalone test
class SeoScoreCalculator
{
    private const FACTOR = ['pass' => 1.0, 'warn' => 0.5, 'fail' => 0];

    public static function compute(array $input = []): int
    {
        $metaTitle = trim($input['metaTitle'] ?? $input['meta_title'] ?? '');
        $metaDescription = trim($input['metaDescription'] ?? $input['meta_description'] ?? '');
        $description = $input['description'] ?? '';
        $keyword = strtolower(trim($input['focusKeyword'] ?? $input['focus_keyword'] ?? ''));
        $hasKeyword = mb_strlen($keyword) > 0;

        $titleLen = mb_strlen($metaTitle);
        $metaLen = mb_strlen($metaDescription);
        $firstPara = self::extractFirstParagraph($description);
        $hasH2 = (bool) preg_match('/<h2[\s>]/i', $description);
        $hasUl = (bool) preg_match('/<ul[\s>]/i', $description);

        $checks = [
            [
                'id' => 'title_length',
                'weight' => 20,
                'status' => self::lengthStatus($titleLen, [50, 60], [30, 70]),
            ],
            [
                'id' => 'meta_length',
                'weight' => 20,
                'status' => self::lengthStatus($metaLen, [140, 160], [100, 180]),
            ],
            [
                'id' => 'keyword_in_title',
                'weight' => 15,
                'status' => self::keywordStatus($metaTitle, $keyword, $hasKeyword),
            ],
            [
                'id' => 'keyword_in_meta',
                'weight' => 15,
                'status' => self::keywordStatus($metaDescription, $keyword, $hasKeyword),
            ],
            [
                'id' => 'keyword_in_intro',
                'weight' => 15,
                'status' => self::keywordStatus($firstPara, $keyword, $hasKeyword),
            ],
            [
                'id' => 'structure',
                'weight' => 15,
                'status' => $hasH2 && $hasUl ? 'pass' : ($hasH2 || $hasUl ? 'warn' : 'fail'),
            ],
        ];

        $score = (int) round(array_sum(
            array_map(
                fn ($c) => $c['weight'] * self::FACTOR[$c['status']],
                $checks
            )
        ));

        return max(0, min(100, $score));
    }

    private static function lengthStatus(int $len, array $ideal, array $ok): string
    {
        if ($len >= $ideal[0] && $len <= $ideal[1]) {
            return 'pass';
        }

        if ($len >= $ok[0] && $len <= $ok[1]) {
            return 'warn';
        }

        return 'fail';
    }

    private static function keywordStatus(string $haystack, string $keyword, bool $hasKeyword): string
    {
        if (! $hasKeyword) {
            return 'warn';
        }

        return stripos($haystack, $keyword) !== false ? 'pass' : 'fail';
    }

    private static function extractFirstParagraph(string $html): string
    {
        if (preg_match('/<p[^>]*>([\s\S]*?)<\/p>/i', $html, $matches)) {
            return strtolower(self::stripTags($matches[1]));
        }

        return '';
    }

    private static function stripTags(string $html): string
    {
        $text = preg_replace('/<[^>]*>/', ' ', $html);
        $text = preg_replace('/\s+/', ' ', $text);

        return trim($text);
    }
}

// Load fixture JSON
$fixturePath = __DIR__ . '/../Nestify-Furniture-e-commerce-frontend/src/lib/__fixtures__/seoScoreTestCases.json';
if (!file_exists($fixturePath)) {
    echo "❌ Fixture not found: $fixturePath\n";
    exit(1);
}

$fixtureJson = file_get_contents($fixturePath);
$fixture = json_decode($fixtureJson, true, 512, JSON_THROW_ON_ERROR);

echo "🔨 Testing SeoScoreCalculator PHP implementation against JS fixture...\n\n";

$passCount = 0;
$failCount = 0;
$failures = [];

foreach ($fixture as $idx => $testCase) {
    $score = SeoScoreCalculator::compute($testCase['input']);
    $expected = $testCase['expectedScore'];

    if ($score === $expected) {
        echo "✓ [{$testCase['name']}] score={$score}\n";
        $passCount++;
    } else {
        echo "✗ [{$testCase['name']}] expected={$expected}, got={$score}\n";
        $failCount++;
        $failures[] = [
            'name' => $testCase['name'],
            'expected' => $expected,
            'got' => $score,
            'input' => $testCase['input'],
        ];
    }
}

echo "\n" . str_repeat('=', 70) . "\n";
echo "📊 Results: $passCount passed, $failCount failed\n";

if ($failCount > 0) {
    echo "\n⚠️ FAILURES:\n";
    foreach ($failures as $failure) {
        echo "  • {$failure['name']}: expected {$failure['expected']}, got {$failure['got']}\n";
    }
    exit(1);
} else {
    echo "\n✅ All fixture tests PASS — PHP/JS parity verified!\n";
    exit(0);
}


