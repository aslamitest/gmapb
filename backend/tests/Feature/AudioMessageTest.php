<?php

namespace Tests\Feature;

use App\Models\AudioMessage;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AudioMessageTest extends TestCase
{
    use RefreshDatabase;

    private function group(string $code = '1234'): Group
    {
        return Group::create(['name' => 'گروه تست', 'code' => $code]);
    }

    private function member(Group $group, string $name): GroupMember
    {
        return GroupMember::create([
            'group_id' => $group->id,
            'name' => $name,
            'token' => 'token-' . uniqid('', true),
            'color' => '#7a1f8c',
            'last_seen_at' => now(),
        ]);
    }

    private function as(GroupMember $member)
    {
        return $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ]);
    }

    private function webmFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'recording.webm',
            hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d')
        );
    }

    private function message(Group $group, GroupMember $member, $sentAt): AudioMessage
    {
        return AudioMessage::create([
            'group_id' => $group->id,
            'member_id' => $member->id,
            'filename' => 'recording.webm',
            'path' => 'audio/recording.webm',
            'mime' => 'audio/webm',
            'size' => 10,
            'sent_at' => $sentAt,
        ]);
    }

    public function test_map_page_starts_with_collapsed_voice_panel()
    {
        $group = $this->group();
        $member = $this->member($group, 'سارا');

        $this->as($member)->get(route('map', $group, false))
            ->assertStatus(200)
            ->assertSee('id="voice-panel" class="collapsed"', false);
    }

    public function test_member_can_upload_audio_for_their_group()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $member = $this->member($group, 'سارا');

        $response = $this->as($member)->post(route('group.audio.upload', $group, false), [
            'audio' => $this->webmFile(),
        ]);

        $response->assertStatus(201)->assertJsonStructure(['name', 'path', 'url', 'mime']);
        $name = $response->json('name');

        Storage::disk('uploads')->assertExists('audio/' . $name);
        $this->assertDatabaseHas('audio_messages', [
            'group_id' => $group->id,
            'member_id' => $member->id,
            'filename' => $name,
            'path' => 'audio/' . $name,
        ]);
    }

    public function test_member_cannot_upload_to_another_group()
    {
        $group = $this->group('1111');
        $otherGroup = $this->group('2222');
        $member = $this->member($otherGroup, 'علی');

        $this->as($member)->post(route('group.audio.upload', $group, false), [
            'audio' => $this->webmFile(),
        ])->assertStatus(401);

        $this->assertDatabaseCount('audio_messages', 0);
    }

    public function test_index_returns_only_other_members_messages_newer_than_since()
    {
        $group = $this->group();
        $sender = $this->member($group, 'ارسالکننده');
        $listener = $this->member($group, 'شنونده');

        $this->message($group, $sender, now()->subMinutes(5));
        $new = $this->message($group, $sender, now()->subMinute());
        $this->message($group, $listener, now());

        $since = urlencode(now()->subMinutes(2)->toIso8601String());

        $this->as($listener)
            ->getJson(route('group.audio.index', $group, false) . '?since=' . $since)
            ->assertStatus(200)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $new->id)
            ->assertJsonPath('messages.0.member_name', 'ارسالکننده');
    }

    public function test_all_returns_group_audio_with_sender_names()
    {
        $group = $this->group();
        $sender = $this->member($group, 'سارا');
        $message = $this->message($group, $sender, now());

        $this->as($sender)->getJson(route('group.audio.all', $group, false))
            ->assertStatus(200)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $message->id)
            ->assertJsonPath('messages.0.member_name', 'سارا');
    }

    public function test_serve_streams_audio_only_to_group_members()
    {
        $group = $this->group();
        $member = $this->member($group, 'سارا');
        $stranger = $this->member($this->group('9999'), 'غریبه');

        $name = 'test-' . uniqid('', true) . '.webm';
        $path = 'audio/' . $name;
        Storage::disk('uploads')->put($path, 'fake-audio');

        $message = AudioMessage::create([
            'group_id' => $group->id,
            'member_id' => $member->id,
            'filename' => $name,
            'path' => $path,
            'mime' => 'audio/webm',
            'size' => 10,
            'sent_at' => now(),
        ]);

        try {
            $this->as($member)->get(route('group.audio.serve', [$group, $message], false))
                ->assertStatus(200)
                ->assertHeader('Content-Type', 'audio/webm');

            $this->as($stranger)->get(route('group.audio.serve', [$group, $message], false))
                ->assertStatus(404);
        } finally {
            Storage::disk('uploads')->delete($path);
        }
    }

    public function test_repair_migration_repoints_existing_audio_messages_to_group_members()
    {
        require_once database_path('migrations/2026_11_27_000001_fix_audio_messages_member_foreign_key.php');

        $group = $this->group();
        $member = $this->member($group, 'سارا');

        Schema::drop('audio_messages');
        Schema::create('members', function (Blueprint $table) {
            $table->id();
        });
        DB::table('members')->insert(['id' => $member->id]);
        Schema::create('audio_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('filename');
            $table->string('path');
            $table->string('mime')->default('audio/webm');
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'sent_at']);
            $table->index(['member_id', 'sent_at']);
        });

        $old = $this->message($group, $member, now()->subMinute());

        (new \FixAudioMessagesMemberForeignKey)->up();

        $memberKey = collect(DB::select('PRAGMA foreign_key_list(audio_messages)'))
            ->first(function ($foreignKey) {
                return $foreignKey->from === 'member_id';
            });

        $this->assertNotNull($memberKey);
        $this->assertSame('group_members', $memberKey->table);
        $this->assertDatabaseHas('audio_messages', ['id' => $old->id, 'member_id' => $member->id]);
    }
}
