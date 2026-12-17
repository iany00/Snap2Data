<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Telemetry only: no document content, no image, no IP.
        Schema::create('extraction_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16); // upload | eval | sample
            $table->string('document_type', 16);
            $table->string('strategy', 16);
            $table->boolean('escalated');
            $table->boolean('failed');
            $table->json('models');
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedBigInteger('cost_nano');
            $table->unsignedInteger('latency_ms');
            $table->unsignedSmallInteger('fields_ok');
            $table->unsignedSmallInteger('fields_suspect');
            $table->unsignedSmallInteger('fields_unreadable');
            $table->unsignedSmallInteger('fields_invalid');
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_runs');
    }
};
