<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddLocationSyncIntervalToAppSettings extends Migration
{
    public function up()
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->unsignedInteger('location_sync_interval')->default(10)->after('default_location_history_min_distance');
        });

        DB::table('app_settings')->update(['location_sync_interval' => 10]);
    }

    public function down()
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('location_sync_interval');
        });
    }
}
