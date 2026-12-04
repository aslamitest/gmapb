<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLocationHistory extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('location_history_enabled')->default(false)->after('phone_verified_at');
        });

        Schema::create('location_history_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->index(['user_id', 'recorded_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('location_history_points');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('location_history_enabled');
        });
    }
}
