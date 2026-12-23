<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->text('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('conversation_id')->index();
            $table->string('role');
            $table->text('content')->nullable();
            $table->string('tool_call_id')->nullable();
            $table->string('name')->nullable();
            $table->text('tool_calls')->nullable();
            $table->boolean('is_error')->default(false);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
