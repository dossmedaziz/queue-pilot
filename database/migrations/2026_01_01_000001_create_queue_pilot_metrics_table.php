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
        Schema::connection($this->getConnection())->create('queue_pilot_metrics', function (Blueprint $table) {
            $table->id();
            $table->timestamp('bucket_at')->index();
            $table->string('queue', 191);
            $table->string('job_class');
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedBigInteger('total_runtime_ms')->default(0);
            $table->unsignedInteger('avg_runtime_ms')->default(0);

            $table->unique(['bucket_at', 'queue', 'job_class']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('queue_pilot_metrics');
    }
};
