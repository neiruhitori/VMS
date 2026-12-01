<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE sessions MODIFY user_id CHAR(26) NULL');
    }

    public function down(): void
    {
        if (DB::table('sessions')->whereNotNull('user_id')->exists()) {
            throw new RuntimeException('Cannot revert sessions.user_id while authenticated sessions exist.');
        }

        DB::statement('ALTER TABLE sessions MODIFY user_id BIGINT UNSIGNED NULL');
    }
};
