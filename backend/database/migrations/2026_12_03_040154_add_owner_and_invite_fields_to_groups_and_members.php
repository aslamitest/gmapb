<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddOwnerAndInviteFieldsToGroupsAndMembers extends Migration
{
    public function up()
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('group_id')->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('accepted')->after('name');
            $table->string('invited_phone', 32)->nullable()->after('status');
            $table->foreignId('invited_by_user_id')->nullable()->after('invited_phone')->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable()->after('last_seen_at');
            $table->index(['user_id', 'status']);
            $table->index(['invited_phone', 'status']);
        });
    }

    public function down()
    {
        Schema::table('group_members', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropIndex(['invited_phone', 'status']);
            $table->dropConstrainedForeignId('invited_by_user_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['status', 'invited_phone', 'responded_at']);
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
        });
    }
}
