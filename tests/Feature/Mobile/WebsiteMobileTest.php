<?php

namespace Tests\Feature\Mobile;

use App\Models\{LandingNews, LandingPageSetting, LandingProgram, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class WebsiteMobileTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_only_exposes_published_news_and_active_content(): void
    {
        LandingPageSetting::create(['key' => 'hero_title', 'value' => 'Sekolah Contoh', 'group' => 'hero']);
        LandingProgram::create(['title' => 'Program Aktif', 'slug' => 'program-aktif', 'is_active' => true]);
        LandingProgram::create(['title' => 'Program Rahasia', 'slug' => 'program-rahasia', 'is_active' => false]);
        LandingNews::create([
            'title' => 'Berita Terbit',
            'slug' => 'berita-terbit',
            'category' => 'Berita',
            'content' => 'Isi publik',
            'status' => 'published',
            'published_at' => now(),
        ]);
        LandingNews::create([
            'title' => 'Berita Draf',
            'slug' => 'berita-draf',
            'category' => 'Berita',
            'content' => 'Isi draf',
            'status' => 'draft',
        ]);

        $this->getJson('/api/v1/mobile/website')
            ->assertOk()
            ->assertJsonPath('data.programs.0.title', 'Program Aktif')
            ->assertJsonMissingPath('data.programs.1.title', 'Program Rahasia')
            ->assertJsonFragment(['title' => 'Berita Terbit'])
            ->assertJsonMissing(['title' => 'Berita Draf']);
    }

    public function test_public_news_list_filters_and_hides_drafts(): void
    {
        LandingNews::create([
            'title' => 'Kegiatan Olahraga',
            'slug' => 'kegiatan-olahraga',
            'category' => 'Kegiatan',
            'content' => 'Isi publik',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
        LandingNews::create([
            'title' => 'Berita Rahasia',
            'slug' => 'berita-rahasia',
            'category' => 'Berita',
            'content' => 'Isi draf',
            'status' => 'draft',
        ]);

        $this->getJson('/api/v1/mobile/website/news')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Kegiatan Olahraga')
            ->assertJsonMissing(['title' => 'Berita Rahasia']);

        $this->getJson('/api/v1/mobile/website/news?q=olahraga')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Kegiatan Olahraga')
            ->assertJsonMissing(['title' => 'Berita Rahasia']);

        $this->getJson('/api/v1/mobile/website/news/berita-rahasia')
            ->assertNotFound();
    }

    public function test_public_news_detail_increments_views_and_shows_public_content(): void
    {
        $author = User::factory()->create();
        LandingNews::create([
            'title' => 'Berita Publik',
            'slug' => 'berita-publik',
            'category' => 'Berita',
            'excerpt' => 'Ringkasan',
            'content' => 'Isi berita publik',
            'status' => 'published',
            'published_at' => now(),
            'author_id' => $author->id,
        ]);

        $this->getJson('/api/v1/mobile/website/news/berita-publik')
            ->assertOk()
            ->assertJsonPath('data.title', 'Berita Publik')
            ->assertJsonPath('data.content', 'Isi berita publik')
            ->assertJsonPath('data.author_name', $author->name)
            ->assertJsonPath('data.views', 1);

        $this->assertDatabaseHas('landing_news', ['slug' => 'berita-publik', 'views' => 1]);
    }

    public function test_admin_can_crud_content_and_publish_or_archive_it(): void
    {
        $admin = $this->operator(['website.content.manage']);

        $this->actingAs($admin)
            ->postJson('/api/v1/mobile/website/admin/content/program', [
                'title' => 'Program Baru',
                'icon' => 'book',
                'summary' => 'Ringkasan',
                'description' => 'Deskripsi lengkap',
                'is_active' => true,
                'featured' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.item.type', 'program')
            ->assertJsonPath('data.item.image_url', null);

        $program = LandingProgram::firstOrFail();
        $this->assertStringStartsWith('program-baru-', $program->slug);
        $this->assertTrue($program->is_active);
        $this->assertTrue($program->featured);

        $this->actingAs($admin)
            ->getJson('/api/v1/mobile/website/admin/content/program')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Program Baru');

        $this->actingAs($admin)
            ->putJson("/api/v1/mobile/website/admin/content/program/{$program->id}", [
                'title' => 'Program Baru Diperbarui',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.item.title', 'Program Baru Diperbarui')
            ->assertJsonPath('data.item.is_active', false);

        $this->actingAs($admin)
            ->postJson("/api/v1/mobile/website/admin/content/program/{$program->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.item.is_active', true);

        $this->actingAs($admin)
            ->postJson("/api/v1/mobile/website/admin/content/program/{$program->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.item.is_active', false);

        $this->actingAs($admin)
            ->postJson("/api/v1/mobile/website/admin/content/news", [
                'title' => 'Berita Baru',
                'category' => 'Berita',
                'content' => 'Isi berita',
                'status' => 'draft',
            ])
            ->assertCreated()
            ->assertJsonPath('data.item.status', 'draft');

        $news = LandingNews::firstOrFail();
        $this->assertNotNull($news->author_id);

        $this->actingAs($admin)
            ->postJson("/api/v1/mobile/website/admin/content/news/{$news->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.item.status', 'published')
            ->assertJsonPath('data.item.published_at', fn ($value) => ! is_null($value));

        $this->actingAs($admin)
            ->postJson("/api/v1/mobile/website/admin/content/news/{$news->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.item.status', 'draft');
    }

    public function test_admin_can_upload_public_image_and_rejects_invalid_mime(): void
    {
        Storage::fake('public');
        $admin = $this->operator(['website.content.manage']);

        $this->actingAs($admin)->post('/api/v1/mobile/website/admin/content/program', [
                'title' => 'Program dengan Gambar',
                'icon' => 'book',
                'image' => UploadedFile::fake()->image('program.jpg', 800, 600),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.item.type', 'program')
            ->assertJsonPath('data.item.image_url', fn ($value) => str_contains((string) $value, '/storage/'));

        $program = LandingProgram::firstOrFail();
        Storage::disk('public')->assertExists($program->image);

        $this->actingAs($admin)->post('/api/v1/mobile/website/admin/content/facility', [
            'name' => 'Fasilitas',
            'image' => UploadedFile::fake()->create('document.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors(['image']);
    }

    public function test_admin_settings_can_be_updated_and_read(): void
    {
        Storage::fake('public');
        $admin = $this->operator(['website.content.manage', 'website.settings.view', 'website.settings.update']);

        $this->actingAs($admin)
            ->putJson('/api/v1/mobile/website/admin/settings', [
                'group' => 'hero',
                'values' => ['hero_title' => 'Judul Baru'],
                'hero_image' => UploadedFile::fake()->image('hero.jpg', 1200, 600),
            ])
            ->assertOk()
            ->assertJsonPath('data.values.hero_title', 'Judul Baru');

        $this->assertDatabaseHas('landing_page_settings', ['key' => 'hero_title', 'value' => 'Judul Baru']);
        Storage::disk('public')->assertExists(LandingPageSetting::where('key', 'hero_image')->value('value'));

        $this->actingAs($admin)
            ->getJson('/api/v1/mobile/website/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.values.hero_title', 'Judul Baru')
            ->assertJsonPath('data.groups.hero.label', 'Halaman depan');
    }

    public function test_admin_content_creation_validation_rejects_empty_fields(): void
    {
        $editor = $this->operator(['website.content.manage']);

        $this->actingAs($editor)
            ->postJson('/api/v1/mobile/website/admin/content/program', [
                'title' => '',
                'icon' => '',
                'summary' => '',
                'description' => '',
                'is_active' => true,
                'featured' => false,
            ])
            ->assertJsonValidationErrors(['title']);

        $this->assertDatabaseCount('landing_programs', 0);
    }

    public function test_non_admin_and_guest_are_rejected(): void
    {
        $guest = $this->getJson('/api/v1/mobile/website/admin/content/program')->assertUnauthorized();

        $member = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($member)
            ->getJson('/api/v1/mobile/website/admin/content/program')
            ->assertForbidden();
    }

    private function operator(array $permissions): User
    {
        $user = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }

        return $user;
    }
}