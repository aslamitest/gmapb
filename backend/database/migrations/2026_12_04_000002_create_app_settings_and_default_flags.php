<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateAppSettingsAndDefaultFlags extends Migration
{
    public function up()
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('default_location_history_enabled')->default(false);
            $table->unsignedInteger('default_location_history_min_distance')->default(10);
            $table->unsignedInteger('default_audio_limit')->nullable();
            $table->unsignedInteger('default_audio_retention_days')->nullable();
            $table->timestamps();
        });

        DB::table('app_settings')->insert([
            'id' => 1,
            'default_location_history_enabled' => false,
            'default_location_history_min_distance' => 10,
            'default_audio_limit' => null,
            'default_audio_retention_days' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('location_history_enabled_use_default')->default(true)->after('location_history_enabled');
            $table->boolean('location_history_min_distance_use_default')->default(true)->after('location_history_min_distance');
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('audio_limit_use_default')->default(true)->after('audio_limit');
            $table->boolean('audio_retention_days_use_default')->default(true)->after('audio_retention_days');
        });
    }

    public function down()
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn(['audio_limit_use_default', 'audio_retention_days_use_default']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['location_history_enabled_use_default', 'location_history_min_distance_use_default']);
        });
        Schema::dropIfExists('app_settings');
    }
}
