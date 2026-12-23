<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('remember_tokens', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id')->index();
            $table->string('token_hash')->unique();
            $table->string('password_hash');
            $table->integer('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remember_tokens');
    }
};
