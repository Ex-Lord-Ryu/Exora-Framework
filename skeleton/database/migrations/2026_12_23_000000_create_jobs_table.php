<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->integer('attempts')->default(0);
            $table->integer('max_tries')->default(3);
            $table->integer('timeout')->default(60);
            $table->integer('backoff')->default(0);
            $table->integer('max_exceptions')->default(1);
            $table->integer('available_at');
            $table->integer('reserved_at')->nullable();
            $table->integer('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('queue');
            $table->text('payload');
            $table->text('exception');
            $table->integer('failed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('jobs');
    }
};
