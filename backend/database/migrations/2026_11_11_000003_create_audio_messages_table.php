<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAudioMessagesTable extends Migration
{
    public function up()
    {
        Schema::create('audio_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('group_members')->cascadeOnDelete();
            $table->string('filename');
            $table->string('path');
            $table->string('mime')->default('audio/webm');
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'sent_at']);
            $table->index(['member_id', 'sent_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('audio_messages');
    }
}
