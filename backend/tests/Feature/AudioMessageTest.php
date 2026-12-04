<?php

namespace Tests\Feature;

use App\Models\AudioMessage;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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

    private function asAdmin()
    {
        return $this->withSession(['admin_authenticated' => true]);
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
        $user = User::create([
            'unique_code' => 'owner-code',
            'name' => 'سارا',
            'phone' => '09120000000',
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);
        $group = Group::create(['name' => 'گروه تست', 'code' => '1234', 'owner_user_id' => $user->id]);
        $member = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'name' => 'سارا',
            'status' => 'accepted',
            'token' => 'token-' . uniqid('', true),
            'color' => '#7a1f8c',
            'last_seen_at' => now(),
        ]);
        Auth::login($user);

        $this->as($member)->get(route('map.page', [], false))
            ->assertStatus(200)
            ->assertSee('id="voice-panel" class="collapsed"', false)
            ->assertSee('id="voice-autoplay" data-mode="auto"', false)
            ->assertSee('حالت پخش صوت: خودکار');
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

    public function test_sender_can_delete_their_audio_and_file()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $sender = $this->member($group, 'سارا');
        $message = $this->message($group, $sender, now());
        Storage::disk('uploads')->put($message->path, 'fake-audio');

        $this->as($sender)->deleteJson(route('group.audio.destroy', [$group, $message], false))
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        Storage::disk('uploads')->assertMissing($message->path);
        $this->assertDatabaseMissing('audio_messages', ['id' => $message->id]);
    }

    public function test_other_member_cannot_delete_audio()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $sender = $this->member($group, 'سارا');
        $other = $this->member($group, 'علی');
        $message = $this->message($group, $sender, now());
        Storage::disk('uploads')->put($message->path, 'fake-audio');

        $this->as($other)->deleteJson(route('group.audio.destroy', [$group, $message], false))
            ->assertStatus(403);

        Storage::disk('uploads')->assertExists($message->path);
        $this->assertDatabaseHas('audio_messages', ['id' => $message->id]);
    }

    public function test_member_from_another_group_cannot_delete_audio()
    {
        Storage::fake('uploads');

        $group = $this->group('1111');
        $sender = $this->member($group, 'سارا');
        $stranger = $this->member($this->group('2222'), 'غریبه');
        $message = $this->message($group, $sender, now());
        Storage::disk('uploads')->put($message->path, 'fake-audio');

        $this->as($stranger)->deleteJson(route('group.audio.destroy', [$group, $message], false))
            ->assertStatus(401);

        Storage::disk('uploads')->assertExists($message->path);
        $this->assertDatabaseHas('audio_messages', ['id' => $message->id]);
    }

    public function test_admin_can_delete_one_audio()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $sender = $this->member($group, 'سارا');
        $message = $this->message($group, $sender, now());
        Storage::disk('uploads')->put($message->path, 'fake-audio');

        $this->asAdmin()->delete(route('admin.groups.audios.destroy', [$group, $message], false))
            ->assertRedirect(route('admin.groups.audios', $group, false));

        Storage::disk('uploads')->assertMissing($message->path);
        $this->assertDatabaseMissing('audio_messages', ['id' => $message->id]);
    }

    public function test_admin_can_delete_all_audios()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $sender = $this->member($group, 'سارا');
        $first = $this->message($group, $sender, now());
        $second = AudioMessage::create([
            'group_id' => $group->id,
            'member_id' => $sender->id,
            'filename' => 'second.webm',
            'path' => 'audio/second.webm',
            'mime' => 'audio/webm',
            'size' => 10,
            'sent_at' => now(),
        ]);
        Storage::disk('uploads')->put($first->path, 'fake-audio');
        Storage::disk('uploads')->put($second->path, 'fake-audio');

        $this->asAdmin()->delete(route('admin.groups.audios.destroy-all', $group, false))
            ->assertRedirect(route('admin.groups.audios', $group, false));

        Storage::disk('uploads')->assertMissing($first->path);
        Storage::disk('uploads')->assertMissing($second->path);
        $this->assertDatabaseCount('audio_messages', 0);
    }

    public function test_admin_audio_routes_require_admin_session()
    {
        $group = $this->group();

        $this->get(route('admin.groups.audios', $group, false))
            ->assertRedirect('/admin-trsguiv/login');
        $this->delete(route('admin.groups.audios.destroy-all', $group, false))
            ->assertRedirect('/admin-trsguiv/login');
    }

    public function test_admin_can_update_audio_settings()
    {
        $group = $this->group();

        $this->asAdmin()->put(route('admin.groups.update', $group, false), [
            'name' => $group->name,
            'code' => $group->code,
            'audio_limit_use_default' => 0,
            'audio_limit' => 5,
            'audio_retention_days_use_default' => 0,
            'audio_retention_days' => 10,
        ])->assertRedirect('/admin-trsguiv');

        $this->assertDatabaseHas('groups', [
            'id' => $group->id,
            'audio_limit' => 5,
            'audio_retention_days' => 10,
        ]);
    }

    public function test_audio_limit_prunes_oldest_message_on_upload()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $group->forceFill(['audio_limit' => 1, 'audio_limit_use_default' => false])->save();
        $sender = $this->member($group, 'سارا');
        $old = $this->message($group, $sender, now()->subMinute());
        Storage::disk('uploads')->put($old->path, 'fake-audio');

        $this->as($sender)->post(route('group.audio.upload', $group, false), [
            'audio' => $this->webmFile(),
        ])->assertStatus(201);

        $this->assertDatabaseMissing('audio_messages', ['id' => $old->id]);
        Storage::disk('uploads')->assertMissing($old->path);
        $this->assertSame(1, AudioMessage::where('group_id', $group->id)->count());
    }

    public function test_retention_days_prunes_old_message_on_upload()
    {
        Storage::fake('uploads');

        $group = $this->group();
        $group->forceFill(['audio_retention_days' => 1, 'audio_retention_days_use_default' => false])->save();
        $sender = $this->member($group, 'سارا');
        $old = $this->message($group, $sender, now()->subDays(5));
        Storage::disk('uploads')->put($old->path, 'fake-audio');

        $this->as($sender)->post(route('group.audio.upload', $group, false), [
            'audio' => $this->webmFile(),
        ])->assertStatus(201);

        $this->assertDatabaseMissing('audio_messages', ['id' => $old->id]);
        Storage::disk('uploads')->assertMissing($old->path);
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
