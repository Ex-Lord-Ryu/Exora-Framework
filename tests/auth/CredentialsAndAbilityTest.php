<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\DatabaseUserProvider;
use Exora\Auth\Gate;
use Exora\Database\Connection;
use PHPUnit\Framework\TestCase;

/** A-01 and A-02 of the 1.11.0 audit. */
class CredentialsAndAbilityTest extends TestCase
{
    public function testCredentialsWithoutAnIdentifierFindNobody(): void
    {
        $db = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
        $db->statement('create table users (id integer primary key, email text, password text)');
        $db->insert("insert into users values (1, 'a@test.test', 'x')");
        $provider = new DatabaseUserProvider($db);

        self::assertNotNull($provider->retrieveByCredentials(['email' => 'a@test.test', 'password' => 'p']));
        self::assertNull($provider->retrieveByCredentials(['email' => null, 'password' => 'p']));
        self::assertNull($provider->retrieveByCredentials(['password' => 'p']));
        self::assertNull($provider->retrieveByCredentials([]));
    }

    public function testADefinedAbilityWinsOverTheOnlyPolicy(): void
    {
        $gate = new Gate(fn () => null);
        $gate->policy(\stdClass::class, ReportPolicy::class);

        // With nothing defined the only policy still answers.
        self::assertTrue($gate->allows('viewReports'));

        $gate->define('viewReports', fn (): bool => false);
        self::assertFalse($gate->allows('viewReports'));
    }
}

class ReportPolicy
{
    public function viewReports(): bool
    {
        return true;
    }
}
