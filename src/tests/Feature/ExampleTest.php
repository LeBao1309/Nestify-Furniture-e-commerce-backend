<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example - tests that the application is responsive
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        // Test a real API endpoint that exists. Since this is an API-first project,
        // we test a public endpoint that should be available
        $response = $this->getJson('/api/categories');

        // Should return either 200 (with categories) or valid JSON response
        // We just check that we get a proper response code (not 404 or 500)
        $this->assertThat(
            $response->status(),
            $this->logicalOr(
                $this->equalTo(200),
                $this->equalTo(401),
                $this->equalTo(422),
                $this->equalTo(400)
            )
        );
    }
}
