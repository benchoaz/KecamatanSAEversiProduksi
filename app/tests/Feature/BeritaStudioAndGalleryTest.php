<?php

namespace Tests\Feature;

use App\Jobs\RenderShortVideoJob;
use App\Models\Berita;
use App\Models\SocialVideoRender;
use App\Models\UmkmBlastCampaign;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BeritaStudioAndGalleryTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_berita_studio';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Queue::fake();
        $this->withoutMiddleware();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('public_url')->nullable();
            $table->boolean('is_umkm_ai_active')->default(false);
            $table->string('umkm_ai_key')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('nama_role')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap')->nullable();
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamps();
        });
        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->unique();
            $table->text('ringkasan')->nullable();
            $table->longText('konten')->nullable();
            $table->string('kategori')->nullable();
            $table->string('thumbnail')->nullable();
            $table->string('social_video_path')->nullable();
            $table->timestamp('social_video_delete_at')->nullable();
            $table->json('gallery_images')->nullable();
            $table->json('five_w_one_h')->nullable();
            $table->json('social_captions')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('umkm_id')->nullable();
            $table->string('title');
            $table->string('status')->default('draft');
            $table->string('poster_square_path')->nullable();
            $table->string('poster_vertical_path')->nullable();
            $table->string('social_video_path')->nullable();
            $table->json('captions')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2027_01_02_100000_create_social_audio_and_video_tables.php');
        $migration->up();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $superRoleId = DB::table('roles')->insertGetId([
            'name' => 'Super Admin',
            'nama_role' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        $this->admin = User::create([
            'nama_lengkap' => 'Admin Humas',
            'username' => 'admin_berita_test',
            'password' => Hash::make('secret123'),
            'role_id' => $superRoleId,
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_studio_bootstrap_and_render_dispatch_for_berita(): void
    {
        Storage::disk('public')->put('berita/gallery/f1.jpg', 'img1');
        Storage::disk('public')->put('berita/gallery/f2.jpg', 'img2');

        $berita = Berita::create([
            'judul' => 'Peninjauan Jalan Desa',
            'slug' => 'peninjauan-jalan-desa',
            'ringkasan' => 'Peninjauan progres pembangunan jalan.',
            'konten' => '<p>Kegiatan peninjauan berjalan lancar.</p>',
            'kategori' => 'Pembangunan',
            'gallery_images' => ['berita/gallery/f1.jpg', 'berita/gallery/f2.jpg'],
            'status' => 'draft',
            'author_id' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->getJson(route('kecamatan.social-studio.video.bootstrap', ['type' => 'berita', 'id' => $berita->id]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'media');

        $res = $this->actingAs($this->admin)->postJson(route('kecamatan.social-studio.video.render', ['type' => 'berita', 'id' => $berita->id]), [
            'mode' => 'montage_beat',
            'slides' => [
                ['kind' => 'image', 'path' => 'berita/gallery/f1.jpg'],
                ['kind' => 'image', 'path' => 'berita/gallery/f2.jpg'],
            ],
            'audio' => [
                'bgm_start_offset_sec' => 5.0,
                'bgm_volume_db' => -14.0,
                'clip_audio_mode' => 'mute',
                'fade_out_sec' => 1.5,
                'voice_source' => 'none',
            ],
        ]);

        $res->assertStatus(202)->assertJsonPath('render.status', SocialVideoRender::STATUS_QUEUED);
        Queue::assertPushedOn('video_render', RenderShortVideoJob::class);
    }

    public function test_studio_enforces_cross_module_authorization_and_audio_path_whitelist(): void
    {
        Storage::disk('public')->put('berita/gallery/f1.jpg', 'img1');
        $berita = Berita::create([
            'judul' => 'Uji Akses Studio',
            'slug' => 'uji-akses-studio',
            'konten' => '<p>Test</p>',
            'kategori' => 'Umum',
            'gallery_images' => ['berita/gallery/f1.jpg'],
            'status' => 'draft',
            'author_id' => $this->admin->id,
        ]);
        $camp = UmkmBlastCampaign::create([
            'title' => 'UMKM Test',
            'status' => 'draft',
        ]);

        $umkmPermId = DB::table('permissions')->insertGetId(['name' => 'view_umkm', 'guard_name' => 'web']);
        $beritaPermId = DB::table('permissions')->insertGetId(['name' => 'view_berita', 'guard_name' => 'web']);
        $umkmRoleId = DB::table('roles')->insertGetId(['name' => 'umkm_admin', 'nama_role' => 'umkm_admin', 'guard_name' => 'web']);
        $beritaRoleId = DB::table('roles')->insertGetId(['name' => 'berita_only', 'nama_role' => 'berita_only', 'guard_name' => 'web']);

        $umkmUser = User::create([
            'nama_lengkap' => 'Op UMKM',
            'username' => 'op_umkm_only',
            'password' => Hash::make('secret123'),
            'role_id' => $umkmRoleId,
            'status' => 'aktif',
        ]);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $umkmPermId,
            'model_type' => User::class,
            'model_id' => $umkmUser->id,
        ]);

        $beritaUser = User::create([
            'nama_lengkap' => 'Op Berita',
            'username' => 'op_berita_only',
            'password' => Hash::make('secret123'),
            'role_id' => $beritaRoleId,
            'status' => 'aktif',
        ]);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $beritaPermId,
            'model_type' => User::class,
            'model_id' => $beritaUser->id,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($umkmUser)
            ->getJson(route('kecamatan.social-studio.video.bootstrap', ['type' => 'berita', 'id' => $berita->id]))
            ->assertForbidden();

        $this->actingAs($beritaUser)
            ->getJson(route('kecamatan.social-studio.video.bootstrap', ['type' => 'umkm', 'id' => $camp->id]))
            ->assertForbidden();

        // Status endpoint checks entity domain permission
        $beritaRender = SocialVideoRender::create([
            'renderable_type' => Berita::class,
            'renderable_id' => $berita->id,
            'mode' => 'montage_beat',
            'status' => SocialVideoRender::STATUS_QUEUED,
        ]);
        $this->actingAs($umkmUser)
            ->getJson(route('kecamatan.social-studio.video.status', ['renderId' => $beritaRender->id]))
            ->assertForbidden();

        // Invalid bgm_path rejected with 422
        $this->actingAs($this->admin)
            ->postJson(route('kecamatan.social-studio.video.render', ['type' => 'berita', 'id' => $berita->id]), [
                'mode' => 'montage_beat',
                'slides' => [['kind' => 'image', 'path' => 'berita/gallery/f1.jpg']],
                'audio' => ['bgm_path' => 'private/secret.mp3'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Invalid voice_path rejected with 422
        $this->actingAs($this->admin)
            ->postJson(route('kecamatan.social-studio.video.render', ['type' => 'berita', 'id' => $berita->id]), [
                'mode' => 'montage_beat',
                'slides' => [['kind' => 'image', 'path' => 'berita/gallery/f1.jpg']],
                'audio' => ['voice_path' => '../etc/passwd'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
