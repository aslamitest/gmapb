<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAuthFieldsToUsersTable extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->unique()->after('id');
            $table->string('password')->nullable()->after('name');
            $table->string('sms_code', 10)->nullable()->after('password');
            $table->timestamp('sms_code_expires_at')->nullable()->after('sms_code');
            $table->timestamp('phone_verified_at')->nullable()->after('sms_code_expires_at');
            $table->rememberToken()->after('phone_verified_at');
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'password', 'sms_code', 'sms_code_expires_at', 'phone_verified_at', 'remember_token']);
        });
    }
}
