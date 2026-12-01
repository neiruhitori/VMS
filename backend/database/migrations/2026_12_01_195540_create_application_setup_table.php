<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('application_setup', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('setup_completed_at')->nullable();
            $table->timestamps();
        });

        DB::table('application_setup')->insert([
            'id' => 1,
            'setup_completed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_setup');
    }
};
