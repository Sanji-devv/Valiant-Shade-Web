<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create([
            'email' => 'admin@valiantshade.com',
            'name' => 'Guild Master',
            'role' => 'ADMIN',
        ]);
    }

    public function test_newspaper_submission_picker_includes_project_news_categories(): void
    {
        $picker = view('web.partials.news-type-picker', ['noDefault' => true])->render();

        foreach ([
            'royal_news' => 'Kraliyet Haberleri',
            'guild_news' => 'Lonca Haberleri',
            'local_news' => 'Yerel Haberler',
            'gossip_whispers' => 'Söylentiler ve dedikodular',
            'expedition_reports' => 'Sefer ve görevler',
            'death_memorial' => 'Ölüm ve anma',
            'assassination_treason' => 'Suikast ve İhanet',
            'mystery_prophecy' => 'Gizem ve Kehanet',
        ] as $type => $label) {
            $this->assertStringContainsString('data-type="'.$type.'"', $picker);
            $this->assertStringContainsString($label, $picker);
        }
    }

    public function test_news_page_is_accessible(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/news');
        $response->assertStatus(200);
        $response->assertSee('Lonca Haberleri &amp; Duyuru Yönetimi', false);
        $response->assertSee('href="'.\App\Support\PublicSiteUrls::gazette('/son-sayi').'"', false);
    }

    public function test_category_counts_and_filters_use_news_types_not_ids(): void
    {
        $attributes = [
            'status' => 'published',
            'description' => 'Filtre sayacı testi.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
            'is_active' => true,
        ];
        News::create([...$attributes, 'title' => 'Yerel haber', 'category' => 'Yerel Haberler', 'news_type' => 'local_news']);
        News::create([...$attributes, 'title' => 'Eski söylenti', 'category' => 'Kraliyet Söylentisi', 'news_type' => 'royal_rumor']);
        News::create([...$attributes, 'title' => 'Kategori söylentisi', 'category' => 'Dedikodu', 'news_type' => null]);
        News::create([...$attributes, 'title' => 'Anma haberi', 'category' => 'Yerel Haberler', 'news_type' => 'death_memorial']);

        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/news');
        $response->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);

        foreach (['all' => 4, 'casualties' => 1, 'rumors' => 2, 'assassination' => 0, 'expedition' => 0, 'council' => 0] as $category => $count) {
            $nodes = $xpath->query("//button[@data-cat='$category']//span[contains(@class, 'news-filter-count')]");
            $this->assertSame((string) $count, trim($nodes->item(0)->textContent));
        }

        $this->assertSame(2, $xpath->query("//*[@data-cat-type='rumors']")->length);
        $this->assertSame(1, $xpath->query("//*[@data-cat-type='casualties']")->length);

        $filtered = $this->actingAs($this->user)->get('/valiant-shade/pages/news?category=rumors');
        $filtered->assertOk();
        $this->assertSame(['Eski söylenti', 'Kategori söylentisi'], $filtered->viewData('news')->pluck('title')->sort()->values()->all());
    }

    public function test_turkish_sample_news_is_valid_utf8_and_reaches_the_page_script(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['locale' => 'tr'])
            ->get('/valiant-shade/pages/news');

        $response->assertOk()
            ->assertSee('Gölge Dehlizleri Seferinde Ağır Kayıp')
            ->assertSee('const masterNewsStore = [', false);

        $news = $response->viewData('allNewsJson');
        $this->assertNotEmpty(json_encode($news, JSON_THROW_ON_ERROR));
        $this->assertStringContainsString('Şehit Düştü', $news->first()['title']);
    }

    public function test_single_news_address_opens_the_story_on_the_news_page(): void
    {
        $news = News::create([
            'title' => 'Adresle açılan haber',
            'category' => 'Yerel Haberler',
            'status' => 'published',
            'description' => 'Tek haber adresi testi.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'is_active' => true,
        ]);

        $this->actingAs($this->user)->get(route('valiant-shade.pages-news.show', $news->id))
            ->assertRedirect(route('valiant-shade.pages-news').'#news-'.$news->id);
        $this->actingAs($this->user)->get(route('valiant-shade.pages-news.show', 999999))
            ->assertRedirect(route('valiant-shade.pages-news'));
    }

    public function test_whisper_form_can_submit_to_the_open_issue(): void
    {
        $page = $this->actingAs($this->user)->get('/valiant-shade/pages/news')->assertOk();
        $issueId = $page->viewData('whisperIssueId');
        $page->assertSee('const newsWhisperIssueId = '.$issueId.';', false);

        $this->postJson(route('api.public.news.submit'), [
            'title' => 'Handa duyulan tuhaf fısıltı',
            'news_type' => 'gossip_whispers',
            'description' => 'Gece yarısı handa üç yabancı lonca kasasını konuşuyordu.',
            'gazette_issue_id' => $issueId,
            'anonymous' => true,
        ])->assertCreated()->assertJsonPath('success', true);
    }

    public function test_members_only_see_the_news_actions_they_may_use(): void
    {
        News::create([
            'title' => 'Bekleyen gönderi başlığı',
            'category' => 'Dedikodu',
            'status' => 'pending',
            'description' => 'Üyeler bu gönderiyi reddedemez.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'is_active' => false,
        ]);
        $member = User::factory()->create(['role' => 'PLAYER']);

        $this->actingAs($member)->get('/valiant-shade/pages/news')
            ->assertOk()
            ->assertDontSee('/reject"', false)
            ->assertDontSee('data-news-edit="', false)
            ->assertDontSee('data-news-delete="', false)
            ->assertDontSee('id="newsEditModal"', false);
        $this->actingAs($this->user)->get('/valiant-shade/pages/news')
            ->assertOk()
            ->assertSee('/reject"', false)
            ->assertSee('data-news-edit="', false);
    }

    public function test_can_create_news(): void
    {
        $payload = [
            'title' => 'Cenaze Merasimi: Düşen Kahramanlara Veda',
            'category' => 'Anma & Taziye',
            'badge_color' => 'dark',
            'category_icon' => 'icon-base ti tabler-candle',
            'tag' => 'Onur Töreni',
            'tag_icon' => 'icon-base ti tabler-shield-heart',
            'date_text' => 'Bugün',
            'description' => 'Loncamızın cesur savaşçıları şan ve şerefle anıldı.',
            'image_preset' => 'static/valiant-shade/assets/img/gazete/image/heroes_funeral.jpg',
            'button_text' => 'Taziye Defteri',
            'button_url' => '/valiant-shade/pages/news',
            'button_color' => 'secondary',
            'button_icon' => 'icon-base ti tabler-heart-handshake',
            'location_badge' => 'Kahramanlar Mezarlığı',
            'order' => 1,
            'is_active' => 1,
            'stats' => [
                ['label' => 'Miras', 'value' => 'Ebedi', 'color' => 'text-warning'],
                ['label' => 'Katılım', 'value' => 'Tüm Lonca', 'color' => 'text-info'],
            ],
        ];

        $response = $this->actingAs($this->user)->post('/valiant-shade/pages/news', $payload);
        $response->assertRedirect('/valiant-shade/pages/news');

        $this->assertDatabaseHas('news', [
            'title' => 'Cenaze Merasimi: Düşen Kahramanlara Veda',
            'category' => 'Anma & Taziye',
        ]);
    }

    public function test_admin_sees_edit_and_delete_on_database_news_cards(): void
    {
        News::create([
            'title' => 'Yönetilebilir Haber Başlığı Uzun',
            'category' => 'Lonca Haberi',
            'status' => 'published',
            'description' => 'Bu haber kartında düzenle ve sil kontrolleri görünmelidir.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/news');
        $response->assertOk();
        $response->assertSee('openEditNewsModal', false);
        $response->assertSee('confirmDeleteNews', false);
        $response->assertSee('tabler-edit', false);
        $response->assertSee('tabler-trash', false);
    }

    public function test_reordering_news_saves_the_requested_order(): void
    {
        $attributes = [
            'category' => 'Lonca Haberi',
            'status' => 'published',
            'description' => 'Sıralama testi.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
            'is_active' => true,
        ];
        $first = News::create([...$attributes, 'title' => 'İlk haber']);
        $second = News::create([...$attributes, 'title' => 'İkinci haber']);

        $this->actingAs($this->user)
            ->postJson(route('valiant-shade.pages-news.reorder'), ['ids' => [$second->id, $first->id]])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(2, (int) $second->fresh()->order);
        $this->assertSame(1, (int) $first->fresh()->order);
    }

    public function test_editorial_reaction_is_recorded_via_news_page_route(): void
    {
        $news = News::create([
            'title' => 'Tepki testi',
            'category' => 'Lonca Haberi',
            'status' => 'published',
            'description' => 'Editör tepkisi testi.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
            'is_active' => true,
        ]);

        $this->actingAs($this->user)
            ->postJson(route('valiant-shade.pages-news.editorial-reaction', $news->id), ['reaction' => 'victory'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(1, \App\ValiantShade\Support\NewsEngagement::reactionMetrics($news->fresh()->stats)['victory']);
    }

    public function test_only_admins_see_the_publish_action_for_pending_news(): void
    {
        $pending = News::create([
            'title' => 'Bekleyen haber için onay görünürlüğü başlığı',
            'category' => 'Lonca Söylentisi',
            'status' => 'pending',
            'description' => 'Bekleyen haber gönderileri yalnızca yönetici için yayınla düğmesi göstermelidir.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'is_active' => false,
        ]);
        $publishUrl = route('valiant-shade.pages-news.approve', $pending->id);

        $this->actingAs($this->user)
            ->get('/valiant-shade/pages/news')
            ->assertOk()
            ->assertSee($publishUrl, false);

        $member = User::factory()->create(['role' => 'PLAYER']);
        $this->actingAs($member)
            ->get('/valiant-shade/pages/news')
            ->assertOk()
            ->assertDontSee($publishUrl, false);
    }

    public function test_non_admin_with_archive_read_permission_cannot_publish_news(): void
    {
        $pending = News::create([
            'title' => 'Arşiv izniyle yayınlanmaması gereken haber',
            'category' => 'Lonca Söylentisi',
            'status' => 'pending',
            'description' => 'Arşiv okuma izni yayın onaylama yetkisi vermemelidir.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'is_active' => false,
        ]);
        $member = User::factory()->create(['role' => 'PLAYER']);
        $member->givePermissionTo(Permission::findOrCreate('archives.read', 'web'));

        $this->actingAs($member)
            ->post(route('valiant-shade.pages-news.approve', $pending->id))
            ->assertForbidden();

        $this->assertDatabaseHas('news', [
            'id' => $pending->id,
            'status' => 'pending',
            'is_active' => false,
        ]);
    }

    public function test_dashboard_displays_news_from_news_table(): void
    {
        News::create([
            'title' => 'Zafer Sancağı Dalgalanıyor',
            'category' => 'Büyük Sefer',
            'badge_color' => 'success',
            'description' => 'Kadim harabeler fethedildi.',
            'image_url' => 'static/valiant-shade/assets/img/gazete/image/heroes_funeral.jpg',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)->get('/valiant-shade');
        $response->assertStatus(200);
        $response->assertSee('guild-news-swiper');
        $response->assertSee('Zafer Sancağı Dalgalanıyor');
    

    }

    public function test_news_edit_modal_supports_custom_image_upload(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/news');
        $response->assertOk();
        $response->assertSee('name="custom_image"', false);
        $response->assertSee('multipart/form-data', false);
        $preset = 'static/valiant-shade/assets/img/gazete/image/vault.jpg';
        $response->assertSee('value="'.$preset.'" data-image-url="'.asset('static/valiant-shade/assets/img/gazete/image/vault.webp').'"', false);
    }

    public function test_news_image_can_be_saved_as_a_named_preset_without_changing_the_original(): void
    {
        $this->withoutVite();
        $originalPublicPath = public_path();
        $temporaryPublicPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'news-preset-'.Str::random(16);
        $source = 'static/valiant-shade/assets/img/gazete/outsource/submission.jpg';
        File::makeDirectory($temporaryPublicPath.DIRECTORY_SEPARATOR.dirname($source), 0755, true);
        File::copy(
            $originalPublicPath.DIRECTORY_SEPARATOR.'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
            $temporaryPublicPath.DIRECTORY_SEPARATOR.$source,
        );
        $this->app->usePublicPath($temporaryPublicPath);

        try {
            $news = News::create([
                'title' => 'Dış kaynak görseli',
                'category' => 'Yerel Haberler',
                'status' => 'published',
                'description' => 'Görsel testi.',
                'image_url' => $source,
                'is_active' => true,
            ]);
            $url = route('valiant-shade.pages-news.image-preset', $news->id);
            $response = $this->actingAs($this->user)->postJson($url, ['name' => 'Han Savaşı', 'source' => $source]);
            $response->assertOk()->assertJsonPath('preset.label', 'Han Savaşı');
            $saved = $response->json('preset.path');
            $this->assertFileExists(public_path($saved));
            $this->assertSame(IMAGETYPE_WEBP, getimagesize(public_path($saved))[2]);
            $this->assertSame($source, $news->fresh()->image_url);
            $this->assertContains($saved, \App\ValiantShade\Support\GazetteImageLibrary::paths());
            $this->actingAs($this->user)->get('/valiant-shade/pages/news')
                ->assertOk()->assertSee('Han Savaşı')->assertSee($saved);
            $publicPage = $this->get(route('web.newspaper'))->assertOk();
            $this->assertSame('Han Savaşı', $publicPage->viewData('gazetteImagePresets')[$saved]);
            $second = $this->actingAs($this->user)->postJson($url, ['name' => 'Han Savaşı', 'source' => $source]);
            $second->assertOk();
            $this->assertNotSame($saved, $second->json('preset.path'));
            $this->assertFileExists(public_path($saved));

            $uploaded = new UploadedFile(public_path($source), 'new.jpg', 'image/jpeg', null, true);
            $this->actingAs($this->user)->postJson($url, [
                'name' => 'Yeni resim',
                'source' => '__gazette_auto__',
                'custom_image' => $uploaded,
            ])->assertOk()->assertJsonPath('preset.label', 'Yeni resim');

            $this->actingAs($this->user)->postJson($url, ['name' => '../escape', 'source' => $source])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
            $this->actingAs($this->user)->postJson($url, ['name' => 'Görsel', 'source' => '../../.env'])
                ->assertUnprocessable()->assertJsonValidationErrors('image');
            $news->update(['image_url' => 'https://example.test/image.jpg']);
            $this->actingAs($this->user)->postJson($url, ['name' => 'Görsel', 'source' => $news->image_url])
                ->assertUnprocessable()->assertJsonValidationErrors('image');

            $member = User::factory()->create(['role' => 'PLAYER']);
            $this->actingAs($member)->postJson($url, ['name' => 'Görsel', 'source' => $source])->assertForbidden();
        } finally {
            $this->app->usePublicPath($originalPublicPath);
            File::deleteDirectory($temporaryPublicPath);
        }
    }

    public function test_edit_returns_updated_news_for_in_place_refresh_and_preserves_unedited_fields(): void
    {
        $news = News::create([
            'title' => 'Eski başlık',
            'category' => 'Lonca Haberi',
            'status' => 'published',
            'description' => 'Eski açıklama',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'tag' => 'Eski etiket',
            'button_text' => 'Haberi oku',
            'button_url' => '/haber',
            'is_active' => true,
        ]);
        $image = 'static/valiant-shade/assets/img/gazete/image/vault.jpg';

        $this->actingAs($this->user)->postJson("/valiant-shade/pages/news/{$news->id}", [
            'title' => 'Yeni başlık',
            'category' => 'Yerel Haberler',
            'description' => 'Yeni açıklama',
            'image_preset' => $image,
            'is_active' => 0,
        ])->assertOk()
            ->assertJsonPath('news.id', $news->id)
            ->assertJsonPath('news.title', 'Yeni başlık')
            ->assertJsonPath('news.image_asset', asset(\App\ValiantShade\Support\WebpImage::copyPath($image)))
            ->assertJsonPath('news.is_active', false)
            ->assertJsonPath('news.is_database', true)
            ->assertJsonPath('news.tag', 'Eski etiket')
            ->assertJsonPath('news.button_text', 'Haberi oku')
            ->assertJsonPath('news.button_url', '/haber');

        $this->assertDatabaseHas('news', ['id' => $news->id, 'title' => 'Yeni başlık', 'is_active' => false]);
    }

    public function test_invalid_in_place_edit_returns_validation_errors_without_saving(): void
    {
        $news = News::create([
            'title' => 'Değişmeyen başlık',
            'category' => 'Yerel Haberler',
            'status' => 'published',
            'description' => 'Açıklama',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'is_active' => true,
        ]);

        $this->actingAs($this->user)->postJson("/valiant-shade/pages/news/{$news->id}", [
            'title' => '',
            'category' => 'Yerel Haberler',
            'description' => 'Açıklama',
        ])->assertUnprocessable()->assertJsonValidationErrors('title');

        $this->assertDatabaseHas('news', ['id' => $news->id, 'title' => 'Değişmeyen başlık']);
    }

    public function test_can_set_cover_image_back_to_auto_on_update(): void
    {
        config()->set('gazette.title_image_map', []);
        config()->set('gazette.image_library', []);
        config()->set('gazette.default_news_images', [
            'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
        ]);

        $news = News::create([
            'title' => 'Old title',
            'category' => 'Old category',
            'status' => 'published',
            'description' => 'Old description',
            'image_url' => 'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'is_active' => true,
        ]);

        $payload = [
            'title' => 'New title about dragons',
            'category' => 'New category',
            'description' => 'New description',
            'image_preset' => '__gazette_auto__',
            'is_active' => 1,
        ];

        $response = $this->actingAs($this->user)->post("/valiant-shade/pages/news/{$news->id}", $payload);
        $response->assertRedirect('/valiant-shade/pages/news');

        $news->refresh();
        $this->assertNotSame('__gazette_auto__', $news->image_url);
        $this->assertNotEmpty($news->image_url);

        $this->actingAs($this->user)->postJson("/valiant-shade/pages/news/{$news->id}", $payload)
            ->assertOk()
            ->assertJsonPath('news.image_url', $news->image_url)
            ->assertJsonPath('news.image_asset', $news->image_asset);
    }
}
