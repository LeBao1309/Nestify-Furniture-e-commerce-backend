<?php

declare(strict_types=1);

namespace Tests\Feature\Guardrails;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * G3 — Stub detector. Fails CI if any shipped class under app/ still carries a
 * placeholder marker, the exact anti-pattern that let the Stripe gateway, the
 * mail notifications and the 501 payment-session method ship "green". This is a
 * pure-filesystem test (no app boot) so it is fast and dependency-free.
 */
class NoStubCodeTest extends TestCase
{
    /** Substrings that mark non-functional placeholder code. */
    private const FORBIDDEN = [
        'TODO: implement',
        'implementation pending',
        'NOT_IMPLEMENTED',
        "line('TODO",
    ];

    public function test_no_stub_markers_in_app_code(): void
    {
        $appDir = dirname(__DIR__, 3).'/app';

        $offenders = [];

        /** @var \SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            foreach (self::FORBIDDEN as $needle) {
                if (str_contains($contents, $needle)) {
                    $offenders[] = str_replace($appDir, 'app', $file->getPathname())." → \"{$needle}\"";
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Stub/placeholder markers found in shipped code:\n".implode("\n", $offenders)
        );
    }
}
