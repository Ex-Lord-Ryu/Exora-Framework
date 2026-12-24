<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_the_home_page_and_health_check_answer(): void
    {
        $this->assertSame(200, $this->get('/')->getStatusCode());
        $this->assertSame('{"status":"ok"}', (string) $this->get('/api/health')->getBody());
    }

    public function test_an_unknown_page_is_not_found(): void
    {
        $this->assertSame(404, $this->get('/tidak-ada')->getStatusCode());
    }
}
