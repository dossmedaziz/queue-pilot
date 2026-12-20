<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('queue-pilot.database.connection') ?: null;
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('queue_pilot_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('connection', 100);
            $table->string('queue', 191)->index();
            $table->string('display_name');
            $table->string('job_class')->index();
            $table->string('status', 20)->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('max_tries')->nullable();
            $table->longText('payload')->nullable();
            $table->json('tags')->nullable();

            $table->string('exception_class')->nullable();
            $table->text('exception_message')->nullable();
            $table->longText('exception_trace')->nullable();

            $table->timestamp('queued_at', 3)->nullable();
            $table->timestamp('available_at', 3)->nullable();
            $table->timestamp('started_at', 3)->nullable();
            $table->timestamp('finished_at', 3)->nullable();
            $table->timestamp('failed_at', 3)->nullable();

            $table->unsignedInteger('runtime_ms')->nullable();
            $table->unsignedBigInteger('memory_peak')->nullable();
            $table->string('worker_host')->nullable();
            $table->unsignedInteger('worker_pid')->nullable();

            $table->uuid('retried_from_uuid')->nullable()->index();

            $table->timestamps(3);

            $table->index(['status', 'queue', 'created_at']);
            $table->index(['status', 'finished_at']);
            $table->index('queued_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('queue_pilot_jobs');
    }
};
