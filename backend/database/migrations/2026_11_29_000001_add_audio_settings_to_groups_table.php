<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddAudioSettingsToGroupsTable extends Migration
{
    public function up()
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->unsignedInteger('audio_limit')->nullable();
            $table->unsignedInteger('audio_retention_days')->nullable();
        });
    }

    public function down()
    {
        foreach (['audio_limit', 'audio_retention_days'] as $column) {
            DB::statement("ALTER TABLE groups DROP COLUMN {$column}");
        }
    }
}
