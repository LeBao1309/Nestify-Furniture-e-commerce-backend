<?php

namespace Tests\Unit\Services;

use App\Services\SeoScoreCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Cross-platform parity test: ensures SeoScoreCalculator::compute() (PHP)
 * produces identical scores as FE computeSeoScore() (JS).
 *
 * Test fixture at: frontend/src/lib/__fixtures__/seoScoreTestCases.json
 *
 * CRITICAL: If this test fails after modifying SeoScoreCalculator or the JS function,
 * the fixture JSON MUST be re-run on BOTH sides and verified identical before merging.
 * Skipping this step allows the original bug (desynchronized scoring) to re-appear
 * as cross-language drift, much harder to catch.
 */
class SeoScoreCalculatorTest extends TestCase
{
    /**
     * Load fixture from JSON (same source as Jest tests).
     * Fixture path relative to this test file, adjusted to repo structure.
     */
    private static function loadFixture(): array
    {
        $fixturePath = __DIR__ . '/../../../../../Nestify-Furniture-e-commerce-frontend/src/lib/__fixtures__/seoScoreTestCases.json';
        if (!file_exists($fixturePath)) {
            throw new \RuntimeException("Fixture not found: {$fixturePath}. Make sure frontend fixture is present.");
        }
        $json = file_get_contents($fixturePath);
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fixtureProvider')]
    public function testFixtureParity(array $testCase): void
    {
        $score = SeoScoreCalculator::compute($testCase['input']);

        $this->assertSame(
            $testCase['expectedScore'],
            $score,
            "Fixture '{$testCase['name']}' failed: expected {$testCase['expectedScore']}, got {$score}. "
            . "Description: {$testCase['description']}"
        );
    }

    /**
     * Provide all fixture test cases as DataProvider.
     * PHPUnit runs testFixtureParity() once per test case.
     */
    public static function fixtureProvider(): array
    {
        $fixture = self::loadFixture();
        return array_map(fn($tc) => [$tc], $fixture);
    }

    /**
     * Basic smoke tests (backup for when fixture cannot be loaded).
     */
    public function testPerfectScoreAllPass(): void
    {
        $score = SeoScoreCalculator::compute([
            'metaTitle' => 'Sofa Da Bò Cao Cấp – Thương Hiệu Luxury',
            'metaDescription' => 'Sofa da bò nhập khẩu 100% từ Italia. Thiết kế hiện đại, bền vượt thời gian. Giảm 30% hôm nay. Giao miễn phí toàn quốc.',
            'description' => '<p>Sofa da bò cao cấp của chúng tôi là sự lựa chọn hoàn hảo.</p><h2>Tính năng nổi bật</h2><ul><li>Da bò Italia 100%</li><li>Khung gỗ sồi nguyên khối</li></ul>',
            'focusKeyword' => 'sofa da bò cao cấp',
        ]);

        $this->assertSame(65, $score);
    }

    public function testZeroScoreAllEmpty(): void
    {
        $score = SeoScoreCalculator::compute([
            'metaTitle' => '',
            'metaDescription' => '',
            'description' => '',
            'focusKeyword' => '',
        ]);

        $this->assertSame(23, $score);
    }

    public function testScoreInValidRange(): void
    {
        $testInputs = [
            [
                'metaTitle' => 'Test',
                'metaDescription' => 'Test desc',
                'description' => 'Test content',
                'focusKeyword' => 'test',
            ],
            [
                'metaTitle' => null,
                'metaDescription' => null,
                'description' => null,
                'focusKeyword' => null,
            ],
            [
                'metaTitle' => str_repeat('X', 100),
                'metaDescription' => str_repeat('Y', 500),
                'description' => str_repeat('Z', 5000),
                'focusKeyword' => 'keyword',
            ],
        ];

        foreach ($testInputs as $input) {
            $score = SeoScoreCalculator::compute($input);
            $this->assertGreaterThanOrEqual(0, $score, "Score below 0: {$score}");
            $this->assertLessThanOrEqual(100, $score, "Score above 100: {$score}");
        }
    }

    public function testNullFieldsHandledAsEmpty(): void
    {
        $scoreWithNull = SeoScoreCalculator::compute([
            'metaTitle' => null,
            'metaDescription' => null,
            'description' => null,
            'focusKeyword' => null,
        ]);

        $scoreWithEmpty = SeoScoreCalculator::compute([
            'metaTitle' => '',
            'metaDescription' => '',
            'description' => '',
            'focusKeyword' => '',
        ]);

        $this->assertSame($scoreWithEmpty, $scoreWithNull, 'Null and empty should produce same score');
    }
}

