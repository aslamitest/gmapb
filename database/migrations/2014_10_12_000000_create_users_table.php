<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('unique_code'); // کد شناسایی
            $table->integer('group_number')->nullable();
            $table->string('name'); // نام کاربر
            $table->string('location')->nullable(); // موقعیت جغرافیایی
            $table->timestamps();
            $table->softDeletes(); // برای حذف نرم‌افزاری
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('users');
    }
}
