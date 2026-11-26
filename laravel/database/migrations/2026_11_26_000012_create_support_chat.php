<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('chat_plan', ['basic', 'plus'])->nullable();
            $table->boolean('is_chat_moderator')->default(false);
            $table->timestamp('chat_question_sent_at')->nullable();
            $table->timestamp('chat_muted_until')->nullable();
            $table->timestamp('chat_banned_at')->nullable();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('sent_by_staff');
            $table->text('body');
            $table->timestamp('created_at');
            $table->index(['member_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['chat_plan', 'is_chat_moderator', 'chat_question_sent_at', 'chat_muted_until', 'chat_banned_at']);
        });
    }
};
