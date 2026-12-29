<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\Gate;
use Exora\Auth\Permissions;
use Exora\Auth\User;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Database\Schema\Blueprint;
use PHPUnit\Framework\TestCase;

class PermissionsTest extends TestCase
{
    public function test_stored_permissions_answer_for_unknown_abilities(): void
    {
        $db = new DatabaseManager(['default' => 'main', 'connections' => ['main' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        Model::setConnectionResolver($db);
        $permissions = new Permissions($db->connection());
        $cashier = (new User())->forceFill(['role' => 'cashier']);
        $admin = (new User())->forceFill(['role' => 'admin']);

        // No table yet: nothing is allowed, nothing breaks.
        $this->assertFalse($permissions->allows($admin, 'sales.view'));
        $this->assertSame(['user', 'admin'], $permissions->roles());

        $db->connection()->getSchemaBuilder()->create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('role', 50);
            $table->string('permission', 100);
            $table->unique(['role', 'permission']);
        });
        $permissions = new Permissions($db->connection());
        $permissions->grant('cashier', 'sales.view', 'sales.create');
        $permissions->grant('cashier', 'sales.view');

        $this->assertSame(['sales.create', 'sales.view'], $permissions->of('cashier'));
        $this->assertSame(['user', 'admin', 'cashier'], $permissions->roles());

        $gate = new Gate(static fn () => $cashier);
        $gate->fallback($permissions->allows(...));
        $this->assertTrue($gate->allows('sales.create'));
        $this->assertFalse($gate->allows('sales.delete'));
        $this->assertTrue($gate->forUser($admin)->allows('sales.delete'));
        $this->assertFalse($gate->forUser(null)->allows('sales.view'));

        // A defined ability is not overruled by the table.
        $gate->define('sales.view', static fn (): bool => false);
        $this->assertFalse($gate->allows('sales.view'));

        $permissions->revoke('cashier', 'sales.create');
        $this->assertFalse($gate->allows('sales.create'));

        $this->expectException(\InvalidArgumentException::class);
        $permissions->grant('bad role', 'x');
    }
}
