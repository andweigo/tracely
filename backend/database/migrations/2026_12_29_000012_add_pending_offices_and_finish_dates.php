<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', fn (Blueprint $table) => $table->boolean('pending')->default(false));
        Schema::table('documents', fn (Blueprint $table) => $table->timestamp('finished_at')->nullable());
        DB::table('documents')->whereIn('lifecycle_status', ['approved', 'archived'])->update(['finished_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('offices', fn (Blueprint $table) => $table->dropColumn('pending'));
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('finished_at'));
    }
};
