<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DimensionValidationService;
use Tests\TestCase;

class DimensionValidationServiceTest extends TestCase
{
    private DimensionValidationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(DimensionValidationService::class);
    }

    public function test_in_range_dimensions_have_no_warnings(): void
    {
        $this->assertSame([], $this->service->warnings('ghe-sofa', 220, 85, 95, 2.5));
    }

    public function test_out_of_range_width_returns_specific_warning(): void
    {
        $warnings = $this->service->warnings('ghe-sofa', 400, 85, 95, 2.5);

        $this->assertContains(
            'Chiều rộng 400 cm nằm ngoài khoảng thường gặp 120-350 cm của Ghế sofa.',
            $warnings,
        );
    }

    public function test_extreme_scale_factor_returns_warning(): void
    {
        $warnings = $this->service->warnings('ghe-sofa', 220, 85, 95, 25);

        $this->assertContains(
            'Hệ số tỉ lệ 25 nằm ngoài khoảng kiểm tra thông thường 0.05-20.',
            $warnings,
        );
    }

    public function test_unknown_category_uses_default_ranges(): void
    {
        $warnings = $this->service->warnings('khong-ton-tai', 600, 100, 100, 1);

        $this->assertContains(
            'Chiều rộng 600 cm nằm ngoài khoảng thường gặp 20-500 cm của Nội thất.',
            $warnings,
        );
    }
}
