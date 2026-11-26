<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('guide_progress', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('item', 64);
            $table->primary(['user_id', 'kind', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_progress');
    }
};
