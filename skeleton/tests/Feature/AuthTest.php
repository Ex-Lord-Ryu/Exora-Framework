<?php

namespace Tests\Feature;

use Exora\Auth\User;
use Exora\Auth\Hash;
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

    public function test_a_wrong_form_reports_its_fields(): void
    {
        $this->get('/register');
        $this->post('/register', ['name' => '', 'email' => 'not-an-address']);

        $this->assertSessionHasErrors('name', 'email', 'password');
    }

    public function test_acting_as_a_user_skips_the_login_form(): void
    {
        $user = User::create(['name' => 'Sari', 'email' => 'sari@example.com', 'password' => Hash::make('rahasia123')]);

        $this->assertStringContainsString('sari@example.com', (string) $this->actingAs($user)->get('/dashboard')->getBody());
    }
}
