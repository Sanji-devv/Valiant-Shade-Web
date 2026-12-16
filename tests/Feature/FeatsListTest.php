<?php

namespace Tests\Feature;

use App\Models\CharacterFeat;
use App\Models\CharacterProfile;
use App\Models\CharacterTrait;
use App\Models\PathfinderTrait;
use App\Models\Rank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FeatsListTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'User']);
        $this->user->givePermissionTo(Permission::findOrCreate('hr.all', 'web'));
    }

    public function test_feats_page_renders_successfully(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');
        $response->assertStatus(200);
        $response->assertSee(__('Feat and Traits'));
        $response->assertSee('Aeris Spellborn');
        $response->assertSee('Katalog önerileri isteğe bağlıdır');
        $this->assertDatabaseHas('character_feats', [
            'character_name' => 'Aeris Spellborn',
            'feat_name' => 'Weapon Focus(Scimitar)',
        ]);
    }

    public function test_feats_page_reports_missing_initial_data_without_creating_a_demo_character(): void
    {
        $originalStoragePath = $this->app->storagePath();
        $this->app->useStoragePath($originalStoragePath.DIRECTORY_SEPARATOR.'missing-feat-source-'.uniqid());

        try {
            Log::shouldReceive('warning')->once();

            $this->actingAs($this->user)
                ->get('/valiant-shade/pages/featntrait')
                ->assertOk()
                ->assertSee('Feat başlangıç dosyası bulunamadı')
                ->assertDontSee('Caspian Thunderblade');

            $this->assertDatabaseCount('character_profiles', 0);
        } finally {
            $this->app->useStoragePath($originalStoragePath);
        }
    }

    public function test_custom_feat_names_can_be_saved_without_a_catalog_entry(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');

        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'Aeris Spellborn',
            'level' => 9,
            'slot_type' => 'standard',
            'feat_name' => 'Custom Feat Without Catalog Entry',
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('character_feats', [
            'character_name' => 'Aeris Spellborn',
            'feat_name' => 'Custom Feat Without Catalog Entry',
            'custom_feat_name' => 'Custom Feat Without Catalog Entry',
        ]);
        $this->assertDatabaseMissing('feats', [
            'name' => 'Custom Feat Without Catalog Entry',
        ]);
    }

    public function test_users_without_hr_write_permission_cannot_add_feats(): void
    {
        $userWithoutPermission = User::factory()->create(['role' => 'User']);

        $response = $this->actingAs($userWithoutPermission)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'Aeris Spellborn',
            'level' => 9,
            'slot_type' => 'standard',
            'feat_name' => 'Unauthorized Feat',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('character_feats', [
            'feat_name' => 'Unauthorized Feat',
        ]);
    }

    public function test_only_admin_can_create_a_character_for_a_selected_owner(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN']);
        $owner = User::factory()->create(['role' => 'User']);
        $payload = [
            'owner_id' => $owner->id,
            'character_name' => 'Owned Hero',
            'rank' => 'Main',
            'race' => 'Human',
            'class_name' => 'Fighter',
            'str' => 10, 'dex' => 10, 'con' => 10,
            'int' => 10, 'wis' => 10, 'cha' => 10,
        ];

        $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait/character/create', $payload)
            ->assertForbidden();
        $this->actingAs($admin)->postJson('/valiant-shade/pages/featntrait/character/create', $payload)
            ->assertOk()->assertJsonPath('character.character_name', 'Owned Hero');

        $this->assertDatabaseHas('character_profiles', ['character_name' => 'Owned Hero', 'user_id' => $owner->id]);
        $this->assertDatabaseHas('characters', ['name' => 'Owned Hero', 'user_id' => $owner->id]);
        $this->assertDatabaseHas('player_xps', ['character_name' => 'Owned Hero', 'user_id' => $owner->id]);

        $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait/stats', [
            'character_name' => 'Owned Hero', 'level' => 1,
            'race' => 'Elf', 'class_name' => 'Wizard',
        ])->assertOk();
        $profile = CharacterProfile::where('character_name', 'Owned Hero')->firstOrFail();
        $this->assertSame('Elf', $profile->sheet_data['race']);
        $this->assertSame('wizard', $profile->sheet_data['classKey']);
        $this->assertDatabaseHas('character_info', ['race' => 'Elf', 'class_and_level' => 'Wizard 1']);
    }

    public function test_race_limits_are_applied_without_a_rank_warning_panel(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN']);
        CharacterProfile::create(['character_name' => 'Rank Warning Hero', 'class_name' => 'Fighter', 'rank' => 'Aday']);

        $this->actingAs($admin)->get('/valiant-shade/pages/featntrait?character=Rank%20Warning%20Hero')
            ->assertOk()->assertDontSee('Üye, Kıdemli veya Uzman olmayan karakterler')
            ->assertSee('<option value="Human">Human</option>', false)->assertDontSee('<option value="Drider">', false);

        $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait/stats', [
            'character_name' => 'Rank Warning Hero', 'level' => 1,
            'race' => 'Drider', 'class_name' => 'Fighter',
        ])->assertUnprocessable()->assertJsonValidationErrors('race');
    }

    public function test_legacy_feats_page_redirects_to_featntrait(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/feats');
        $response->assertRedirect('/valiant-shade/pages/featntrait');

        $responseQuery = $this->actingAs($this->user)->get('/valiant-shade/pages/feats?character=Aeris%20Spellborn');
        $responseQuery->assertRedirect('/valiant-shade/pages/featntrait?character=Aeris%20Spellborn');
    }

    public function test_feats_page_turkish_route_alias_redirects(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/feat-listesi');
        $response->assertRedirect('/valiant-shade/pages/featntrait');
    }

    public function test_dossier_loads_feats_from_the_current_character_list(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Aeris Spellborn');
        $response->assertStatus(200);

        $response->assertSee('Aeris Spellborn');
        $response->assertSee('Weapon Focus(Scimitar)');
        $response->assertSee('Extra Panache');
        $response->assertSee('Weapon Specialization (Scimitar)');
        $response->assertSee('Piranha Strike');
        $response->assertSee('Greater Weapon Focus(Scimitar)');
        $response->assertSee('Sınıf Bonusu');
    }

    public function test_class_bonus_feats_render_in_the_progression_column(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Aeris Spellborn');
        $response->assertStatus(200);

        // Header includes clean simplified columns
        $response->assertSee('FEAT SEVİYESİ');
        $response->assertSee('FEAT ADI');
        $response->assertSee('EKLE');

        // Active level radiance styling
        $response->assertSee('row-active-level');

        $response->assertSee('Weapon Specialization (Scimitar)');
        $response->assertSee('Sınıf Bonusu');
    }

    public function test_empty_progression_slots_are_displayed_with_slot_specific_add_actions(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');
        CharacterProfile::create([
            'user_id' => $this->user->id,
            'character_name' => 'Empty Slot Tester',
            'player_name' => 'Test Player',
            'race' => 'Elf',
            'class_name' => 'Fighter',
            'level' => 1,
        ]);

        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Empty%20Slot%20Tester');

        $response->assertStatus(200);
        $response->assertSee('1. Level Class Bonus Feat');
        $response->assertSee('Boş slot');
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new \DOMDocument();
            $document->loadHTML($response->getContent());
            $buttons = (new \DOMXPath($document))->query('//button[contains(@onclick, "quickAddFeatToSlot")]');
            $this->assertNotFalse($buttons);
            $this->assertGreaterThan(0, $buttons->length);
            $this->assertStringContainsString('quickAddFeatToSlot(1, "standard",', $buttons->item(0)->getAttribute('onclick'));
            $this->assertStringEndsWith(')', $buttons->item(0)->getAttribute('onclick'));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function test_feats_page_switches_fully_to_english(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');
        CharacterProfile::create([
            'user_id' => $this->user->id,
            'character_name' => 'English Page Tester',
            'race' => 'Elf',
            'class_name' => 'Fighter',
            'level' => 1,
            'rank' => 'Üye',
        ]);

        $this->withSession(['locale' => 'en'])
            ->get('/valiant-shade/pages/featntrait?character=English%20Page%20Tester')
            ->assertOk()
            ->assertSee(['FEAT LEVEL', 'Member Trait (Slot 1)', 'Requires: Member, Level 2', 'Empty slot', 'Fill Slot', 'Class Bonus'])
            ->assertDontSee(['FEAT SEVİYESİ', 'Üye Traiti', 'Boş slot', 'Doldur', 'Karakter Ekle', 'Oyuncu', 'Silindi!', 'Hata']);
    }

    public function test_feat_cannot_create_a_new_character(): void
    {
        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'New Feat Hero',
            'level' => 3,
            'slot_type' => 'standard',
            'feat_name' => 'New Hero Feat',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('character_name');
        $this->assertDatabaseMissing('character_profiles', ['character_name' => 'New Feat Hero']);
    }

    public function test_can_assign_a_feat_to_a_specific_progression_slot(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');
        CharacterProfile::create([
            'user_id' => $this->user->id,
            'character_name' => 'Slot Assignment Tester',
            'player_name' => 'Test Player',
            'race' => 'Elf',
            'class_name' => 'Fighter',
            'level' => 1,
        ]);

        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'Slot Assignment Tester',
            'level' => 1,
            'slot_type' => 'class_bonus',
            'class_feat_name' => 'lvl_1_class_bonus',
            'feat_name' => 'Assigned Slot Feat',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertDatabaseHas('character_feats', [
            'character_name' => 'Slot Assignment Tester',
            'level' => 1,
            'class_feat_name' => 'lvl_1_class_bonus',
            'feat_name' => 'Assigned Slot Feat',
        ]);

        $page = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Slot%20Assignment%20Tester');
        $page->assertStatus(200);
        $page->assertSee('1. Level Class Bonus Feat');
        $page->assertSee('Assigned Slot Feat');
    }

    public function test_level_cell_shows_only_bonus_feat_and_human_badges_without_normal_labels(): void
    {
        $responseElf = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Aeris Spellborn');
        $responseElf->assertStatus(200);

        $responseElf->assertDontSee('Normal + Sınıf');
        $responseElf->assertDontSee('Magus Arcana / Bonus Feat');
        $responseElf->assertSee('+Bonus Feat');
        $responseElf->assertDontSee('+Human');

        $responseHuman = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Arin');
        $responseHuman->assertStatus(200);
        $responseHuman->assertSee('+Human');
        $responseHuman->assertDontSee('Normal + Sınıf');
        $responseHuman->assertDontSee('Magus Arcana / Bonus Feat');
    }

    public function test_can_switch_to_another_character_from_master_sheet(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Arin');
        $response->assertStatus(200);
        $response->assertSee('Arin');
        $response->assertSee('Skill Focus(Diplomacy)');
        $response->assertSee('Persuasive');
    }

    public function test_master_feats_table_view_renders(): void
    {
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?view=table');
        $response->assertStatus(200);
        $response->assertSee(__('Master Feats Archive Table'));
        $response->assertSee('Aeris Spellborn');
        $response->assertSee('Arin');
        $response->assertSee('Azariah');
    }

    public function test_can_store_new_feat(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');

        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'Aeris Spellborn',
            'level'          => 13,
            'slot_type'      => 'standard',
            'feat_name'      => 'Quicken Spell',
            'category'       => 'Metamagic',
            'prerequisites'  => 'None',
            'notes'          => 'For emergency true strike or shield',
            'is_class_feat'  => false,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('character_feats', [
            'character_name' => 'Aeris Spellborn',
            'level'          => 13,
            'feat_name'      => 'Quicken Spell',
        ]);
    }

    public function test_can_store_class_talent(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');

        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'Aeris Spellborn',
            'level'          => 4,
            'slot_type'      => 'class_talent',
            'feat_name'      => 'Rogue Talent (Combat Trick - Combat Reflexes)',
            'category'       => 'Rogue Talent',
            'is_class_feat'  => true,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('character_feats', [
            'character_name' => 'Aeris Spellborn',
            'level'          => 4,
            'slot_type'      => 'class_talent',
            'feat_name'      => 'Rogue Talent (Combat Trick - Combat Reflexes)',
        ]);
    }

    public function test_can_update_feat(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // triggers initialization

        $feat = CharacterFeat::where('character_name', 'Aeris Spellborn')->first();
        $this->assertNotNull($feat);

        $response = $this->actingAs($this->user)->putJson("/valiant-shade/pages/featntrait/{$feat->id}", [
            'feat_name' => 'Updated Feat Name',
            'notes'     => 'Testing notes update',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('character_feats', [
            'id'        => $feat->id,
            'feat_name' => 'Updated Feat Name',
        ]);
    }

    public function test_can_delete_feat(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');

        $feat = CharacterFeat::create([
            'character_name' => 'Aeris Spellborn',
            'level'          => 20,
            'slot_type'      => 'reserve',
            'feat_name'      => 'Temporary Feat to Delete',
        ]);

        $response = $this->actingAs($this->user)->deleteJson("/valiant-shade/pages/featntrait/{$feat->id}");
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseMissing('character_feats', [
            'id' => $feat->id,
        ]);
    }

    public function test_can_update_character_stats(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // triggers initialization

        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait/stats', [
            'character_name' => 'Aeris Spellborn',
            'race'           => 'Human',
            'class_name'     => 'Magus',
            'archetype'      => 'Bladebound + Kensai',
            'level'          => 13,
            'str'            => 10,
            'dex'            => 20,
            'con'            => 14,
            'int'            => 19,
            'wis'            => 12,
            'cha'            => 10,
            'hp'             => 95,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('character_profiles', [
            'character_name' => 'Aeris Spellborn',
            'level'          => 13,
        ]);

        $profile = CharacterProfile::where('character_name', 'Aeris Spellborn')->first();
        $this->assertNotNull($profile);
        $this->assertEquals(20, $profile->dex);
        $this->assertEquals(95, $profile->hp);
    }

    public function test_reset_restores_defaults(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // triggers initialization

        // Delete all feats
        CharacterFeat::query()->delete();
        $this->assertEquals(0, CharacterFeat::count());

        // Call reset
        $response = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait/reset-defaults');
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Feats restored
        $this->assertGreaterThan(50, CharacterFeat::count());
        $this->assertDatabaseHas('character_feats', [
            'character_name' => 'Aeris Spellborn',
            'feat_name'      => 'Weapon Focus(Scimitar)',
        ]);
    }

    public function test_character_deletion_is_admin_only_and_blocks_unsafe_partial_deletion(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize

        $this->assertDatabaseHas('character_profiles', ['character_name' => 'Aeris Spellborn']);
        $this->assertGreaterThan(0, CharacterFeat::where('character_name', 'Aeris Spellborn')->count());

        $response = $this->actingAs($this->user)->deleteJson('/valiant-shade/pages/featntrait/character/delete', [
            'character_name' => 'Aeris Spellborn',
        ]);

        $response->assertForbidden();

        $admin = User::factory()->create(['role' => 'ADMIN']);
        $this->actingAs($admin)->deleteJson('/valiant-shade/pages/featntrait/character/delete', [
            'character_name' => 'Aeris Spellborn',
        ])->assertStatus(409);

        $this->assertDatabaseHas('character_profiles', ['character_name' => 'Aeris Spellborn']);
        $this->assertGreaterThan(0, CharacterFeat::where('character_name', 'Aeris Spellborn')->count());
    }

    public function test_character_sorting_by_name_and_level(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize

        // Test name sorting desc
        $responseDesc = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?sort=name_desc');
        $responseDesc->assertStatus(200);

        // Test level sorting desc
        $responseLvl = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?sort=level_desc');
        $responseLvl->assertStatus(200);

        // Test master table sorting
        $responseTable = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?view=table&sort=feats_desc');
        $responseTable->assertStatus(200);
    }

    public function test_feat_and_traits_page_renders_traits_mini_table_with_three_slots(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize

        // New route alias
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/feat-and-traits');
        $response->assertRedirect('/valiant-shade/pages/featntrait');

        $responsePage = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');
        $responsePage->assertStatus(200);

        // Name and traits mini table
        $responsePage->assertSee(__('Feat and Traits'));
        $responsePage->assertSee('Karakter Traitleri');
        $responsePage->assertSee('cardGuildTraits');
        $responsePage->assertSee('traitsTable');

        // Check the 3 canonical slots
        $responsePage->assertSee('Üye Traiti (1. Slot)');
        $responsePage->assertSee('Kıdemli Traiti (2. Slot)');
        $responsePage->assertSee('Uzman Traiti (3. Slot)');
    }

    public function test_traits_unlock_progression_based_on_guild_rank(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize

        // 1. Üye rank character from the imported list
        $profileUye = CharacterProfile::where('character_name', 'Aeris Spellborn')->first();
        $profileUye->update(['rank' => 'Üye']);

        $resUye = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Aeris Spellborn');
        $resUye->assertStatus(200);

        $traitsService = app(\App\ValiantShade\Services\CharacterTraitsService::class);
        $progUye = $traitsService->getCharacterTraitsProgression('Aeris Spellborn', $profileUye);

        $this->assertTrue($progUye['uye']['is_unlocked'], 'Üye slot must be unlocked for Üye rank');
        $this->assertFalse($progUye['kidemli']['is_unlocked'], 'Kıdemli slot must be locked for Üye rank');
        $this->assertFalse($progUye['uzman']['is_unlocked'], 'Uzman slot must be locked for Üye rank');

        // 2. Kıdemli rank character
        $profileUye->update(['rank' => 'Kıdemli']);
        $progKidemli = $traitsService->getCharacterTraitsProgression('Aeris Spellborn', $profileUye->fresh());

        $this->assertTrue($progKidemli['uye']['is_unlocked'], 'Üye slot must be unlocked for Kıdemli rank');
        $this->assertTrue($progKidemli['kidemli']['is_unlocked'], 'Kıdemli slot must be unlocked for Kıdemli rank');
        $this->assertFalse($progKidemli['uzman']['is_unlocked'], 'Uzman slot must be locked for Kıdemli rank');

        // 3. Uzman rank character
        $profileUye->update(['rank' => 'Uzman']);
        $progUzman = $traitsService->getCharacterTraitsProgression('Aeris Spellborn', $profileUye->fresh());

        $this->assertTrue($progUzman['uye']['is_unlocked'], 'Üye slot must be unlocked for Uzman rank');
        $this->assertTrue($progUzman['kidemli']['is_unlocked'], 'Kıdemli slot must be unlocked for Uzman rank');
        $this->assertTrue($progUzman['uzman']['is_unlocked'], 'Uzman slot must be unlocked for Uzman rank');

        // 4. Aday rank character (hierarchy 1)
        $profileUye->update(['rank' => 'Aday']);
        $progAday = $traitsService->getCharacterTraitsProgression('Aeris Spellborn', $profileUye->fresh());

        $this->assertFalse($progAday['uye']['is_unlocked'], 'Üye slot must be locked for Aday rank');
        $this->assertFalse($progAday['kidemli']['is_unlocked'], 'Kıdemli slot must be locked for Aday rank');
        $this->assertFalse($progAday['uzman']['is_unlocked'], 'Uzman slot must be locked for Aday rank');
    }

    public function test_save_trait_endpoint_enforces_guild_rank_check(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize

        $profile = CharacterProfile::where('character_name', 'Aeris Spellborn')->first();
        $profile->update(['rank' => 'Üye']); // Only 'uye' slot is unlocked

        // Attempt to save to 'uye' slot -> should succeed (200)
        $resOk = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'uye',
            'trait_name'     => 'Reactionary',
            'category'       => 'Combat',
            'description'    => '+2 bonus to initiative checks',
            'source_url'     => 'https://www.d20pfsrd.com/traits/combat-traits/reactionary/',
        ]);

        $resOk->assertStatus(200);
        $resOk->assertJson(['success' => true]);

        $this->assertDatabaseHas('character_traits', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'uye',
            'trait_name'     => 'Reactionary',
        ]);

        // Attempt to save to 'kidemli' slot -> should fail with 422 because rank is Üye
        $resKidemliFail = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'kidemli',
            'trait_name'     => 'Carefully Hidden',
            'category'       => 'Regional',
        ]);

        $resKidemliFail->assertStatus(422);
        $resKidemliFail->assertJson(['success' => false]);

        // Now promote character to Uzman
        $profile->update(['rank' => 'Uzman']);

        // Now saving to 'kidemli' and 'uzman' should succeed
        $resUzmanOk = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'uzman',
            'trait_name'     => 'Magical Lineage',
            'category'       => 'Magic',
        ]);

        $resUzmanOk->assertStatus(200);
        $this->assertDatabaseHas('character_traits', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'uzman',
            'trait_name'     => 'Magical Lineage',
        ]);
    }

    public function test_clear_trait_endpoint_clears_assigned_trait(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize

        $profile = CharacterProfile::where('character_name', 'Aeris Spellborn')->first();
        $profile->update(['rank' => 'Üye']);

        // Assign first
        $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'uye',
            'trait_name'     => 'Reactionary',
        ]);

        // Clear it
        $resClear = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/clear', [
            'character_name' => 'Aeris Spellborn',
            'slot_key'       => 'uye',
        ]);

        $resClear->assertStatus(200);
        $resClear->assertJson(['success' => true]);

        $dbTrait = CharacterTrait::where('character_name', 'Aeris Spellborn')
            ->where('slot_key', 'uye')
            ->first();

        $this->assertNull($dbTrait->trait_name);
    }

    public function test_traits_search_endpoint_searches_catalog(): void
    {
        $response = $this->actingAs($this->user)->getJson('/valiant-shade/pages/traits/search?q=Reactionary');
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $response->assertJsonFragment(['name' => 'Reactionary']);
    }

    public function test_thoma_quickfire_uzman_rank_unlocks_all_three_traits(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait'); // initialize demo seeds

        (new \Database\Seeders\RankSeeder())->run();

        $uzmanRank = \App\Models\Rank::where('name', 'Uzman')->first();

        // Ensure Thoma Quickfire exists in Character and CharacterProfile with rank Uzman
        $char = \App\Models\Character::firstOrCreate(
            ['name' => 'Thoma Quickfire'],
            ['rank_id' => $uzmanRank->id, 'level' => 12, 'user_id' => $this->user->id]
        );
        $char->rank_id = $uzmanRank->id;
        $char->save();

        $profile = \App\Models\CharacterProfile::firstOrCreate(
            ['character_name' => 'Thoma Quickfire'],
            [
                'user_id' => $this->user->id,
                'class_name' => 'Alchemist',
                'level' => 12,
                'rank' => 'Uzman',
                'character_type' => 'Main',
            ]
        );
        $profile->rank = 'Uzman';
        $profile->character_id = $char->id;
        $profile->save();

        $traitsService = app(\App\ValiantShade\Services\CharacterTraitsService::class);
        $progression = $traitsService->getCharacterTraitsProgression('Thoma Quickfire', $profile);

        $this->assertTrue($progression['uye']['is_unlocked'], 'Üye slot should be unlocked for Uzman');
        $this->assertTrue($progression['kidemli']['is_unlocked'], 'Kıdemli slot should be unlocked for Uzman');
        $this->assertTrue($progression['uzman']['is_unlocked'], 'Uzman slot should be unlocked for Uzman');

        // Verify page renders with all slots unlocked
        $response = $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait?character=Thoma+Quickfire');
        $response->assertStatus(200);
        $response->assertSee('Thoma Quickfire');
        $response->assertSee('Uzman');

        // Test saving to all 3 slots
        foreach (['uye', 'kidemli', 'uzman'] as $slot) {
            $saveRes = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
                'character_name' => 'Thoma Quickfire',
                'slot_key'       => $slot,
                'trait_name'     => "Trait for {$slot}",
                'category'       => 'Combat',
                'description'    => "Description for {$slot}",
            ]);
            $saveRes->assertStatus(200);
            $saveRes->assertJson(['success' => true]);
        }
    }

    public function test_updates_on_pages_feats_immediately_reflect_on_character_sheet_id_501(): void
    {
        $uzmanRank = \App\Models\Rank::firstOrCreate(
            ['name' => 'Uzman'],
            ['hierarchy_order' => 5, 'hierarchy_level' => 5, 'name_tr' => 'Uzman']
        );

        $char = \App\Models\Character::firstOrCreate(
            ['id' => 501],
            ['name' => 'Thoma Quickfire', 'rank_id' => $uzmanRank->id, 'current_level' => 12, 'user_id' => $this->user->id]
        );
        $char->update(['rank_id' => $uzmanRank->id, 'current_level' => 12]);

        $profile = \App\Models\CharacterProfile::firstOrCreate(
            ['character_name' => 'Thoma Quickfire'],
            [
                'user_id' => $this->user->id,
                'character_id' => '501',
                'class_name' => 'Alchemist',
                'level' => 12,
                'rank' => 'Uzman',
                'character_type' => 'Main',
            ]
        );
        $profile->update([
            'character_id' => '501',
            'rank' => 'Uzman',
            'level' => 12,
            'class_name' => 'Alchemist',
            'sheet_data' => [
                'name' => 'Thoma Quickfire',
                'level' => 12,
                'sheetData' => [
                    'traits' => [],
                    'feats' => [],
                    'abilityScores' => ['str' => 10, 'dex' => 18, 'con' => 14, 'int' => 16, 'wis' => 10, 'cha' => 8]
                ]
            ]
        ]);

        // 1. Assign traits via /pages/traits/save on Feats & Traits page
        $traitRes1 = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
            'character_name' => 'Thoma Quickfire',
            'slot_key'       => 'uye',
            'trait_name'     => 'Reactionary',
            'category'       => 'Combat',
            'description'    => '+2 bonus to initiative checks',
        ]);
        $traitRes1->assertStatus(200);

        $traitRes2 = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/save', [
            'character_name' => 'Thoma Quickfire',
            'slot_key'       => 'uzman',
            'trait_name'     => 'Armor Master',
            'category'       => 'Armor',
            'description'    => '-1 armor check penalty',
        ]);
        $traitRes2->assertStatus(200);

        // 2. Add a feat via /pages/featntrait on Feats & Traits page
        $featRes = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait', [
            'character_name' => 'Thoma Quickfire',
            'level'          => 1,
            'slot_type'      => 'standard',
            'feat_name'      => 'Point-Blank Shot',
            'category'       => 'Combat',
            'notes'          => '+1 attack and damage within 30 ft.',
        ]);
        $featRes->assertStatus(200);

        // 3. Update character stats via /pages/featntrait/stats on Feats & Traits page
        $statsRes = $this->actingAs($this->user)->postJson('/valiant-shade/pages/featntrait/stats', [
            'character_name' => 'Thoma Quickfire',
            'race'           => 'Elf',
            'class_name'     => 'Alchemist',
            'level'          => 12,
            'str'            => 12,
            'dex'            => 20,
            'con'            => 14,
            'int'            => 18,
            'wis'            => 12,
            'cha'            => 8,
            'hp'             => 78,
            'notes'          => 'Master Alchemist of Valiant Shade',
        ]);
        $statsRes->assertStatus(200);

        // 4. Request the character sheet: http://127.0.0.1:8000/valiant-shade/character/sheet?id=501
        $sheetRes = $this->actingAs($this->user)->get('/valiant-shade/character/sheet?id=501');
        $sheetRes->assertStatus(200);

        // Assert traits immediately reflected on character sheet
        $sheetRes->assertSee('Reactionary');
        $sheetRes->assertSee('Armor Master');
        $sheetRes->assertSee('value="Reactionary"', false);
        $sheetRes->assertSee('value="Armor Master"', false);

        // Assert feat immediately reflected on character sheet
        $sheetRes->assertSee('Point-Blank Shot');
        $sheetRes->assertSee('+1 attack and damage within 30 ft.');

        // Assert stats immediately reflected on character sheet
        $viewData = $sheetRes->viewData('dbCharacter');
        $this->assertNotNull($viewData, 'dbCharacter should be passed to the view');
        $this->assertEquals('Thoma Quickfire', $viewData->character_name);
        $this->assertEquals(20, $viewData->dex);
        $this->assertEquals(78, $viewData->hp);
        $this->assertEquals('Master Alchemist of Valiant Shade', $viewData->notes);

        // Verify sheet_data is synchronized
        $sheet = $viewData->sheet_data;
        $this->assertEquals('Reactionary', $sheet['traits']['uye']['name']);
        $this->assertEquals('Armor Master', $sheet['traits']['uzman']['name']);
        $this->assertEquals(20, $sheet['sheetData']['abilityScores']['dex']);
        $this->assertEquals(78, $sheet['hp']);

        // 5. Test clearing a trait on /pages/traits/clear and verify sheet immediately reflects
        $clearRes = $this->actingAs($this->user)->postJson('/valiant-shade/pages/traits/clear', [
            'character_name' => 'Thoma Quickfire',
            'slot_key'       => 'uye',
        ]);
        $clearRes->assertStatus(200);

        $sheetResAfterClear = $this->actingAs($this->user)->get('/valiant-shade/character/sheet?id=501');
        $sheetResAfterClear->assertStatus(200);
        $viewDataAfterClear = $sheetResAfterClear->viewData('dbCharacter');
        $this->assertEquals('', $viewDataAfterClear->sheet_data['traits']['uye']['name']);
    }

    public function test_legacy_feats_post_and_put_endpoints_remain_functional(): void
    {
        $this->actingAs($this->user)->get('/valiant-shade/pages/featntrait');
        // Test legacy POST /valiant-shade/pages/feats
        $postRes = $this->actingAs($this->user)->postJson('/valiant-shade/pages/feats', [
            'character_name' => 'Aeris Spellborn',
            'level'          => 15,
            'slot_type'      => 'reserve',
            'feat_name'      => 'Legacy Endpoint Feat',
        ]);
        $postRes->assertStatus(200);
        $postRes->assertJson(['success' => true]);

        $feat = CharacterFeat::where('feat_name', 'Legacy Endpoint Feat')->first();
        $this->assertNotNull($feat);

        // Test legacy PUT /valiant-shade/pages/feats/{id}
        $putRes = $this->actingAs($this->user)->putJson("/valiant-shade/pages/feats/{$feat->id}", [
            'feat_name' => 'Legacy Endpoint Feat Updated',
        ]);
        $putRes->assertStatus(200);
        $putRes->assertJson(['success' => true]);

        // Test legacy DELETE /valiant-shade/pages/feats/{id}
        $delRes = $this->actingAs($this->user)->deleteJson("/valiant-shade/pages/feats/{$feat->id}");
        $delRes->assertStatus(200);
        $delRes->assertJson(['success' => true]);
    }
}

