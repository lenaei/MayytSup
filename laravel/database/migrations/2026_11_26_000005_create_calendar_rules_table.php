<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('calendar_rules', function (Blueprint $table) {
            $table->string('step', 40)->primary();
            $table->string('mode', 16);
            $table->date('fixed_on')->nullable();
            $table->date('opening_on')->nullable();
            $table->string('reference_step', 40)->nullable();
            $table->unsignedSmallInteger('delay_days')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_rules');
    }
};
