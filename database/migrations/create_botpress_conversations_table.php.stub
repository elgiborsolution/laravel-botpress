<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('botpress.conversations_table', 'botpress_conversations'), function (Blueprint $table) {
            $table->id();
            $table->string('bot_id');
            $table->string('conversation_id');
            $table->string('botpress_user_id')->index();
            $table->timestamps();
            $table->unique(['bot_id', 'conversation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('botpress.conversations_table', 'botpress_conversations'));
    }
};
