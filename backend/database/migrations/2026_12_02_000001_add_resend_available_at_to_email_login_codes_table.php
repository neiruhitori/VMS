<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_login_codes', function (Blueprint $table) {
            $table->timestamp('resend_available_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('email_login_codes', function (Blueprint $table) {
            $table->dropColumn('resend_available_at');
        });
    }
};
