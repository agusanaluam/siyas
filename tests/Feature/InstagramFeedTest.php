<?php

namespace Tests\Feature;

use App\Models\InstagramPost;
use App\Models\InstagramSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstagramFeedTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'level' => 'administrator']);
    }

    public function test_successful_sync_upserts_supported_posts_and_removes_stale_posts(): void
    {
        $setting = InstagramSetting::singleton();
        $setting->update(['instagram_user_id' => '123', 'access_token' => 'secret-token', 'enabled' => true, 'max_posts' => 6]);
        InstagramPost::create(['instagram_id' => 'stale', 'media_type' => 'IMAGE', 'media_url' => 'https://example.test/old.jpg', 'permalink' => 'https://instagram.com/p/old', 'posted_at' => now()->subDay()]);
        Http::fake(['*' => Http::response(['data' => [[
            'id' => 'new-id', 'caption' => 'Caption', 'media_type' => 'VIDEO',
            'media_url' => 'https://example.test/video.mp4', 'thumbnail_url' => 'https://example.test/thumb.jpg',
            'permalink' => 'https://instagram.com/p/new', 'timestamp' => '2026-12-01T12:00:00+0000',
        ]]], 200)]);

        $this->actingAs($this->admin())->postJson('/api/instagram/sync')->assertOk()->assertJson(['count' => 1]);
        $this->assertDatabaseHas('instagram_posts', ['instagram_id' => 'new-id', 'media_type' => 'VIDEO']);
        $this->assertDatabaseMissing('instagram_posts', ['instagram_id' => 'stale']);
        Http::assertSent(fn ($request) => $request['fields'] === 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp');
    }

    public function test_failed_sync_preserves_existing_posts(): void
    {
        InstagramSetting::singleton()->update(['instagram_user_id' => '123', 'access_token' => 'secret-token', 'enabled' => true]);
        InstagramPost::create(['instagram_id' => 'kept', 'media_type' => 'IMAGE', 'media_url' => 'https://example.test/a.jpg', 'permalink' => 'https://instagram.com/p/a', 'posted_at' => now()]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad token']], 401)]);

        $this->actingAs($this->admin())->postJson('/api/instagram/sync')->assertStatus(502);
        $this->assertDatabaseHas('instagram_posts', ['instagram_id' => 'kept']);
    }

    public function test_settings_never_return_access_token_and_blank_token_keeps_it(): void
    {
        $admin = $this->admin();
        InstagramSetting::singleton()->update(['access_token' => 'top-secret']);
        $this->actingAs($admin)->putJson('/api/instagram/settings', [
            'instagram_user_id' => '123', 'access_token' => '', 'username' => 'siyas',
            'enabled' => true, 'max_posts' => 6, 'api_version' => 'v21.0',
        ])->assertOk()->assertJson(['has_access_token' => true])->assertJsonMissing(['access_token' => 'top-secret']);
        $this->assertSame('top-secret', InstagramSetting::first()->access_token);
        $this->actingAs($admin)->getJson('/api/instagram/settings')->assertJsonMissingPath('access_token');
    }

    public function test_public_endpoint_only_returns_cached_posts_when_enabled(): void
    {
        InstagramSetting::singleton()->update(['enabled' => true, 'max_posts' => 1]);
        InstagramPost::create(['instagram_id' => 'public', 'caption' => 'Hello', 'media_type' => 'IMAGE', 'media_url' => 'https://example.test/a.jpg', 'permalink' => 'https://instagram.com/p/a', 'posted_at' => now()]);
        $this->getJson('/api/instagram/posts')->assertOk()->assertJsonPath('data.0.instagram_id', 'public');
    }

    public function test_non_admin_cannot_manage_instagram(): void
    {
        $user = User::create(['name' => 'User', 'email' => 'user@example.test', 'password' => 'password', 'level' => 'volunteer']);
        $this->actingAs($user)->getJson('/api/instagram/settings')->assertForbidden();
    }
}
