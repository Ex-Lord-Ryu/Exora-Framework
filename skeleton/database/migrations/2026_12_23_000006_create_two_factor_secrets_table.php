<?php

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('two_factor_secrets', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 64)->unique();
            $table->text('secret');
            $table->text('codes')->nullable();
            $table->integer('last_step')->default(0);
            $table->timestamp('confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('two_factor_secrets');
    }
};
