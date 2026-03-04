<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration 
{
    public function up(): void
    {
        $prefix = config('messenger.table_prefix', 'messenger_');

        Schema::create($prefix . 'conversations', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['private', 'group'])->default('private');
            $table->string('title')->nullable();
            $table->string('avatar')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index('type');
        });

        Schema::create($prefix . 'participants', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('user_id');
            $table->enum('role', ['member', 'admin', 'owner'])->default('member');
            $table->timestamp('last_read_at')->nullable();
            $table->boolean('is_muted')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamps();

            $table->foreign('conversation_id')
                ->references('id')
                ->on($prefix . 'conversations')
                ->onDelete('cascade');

            $table->unique(['conversation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create($prefix . 'messages', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('sender_id');
            $table->text('body')->nullable();
            $table->enum('type', ['text', 'image', 'video', 'audio', 'file', 'system'])->default('text');
            $table->unsignedBigInteger('reply_to_id')->nullable();
            $table->unsignedBigInteger('forwarded_from_id')->nullable();
            $table->boolean('is_edited')->default(false);
            $table->timestamp('deleted_at')->nullable();
            $table->boolean('deleted_for_everyone')->default(false);
            $table->timestamps();

            $table->foreign('conversation_id')
                ->references('id')
                ->on($prefix . 'conversations')
                ->onDelete('cascade');

            $table->foreign('reply_to_id')
                ->references('id')
                ->on($prefix . 'messages')
                ->onDelete('set null');

            $table->index(['conversation_id', 'created_at']);
            $table->index('sender_id');
        });

        Schema::create($prefix . 'message_status', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('user_id');
            $table->enum('status', ['sent', 'delivered', 'read'])->default('sent');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->foreign('message_id')
                ->references('id')
                ->on($prefix . 'messages')
                ->onDelete('cascade');

            $table->unique(['message_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create($prefix . 'attachments', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->string('file_name');
            $table->string('file_path');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size');
            $table->string('mime_type')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->timestamps();

            $table->foreign('message_id')
                ->references('id')
                ->on($prefix . 'messages')
                ->onDelete('cascade');
        });

        Schema::create($prefix . 'contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('contact_id');
            $table->string('nickname')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->boolean('is_favorite')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'contact_id']);
            $table->index('contact_id');
        });

        Schema::create($prefix . 'reactions', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('user_id');
            $table->string('emoji', 10);
            $table->timestamps();

            $table->foreign('message_id')
                ->references('id')
                ->on($prefix . 'messages')
                ->onDelete('cascade');

            $table->unique(['message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        $prefix = config('messenger.table_prefix', 'messenger_');
        Schema::dropIfExists($prefix . 'reactions');
        Schema::dropIfExists($prefix . 'contacts');
        Schema::dropIfExists($prefix . 'attachments');
        Schema::dropIfExists($prefix . 'message_status');
        Schema::dropIfExists($prefix . 'messages');
        Schema::dropIfExists($prefix . 'participants');
        Schema::dropIfExists($prefix . 'conversations');
    }
};
