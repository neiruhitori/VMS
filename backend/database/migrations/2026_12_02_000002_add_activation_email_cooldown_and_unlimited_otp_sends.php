<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('activation_email_sent_at')->nullable();
        });

        Schema::table('email_login_codes', function (Blueprint $table) {
            $table->unsignedInteger('send_count')->default(1)->change();
        });
    }

    public function down(): void
    {
        Schema::table('email_login_codes', function (Blueprint $table) {
            $table->unsignedTinyInteger('send_count')->default(1)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('activation_email_sent_at');
        });
    }
};
