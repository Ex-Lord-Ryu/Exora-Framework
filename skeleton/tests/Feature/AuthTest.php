<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_guests_cannot_open_the_dashboard(): void
    {
        $this->assertSame('/login', $this->get('/dashboard')->getHeaderLine('Location'));
    }

    public function test_a_visitor_can_register_and_reach_the_dashboard(): void
    {
        $this->get('/register');
        $response = $this->post('/register', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $this->assertSame('/dashboard', $response->getHeaderLine('Location'));
        $this->assertStringContainsString('budi@example.com', (string) $this->get('/dashboard')->getBody());
    }
}
