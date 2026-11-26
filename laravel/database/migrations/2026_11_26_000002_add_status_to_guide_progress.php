<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('guide_progress', function (Blueprint $table) {
            $table->string('status', 16)->default('done');
        });
    }

    public function down(): void
    {
        Schema::table('guide_progress', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
