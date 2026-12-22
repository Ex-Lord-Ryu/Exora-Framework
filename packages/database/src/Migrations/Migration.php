<?php

declare(strict_types=1);

namespace Exora\Database\Migrations;

abstract class Migration
{
    abstract public function up(): void;

    abstract public function down(): void;
}
