<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddRouteToGroupsTable extends Migration
{
    public function up()
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('route_rev', 32)->nullable();
            $table->text('route_points')->nullable();
            $table->text('route_geom')->nullable();
            $table->double('route_distance')->nullable();
            $table->double('route_duration')->nullable();
            $table->unsignedBigInteger('route_set_by')->nullable();
            $table->string('route_set_name', 100)->nullable();
            $table->timestamp('route_set_at')->nullable();
        });
    }

    public function down()
    {
        // dropColumn روی SQLite به doctrine/dbal نیاز دارد که در این پروژه نصب نیست،
        // پس از ALTER TABLE ... DROP COLUMN خودِ SQLite (نسخه‌ی 3.35 به بعد) استفاده می‌کنیم.
        foreach ([
            'route_rev',
            'route_points',
            'route_geom',
            'route_distance',
            'route_duration',
            'route_set_by',
            'route_set_name',
            'route_set_at',
        ] as $column) {
            DB::statement("ALTER TABLE groups DROP COLUMN {$column}");
        }
    }
}
