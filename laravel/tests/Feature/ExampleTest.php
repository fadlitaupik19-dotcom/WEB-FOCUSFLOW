<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Akar situs mengalihkan ke aplikasi frontend.
     */
    public function test_the_application_redirects_to_frontend(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/frontend/index.html');
    }
}
