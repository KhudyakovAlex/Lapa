<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_home_serves_the_static_landing_page(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertSame(public_path('index.html'), $response->getFile()->getPathname());
        $this->assertStringContainsString('/images/lapa_logo_s.png', $response->getFile()->getContent());
    }
}
