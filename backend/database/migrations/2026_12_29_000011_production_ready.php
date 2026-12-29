<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table): void {
            $table->string('path', 191)->primary();
            $table->binary('contents');
            $table->unsignedInteger('size');
            $table->string('mime_type', 100)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE stored_files MODIFY contents LONGBLOB NOT NULL'); // binary() is only 64 KB there
        }

        // Admin notices are not about a document.
        Schema::table('user_notifications', function (Blueprint $table): void {
            $table->string('document_id', 64)->nullable()->change();
        });

        Schema::dropIfExists('password_reset_codes'); // replaced by emailed codes
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
