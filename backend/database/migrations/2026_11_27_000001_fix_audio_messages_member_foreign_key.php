<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FixAudioMessagesMemberForeignKey extends Migration
{
    public $withinTransaction = false;

    public function up()
    {
        if (!Schema::hasTable('audio_messages') || !Schema::hasTable('group_members')) {
            return;
        }

        if (!$this->pointsToMembersTable()) {
            return;
        }

        Schema::disableForeignKeyConstraints();

        try {
            $validMemberIds = DB::table('group_members')->pluck('id')
                ->map(function ($id) {
                    return (int) $id;
                })->all();

            $rows = DB::table('audio_messages')->get()
                ->filter(function ($row) use ($validMemberIds) {
                    return in_array((int) $row->member_id, $validMemberIds, true);
                })
                ->map(function ($row) {
                    return (array) $row;
                })->all();

            Schema::create('audio_messages_fixed', function (Blueprint $table) {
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

            if (!empty($rows)) {
                DB::table('audio_messages_fixed')->insert($rows);
            }

            Schema::drop('audio_messages');
            Schema::rename('audio_messages_fixed', 'audio_messages');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down()
    {
        //
    }

    private function pointsToMembersTable()
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            foreach (DB::select('PRAGMA foreign_key_list(audio_messages)') as $foreignKey) {
                if ($foreignKey->from === 'member_id' && $foreignKey->table === 'members') {
                    return true;
                }
            }

            return false;
        }

        if ($driver === 'mysql') {
            return DB::select(
                'select 1 from information_schema.KEY_COLUMN_USAGE
                 where TABLE_SCHEMA = ? and TABLE_NAME = ? and COLUMN_NAME = ? and REFERENCED_TABLE_NAME = ?
                 limit 1',
                [DB::connection()->getDatabaseName(), 'audio_messages', 'member_id', 'members']
            ) !== [];
        }

        return false;
    }
}
