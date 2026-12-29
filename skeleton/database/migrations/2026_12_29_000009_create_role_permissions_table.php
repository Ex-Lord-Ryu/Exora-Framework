<?php

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        // What each role may do: php exora role:grant cashier sales.create
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('role', 50);
            $table->string('permission', 100);
            $table->unique(['role', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
