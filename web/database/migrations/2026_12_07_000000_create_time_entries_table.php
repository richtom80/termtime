<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->integer('minutes');
            $table->string('kind', 16);
            $table->string('uuid', 64);
            $table->string('reverses_uuid', 64)->nullable();
            $table->string('note', 500);
            $table->string('source', 8);
            $table->dateTime('client_created_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'uuid']);
            $table->unique(['user_id', 'reverses_uuid']);
            $table->index(['user_id', 'work_date']);
            $table->index(['project_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
    }
};
