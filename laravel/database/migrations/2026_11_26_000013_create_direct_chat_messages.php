<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('chat_direct_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('sent_by_staff');
            $table->text('body');
            $table->timestamp('created_at');
            $table->timestamp('deleted_at')->nullable();
            $table->index(['member_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_direct_messages');
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropColumn('deleted_at'));
    }
};
