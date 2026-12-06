<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_segments', function (Blueprint $table) {
            // Original start of the span a row was cut from. Trimming moves started_at but not this,
            // so "later start wins" stays correct however segments are split.
            $table->dateTime('priority_at')->nullable()->after('ended_at');
        });
        DB::table('time_segments')->update(['priority_at' => DB::raw('started_at')]);
    }

    public function down(): void
    {
        Schema::table('time_segments', fn (Blueprint $t) => $t->dropColumn('priority_at'));
    }
};
