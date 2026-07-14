<?php

namespace App\Services;

/**
 * Deterministic, server-side SEO scoring to mirror client-side seoScore.js logic.
 * Used to compute pending_draft_score so FE knows the score of the draft without
 * duplicating the scoring algorithm. Same 6 checks, 100 points max.
 */
class SeoScoreCalculator
{
    private const FACTOR = ['pass' => 1.0, 'warn' => 0.5, 'fail' => 0];

    /**
     * Compute SEO score for a draft or product. Mirrors js computeSeoScore().
     *
     * @param array $input {metaTitle?, metaDescription?, description?, focusKeyword?}
     * @return int 0-100
     */
    public static function compute(array $input = []): int
    {
        $metaTitle = trim($input['metaTitle'] ?? $input['meta_title'] ?? '');
        $metaDescription = trim($input['metaDescription'] ?? $input['meta_description'] ?? '');
        $description = $input['description'] ?? '';
        $keyword = mb_strtolower(trim($input['focusKeyword'] ?? $input['focus_keyword'] ?? ''), 'UTF-8');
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

        return mb_stripos($haystack, $keyword, 0, 'UTF-8') !== false ? 'pass' : 'fail';
    }

    private static function extractFirstParagraph(string $html): string
    {
        if (preg_match('/<p[^>]*>([\s\S]*?)<\/p>/i', $html, $matches)) {
            return mb_strtolower(self::stripTags($matches[1]), 'UTF-8');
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

