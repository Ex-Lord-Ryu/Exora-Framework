<?php

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        // "user" or "admin". Administrators are named with: php exora admin:add
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('user');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }
};
