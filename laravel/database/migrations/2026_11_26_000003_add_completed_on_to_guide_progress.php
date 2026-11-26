<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('guide_progress', function (Blueprint $table) {
            $table->date('completed_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guide_progress', function (Blueprint $table) {
            $table->dropColumn('completed_on');
        });
    }
};
