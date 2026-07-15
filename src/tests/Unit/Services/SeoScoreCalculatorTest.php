<?php

namespace Tests\Unit\Services;

use App\Services\SeoScoreCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cross-platform parity test: ensures SeoScoreCalculator::compute() (PHP)
 * produces identical scores as FE computeSeoScore() (JS).
 *
 * The backend keeps a version-controlled fixture so this test also runs when
 * CI checks out the backend repository by itself. When the frontend sibling
 * repository is available, the fixture provider also guards against drift.
 *
 * CRITICAL: If this test fails after modifying SeoScoreCalculator or the JS function,
 * the fixture JSON MUST be re-run on BOTH sides and verified identical before merging.
 * Skipping this step allows the original bug (desynchronized scoring) to re-appear
 * as cross-language drift, much harder to catch.
 */
class SeoScoreCalculatorTest extends TestCase
{
    /**
     * Load the backend-owned parity fixture.
     */
    private static function loadFixture(): array
    {
        $fixturePath = __DIR__.'/../../Fixtures/seoScoreTestCases.json';
        $json = file_get_contents($fixturePath);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    #[DataProvider('fixtureProvider')]
    public function test_fixture_parity(array $testCase): void
    {
        $score = SeoScoreCalculator::compute($testCase['input']);

        $this->assertSame(
            $testCase['expectedScore'],
            $score,
            "Fixture '{$testCase['name']}' failed: expected {$testCase['expectedScore']}, got {$score}. "
            ."Description: {$testCase['description']}"
        );
    }

    /**
     * Provide all fixture test cases as DataProvider.
     * PHPUnit runs testFixtureParity() once per test case.
     */
    public static function fixtureProvider(): array
    {
        $fixture = self::loadFixture();

        return array_map(fn ($tc) => [$tc], $fixture);
    }

    public function test_frontend_fixture_matches_when_sibling_repository_is_available(): void
    {
        $frontendFixturePath = __DIR__.'/../../../../../Nestify-Furniture-e-commerce-frontend/src/lib/__fixtures__/seoScoreTestCases.json';

        if (! file_exists($frontendFixturePath)) {
            $this->markTestSkipped('Frontend sibling repository is not available in this checkout.');
        }

        $frontendFixture = json_decode(
            file_get_contents($frontendFixturePath),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame(self::loadFixture(), $frontendFixture, 'Backend and frontend SEO score fixtures have drifted.');
    }

    /**
     * Basic smoke tests (backup for when fixture cannot be loaded).
     */
    public function test_perfect_score_all_pass(): void
    {
        $score = SeoScoreCalculator::compute([
            'metaTitle' => 'Sofa Da Bò Cao Cấp – Thương Hiệu Luxury',
            'metaDescription' => 'Sofa da bò nhập khẩu 100% từ Italia. Thiết kế hiện đại, bền vượt thời gian. Giảm 30% hôm nay. Giao miễn phí toàn quốc.',
            'description' => '<p>Sofa da bò cao cấp của chúng tôi là sự lựa chọn hoàn hảo.</p><h2>Tính năng nổi bật</h2><ul><li>Da bò Italia 100%</li><li>Khung gỗ sồi nguyên khối</li></ul>',
            'focusKeyword' => 'sofa da bò cao cấp',
        ]);

        $this->assertSame(65, $score);
    }

    public function test_zero_score_all_empty(): void
    {
        $score = SeoScoreCalculator::compute([
            'metaTitle' => '',
            'metaDescription' => '',
            'description' => '',
            'focusKeyword' => '',
        ]);

        $this->assertSame(23, $score);
    }

    public function test_score_in_valid_range(): void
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

    public function test_null_fields_handled_as_empty(): void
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
