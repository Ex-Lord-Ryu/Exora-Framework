<?php

namespace Tests\Feature;

use Exora\Database\DB;
use Tests\TestCase;

class AccountTest extends TestCase
{
    public function test_the_only_administrator_cannot_delete_the_account(): void
    {
        $this->register('other@example.com');
        $this->get('/dashboard');
        $this->post('/logout');
        $this->register('admin@example.com');
        DB::table('users')->where('email', '=', 'admin@example.com')->update(['role' => 'admin']);

        $this->get('/account/security');
        $this->post('/account/delete', ['delete_password' => 'rahasia123']);
        $this->assertSame(2, DB::table('users')->count());

        DB::table('users')->where('email', '=', 'other@example.com')->update(['role' => 'admin']);
        $this->get('/account/security');
        $this->post('/account/delete', ['delete_password' => 'rahasia123']);
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_disconnecting_a_service_asks_for_the_password(): void
    {
        $this->register('budi@example.com');
        $id = DB::table('users')->first()['id'] ?? 0;
        DB::table('social_accounts')->insert(['user_id' => $id, 'provider' => 'github', 'provider_id' => '1', 'created_at' => date('Y-m-d H:i:s')]);
        $this->get('/account/security');

        $this->post('/account/social/github/disconnect');
        $this->assertSame(1, DB::table('social_accounts')->count());

        $this->get('/account/security');
        $this->post('/account/social/github/disconnect', ['disconnect_password' => 'rahasia123']);
        $this->assertSame(0, DB::table('social_accounts')->count());
    }

    public function test_a_role_change_does_not_show_where_the_administrator_is(): void
    {
        $this->register('other@example.com');
        $this->get('/dashboard');
        $this->post('/logout');
        $this->register('admin@example.com');
        DB::table('users')->where('email', '=', 'admin@example.com')->update(['role' => 'admin', 'email_verified_at' => date('Y-m-d H:i:s')]);
        $other = DB::table('users')->where('email', '=', 'other@example.com')->first()['id'] ?? 0;

        $this->get('/admin/users');
        $this->post("/admin/users/{$other}/role", ['role' => 'admin']);

        $entry = DB::table('activities')->where('user_id', '=', $other)->where('action', '=', 'role')->first();
        $this->assertSame('', $entry['ip'] ?? null);
    }

    private function register(string $email): void
    {
        $this->get('/register');
        $this->post('/register', ['name' => 'Budi', 'email' => $email, 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);
    }
}
