<?php

namespace Tests\Unit;

use App\Models\Character;
use App\Models\FinancialLedger;
use App\Models\GuildVault;
use App\Models\PlayerXp;
use App\Models\Quest;
use App\Models\QuestParticipant;
use App\Models\User;
use App\Services\CharacterXpService;
use App\Services\GraveyardService;
use App\Services\GuildAccountingService;
use App\Services\QuestCalculationService;
use App\ValiantShade\Services\ExpertPoolService;
use App\ValiantShade\Services\PlayerXpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DomainServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_character_and_tracker_rank_boundaries_match(): void
    {
        foreach ([1 => 'Aday', 2 => 'Üye', 5 => 'Üye', 6 => 'Kıdemli', 10 => 'Kıdemli', 11 => 'Uzman'] as $level => $rank) {
            $this->assertSame($rank, Character::calculateRankFromLevelAndSessions($level, 5));
            $this->assertSame($rank, PlayerXp::calculateRankFromLevelAndSessions($level, 5));
        }
    }

    public function test_sheet_rank_xp_calculation_uses_games_components_and_expert_share(): void
    {
        $service = new CharacterXpService;

        $this->assertSame(800, $service->calculateSheetRankXp('Aday', 2, 500, 0, 0, 0, 0));
        $this->assertSame(3300, $service->calculateSheetRankXp('Clerk', 2, 500, 0, 0, 0, 0));
        $this->assertSame(4200, $service->calculateSheetRankXp('Üye', 4, 500, 0, 1300, 0, 0));
        $this->assertSame(13200, $service->calculateSheetRankXp('Kıdemli', 6, 500, 0, 1300, 0, 0));
        $this->assertSame(32200, $service->calculateSheetRankXp('Margrave', 12, 500, 0, 1300, 0, 0));
        $this->assertSame(2800, $service->calculateSheetRankXp('Inaktif', 4, 500, 0, 0, 0, 0));
        $this->assertSame(0, $service->calculateSheetRankXp('Gezgin', 4, 3500, 0, 0, 0, 0));
        $this->assertSame(137051, $service->calculateSheetRankXp('Uzman', 0, 0, 0, 0, 0, 0, 137050.75));
        $this->assertSame(274102, $service->calculateSheetRankXp('Temsilci', 0, 0, 0, 0, 0, 0, 137050.75));
    }

    public function test_sheet_rank_xp_requires_a_verified_expert_share(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CharacterXpService)->calculateSheetRankXp('Uzman', 0, 0, 0, 0, 0, 0);
    }

    public function test_expert_pool_preview_uses_report_cuts_rank_spending_and_expert_count(): void
    {
        $quest = Quest::create([
            'title' => 'Pool', 'base_xp' => 10000, 'guild_cut_xp' => 500,
            'depo_fee_xp' => 2000, 'report_reward_xp' => 1000, 'bonus_pool_xp' => 300,
        ]);
        $empty = Quest::create(['title' => 'Empty', 'base_xp' => 0]);
        $reports = [[
            'quest_id' => $quest->id, 'total_xp' => 10000, 'guild_cut' => 500,
            'depo_cut' => 2000, 'extra_reward' => 300, 'reporter' => 'Member', 'avg_reward' => 0, 'rapor_cut' => 0,
        ], [
            'quest_id' => $empty->id, 'total_xp' => 0, 'guild_cut' => 0,
            'depo_cut' => 0, 'extra_reward' => 0, 'reporter' => 'Member', 'avg_reward' => 0, 'rapor_cut' => 0,
        ]];
        PlayerXp::create(['character_name' => 'First', 'rank' => 'Uzman', 'status' => 'active', 'rank_xp' => 5000]);
        $second = PlayerXp::create(['character_name' => 'Second', 'rank' => 'Uzman', 'status' => 'active']);
        // Stored rank XP is ignored: two sessions top the Üye up to level 2 (1300 - 200 Bailiff = 1100).
        PlayerXp::create(['character_name' => 'Member', 'rank' => 'Üye', 'status' => 'active', 'rank_xp' => 1, 'bailiff_xp' => 200]);
        PlayerXp::create(['character_name' => 'Fallen', 'rank' => 'Üye', 'status' => 'kia', 'rank_xp' => 9000]);

        $service = new ExpertPoolService;
        $result = $service->preview($reports);
        $this->assertEquals(10900, $result['pool']);
        $this->assertSame(2, $result['expert_count']);
        $this->assertEquals(5450, $result['share']);

        $second->rank = 'Inaktif';
        $second->rank_xp = 500;
        $second->status = 'inactive';
        $second->save();
        $result = $service->preview($reports);
        $this->assertEquals(10900, $result['pool']);
        $this->assertSame(1, $result['expert_count']);
        $this->assertEquals(10900, $result['share']);
        PlayerXp::where('rank', 'Uzman')->update(['rank' => 'Aday']);
        $this->assertNull($service->preview($reports)['share']);
    }

    public function test_expert_pool_preview_rejects_mismatched_report_inputs(): void
    {
        $quest = Quest::create(['title' => 'Pool', 'base_xp' => 1000, 'guild_cut_xp' => 50]);
        $this->expectExceptionMessage('Report and quest pool inputs do not match');

        (new ExpertPoolService)->preview([[
            'quest_id' => $quest->id, 'total_xp' => 999, 'guild_cut' => 50,
            'depo_cut' => 0, 'extra_reward' => 0,
        ]]);
    }

    public function test_expert_pool_recalculation_previews_rank_and_share_changes_without_writing(): void
    {
        $quest = Quest::create([
            'title' => 'Pool', 'base_xp' => 10000, 'guild_cut_xp' => 500,
            'depo_fee_xp' => 0, 'bonus_pool_xp' => 100,
        ]);
        $expert = PlayerXp::create(['character_name' => 'Expert', 'rank' => 'Uzman', 'status' => 'active', 'rank_xp' => 2000]);
        $inactive = PlayerXp::create([
            'character_name' => 'Inactive', 'rank' => 'Inaktif', 'status' => 'inactive',
            'sessions_count' => 2, 'mission_xp' => 300, 'rank_xp' => 0,
        ]);
        $empty = Quest::create(['title' => 'Empty', 'base_xp' => 0]);
        $reports = [[
            'quest_id' => $quest->id, 'total_xp' => 10000, 'guild_cut' => 500,
            'depo_cut' => 0, 'extra_reward' => 100, 'reporter' => 'Inactive', 'avg_reward' => 300, 'rapor_cut' => 0,
        ], [
            'quest_id' => $empty->id, 'total_xp' => 0, 'guild_cut' => 0,
            'depo_cut' => 0, 'extra_reward' => 0, 'gm' => 'Inactive', 'avg_reward' => 0, 'rapor_cut' => 0,
        ]];

        // Two sessions (one as GM) and 300 mission XP: the inactive floor 1300 needs 1000 rank XP.
        $result = (new ExpertPoolService)->previewRecalculation($reports);
        $this->assertEquals(9400, $result['pool']);
        $this->assertEquals(9400, $result['share']);
        $this->assertSame(1000, collect($result['changes'])->firstWhere('id', $inactive->id)['after']);
        $this->assertSame(9400, collect($result['changes'])->firstWhere('id', $expert->id)['after']);
        $this->assertSame(0, $inactive->fresh()->rank_xp);
        $this->assertSame(2000, $expert->fresh()->rank_xp);
    }

    public function test_quest_preserves_explicit_zero_cuts_and_calculates_only_missing_cuts(): void
    {
        $explicit = Quest::create([
            'title' => 'Zero cuts', 'base_xp' => 1000, 'guild_cut_xp' => 0, 'report_reward_xp' => 0,
        ]);
        $this->assertEquals(0, $explicit->fresh()->guild_cut_xp);
        $this->assertEquals(0, $explicit->fresh()->report_reward_xp);
        $this->assertEquals(1000, $explicit->fresh()->net_pool_xp);

        $explicit->update(['base_xp' => 2000]);
        $this->assertEquals(0, $explicit->fresh()->guild_cut_xp);
        $this->assertEquals(0, $explicit->fresh()->report_reward_xp);
        $this->assertEquals(2000, $explicit->fresh()->net_pool_xp);

        $default = Quest::create(['title' => 'Default cuts', 'base_xp' => 1000]);
        $this->assertEquals(50, $default->fresh()->guild_cut_xp);
        $this->assertEquals(100, $default->fresh()->report_reward_xp);
    }

    /**
     * Requirement 4.1:
     * 10 kişilik bir partide 3000 Base XP, %5 Lonca, %10 Rapor ve 1000 Ek XP ile
     * kişi başı 355.00 XP çıktığını doğrula.
     */
    public function test_quest_calculation_service_10_players_3000_base_xp(): void
    {
        $service = new QuestCalculationService;

        $baseXp = 3000.00;
        $bonusXp = 1000.00;
        $participantCount = 10;

        // 1. Service pool calculations
        $pool = $service->calculatePool($baseXp, $bonusXp, false);

        // Lonca Kesintisi (%5) = 3000 * 0.05 = 150.00
        $this->assertEquals(150.00, $pool['guild_cut_xp']);

        // Rapor Ödülü (%10) = 3000 * 0.10 = 300.00
        $this->assertEquals(300.00, $pool['report_reward_xp']);

        // Depo Kesintisi = 0.00 (başarılı)
        $this->assertEquals(0.00, $pool['depo_fee_xp']);

        // Net Havuz = 3000 - 150 - 300 + 1000 = 3550.00
        $this->assertEquals(3550.00, $pool['net_pool_xp']);

        // Kişi Başı Ortalama XP = 3550.00 / 10 = 355.00 XP
        $perPlayerXp = $service->calculatePerPlayerXp($pool['net_pool_xp'], $participantCount);
        $this->assertEquals(355.00, $perPlayerXp);

        // 2. Integration with Quest model and distribution
        $user = User::factory()->create();
        $gmChar = Character::create(['user_id' => $user->id, 'name' => 'GM Char', 'status' => 'ACTIVE']);
        $reporterChar = Character::create(['user_id' => $user->id, 'name' => 'Reporter Char', 'status' => 'ACTIVE']);

        $quest = Quest::create([
            'title' => 'The Great Expedition',
            'base_xp' => $baseXp,
            'bonus_pool_xp' => $bonusXp,
            'gm_character_id' => $gmChar->id,
            'reporter_character_id' => $reporterChar->id,
            'board_status' => 'IN_PROGRESS',
        ]);

        // Add 10 participants (including reporter)
        $participants = [];
        $participants[] = QuestParticipant::create([
            'quest_id' => $quest->id,
            'character_id' => $reporterChar->id,
            'attendance_status' => QuestParticipant::STATUS_ACCEPTED,
        ]);

        for ($i = 2; $i <= 10; $i++) {
            $char = Character::create(['user_id' => $user->id, 'name' => "Member {$i}", 'status' => 'ACTIVE']);
            $participants[] = QuestParticipant::create([
                'quest_id' => $quest->id,
                'character_id' => $char->id,
                'attendance_status' => QuestParticipant::STATUS_ACCEPTED,
            ]);
        }

        $result = $service->distributeRewards($quest);

        $this->assertEquals(355.00, $result['per_player_xp']);
        $quest->refresh();
        $this->assertEquals(355.00, $quest->per_player_xp);
        $this->assertEquals(3550.00, $quest->net_pool_xp);

        // Reporter should get per_player (355.00) + report_reward (300.00) = 655.00 XP
        $reporterParticipant = $quest->participants()->where('character_id', $reporterChar->id)->first();
        $this->assertEquals(355.00, $reporterParticipant->earned_quest_xp);
        $this->assertEquals(300.00, $reporterParticipant->earned_report_xp);

        // Other participants should get exactly 355.00 XP
        $otherParticipant = $quest->participants()->where('character_id', '!=', $reporterChar->id)->first();
        $this->assertEquals(355.00, $otherParticipant->earned_quest_xp);
        $this->assertEquals(0.00, $otherParticipant->earned_report_xp);
    }

    /**
     * Requirement 4.2:
     * KIA durumunda %50, MIA durumunda %90 miras kaldığını test et.
     * Clerk karakterlerin miras alamadığını (0 XP) doğrula.
     */
    public function test_graveyard_inheritance_kia_mia_and_bailiff_multipliers(): void
    {
        $service = new GraveyardService;

        $questXp = 1000.00;
        $reportXp = 200.00;
        $wikiXp = 100.00;
        $exCharXp = 500.00;
        $bailiffXp = 400.00;

        // Wiki and Bailiff XP stay with the player; earlier inherited XP carries over in full.
        $regularPool = 1200.00;

        $kiaResult = $service->calculateTransferredXp('KIA', $questXp, $reportXp, $wikiXp, $exCharXp, $bailiffXp);
        $this->assertEquals(0.50, $kiaResult['rate']);
        $this->assertEquals(0, $kiaResult['bailiff_transferred']);
        $this->assertEquals($regularPool, $kiaResult['regular_pool']);
        $this->assertEquals(500, $kiaResult['inherited_carried']);
        $this->assertEquals(1100, $kiaResult['transferred_xp']);

        $miaResult = $service->calculateTransferredXp('MIA', $questXp, $reportXp, $wikiXp, $exCharXp, $bailiffXp);
        $this->assertEquals(0.90, $miaResult['rate']);
        $this->assertEquals(0, $miaResult['bailiff_transferred']);
        $this->assertEquals(1580, $miaResult['transferred_xp']);
        $this->assertEquals(0, $service->calculateTransferredXp('KIA', 1, 0, 0, 0, 0)['transferred_xp']);

        // --- Database Snapshot & Clerk/Main Miras Enjeksiyonu ---
        $user = User::factory()->create();
        $deadChar = Character::create([
            'user_id' => $user->id,
            'name' => 'Fallen Hero',
            'status' => 'ACTIVE',
            'quest_xp' => $questXp,
            'report_xp' => $reportXp,
            'wiki_xp' => $wikiXp,
            'ex_char_xp' => $exCharXp,
            'bailiff_xp' => $bailiffXp,
        ]);

        $graveyardRecord = $service->recordDeathSnapshot($deadChar, 'KIA');
        $this->assertEquals('KIA', $deadChar->fresh()->status);
        $this->assertEquals(1100, $graveyardRecord->transferred_xp);

        // MAIN Karakter miras alabilmeli
        $mainChar = Character::create([
            'user_id' => $user->id,
            'name' => 'Next Main Hero',
            'character_type' => 'MAIN',
            'status' => 'ACTIVE',
        ]);
        PlayerXp::create(['user_id' => $user->id, 'character_name' => $mainChar->name, 'total_xp' => 0]);
        $service->injectInheritance($mainChar, $deadChar->id);
        $this->assertEquals(1100, $mainChar->fresh()->ex_char_xp);

        // CLERK Karakter miras alamaz (ex_char_xp = 0)
        $clerkChar = Character::create([
            'user_id' => $user->id,
            'name' => 'Guild Clerk Officer',
            'character_type' => 'CLERK',
            'status' => 'ACTIVE',
        ]);
        $service->injectInheritance($clerkChar);
        $this->assertEquals(0.00, $clerkChar->fresh()->ex_char_xp);
    }

    public function test_inheritance_requires_owned_explicit_predecessor_and_preserves_existing_xp(): void
    {
        $service = new GraveyardService;
        $owner = User::factory()->create();
        $predecessor = Character::create(['user_id' => $owner->id, 'name' => 'Predecessor', 'quest_xp' => 101]);
        $service->recordDeathSnapshot($predecessor, 'MIA');
        $successor = Character::create(['user_id' => $owner->id, 'name' => 'Successor']);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => $successor->name, 'total_xp' => 0]);

        try {
            $service->injectInheritance($successor);
            $this->fail('A predecessor must be selected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('explicit predecessor', $exception->getMessage());
        }
        $other = User::factory()->create();
        $otherCharacter = Character::create(['user_id' => $other->id, 'name' => 'Other']);
        try {
            $service->injectInheritance($otherCharacter, $predecessor->id);
            $this->fail('Another player cannot inherit the snapshot.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('owned KIA or MIA', $exception->getMessage());
        }
        $service->injectInheritance($successor, $predecessor->id);
        $this->assertEquals(90, $successor->fresh()->ex_char_xp);
        $service->injectInheritance($successor->fresh(), $predecessor->id);
        $this->assertEquals(90, $successor->fresh()->ex_char_xp);
        $this->assertEquals(90, PlayerXp::where('character_name', 'Successor')->firstOrFail()->total_xp);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'Second Successor']);
        try {
            $service->injectInheritance($second, $predecessor->id);
            $this->fail('One predecessor cannot transfer to two successors.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('already transferred', $exception->getMessage());
        }
    }

    public function test_duplicate_death_snapshot_is_rejected(): void
    {
        $owner = User::factory()->create();
        $character = Character::create(['user_id' => $owner->id, 'name' => 'Fallen']);
        $service = new GraveyardService;
        $service->recordDeathSnapshot($character, 'KIA');

        $this->expectExceptionMessage('already has a death snapshot');
        $service->recordDeathSnapshot($character, 'KIA');
    }

    public function test_inheritance_chain_recalculates_when_an_earlier_predecessor_is_linked(): void
    {
        $service = new GraveyardService;
        $owner = User::factory()->create();
        $first = Character::create(['user_id' => $owner->id, 'name' => 'First', 'quest_xp' => 101]);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'Second', 'quest_xp' => 10]);
        $third = Character::create(['user_id' => $owner->id, 'name' => 'Third', 'quest_xp' => 7]);
        $fourth = Character::create(['user_id' => $owner->id, 'name' => 'Fourth']);
        foreach ([$second, $third, $fourth] as $character) {
            PlayerXp::create(['user_id' => $owner->id, 'character_name' => $character->name,
                'mission_xp' => $character->quest_xp ?? 0, 'total_xp' => $character->total_xp]);
        }
        $service->recordDeathSnapshot($first, 'MIA');
        $service->recordDeathSnapshot($second, 'KIA');
        $service->injectInheritance($third, $second->id);
        $service->recordDeathSnapshot($third->fresh(), 'MIA');
        $service->injectInheritance($fourth, $third->id);
        // Third: floor(7 x 0.9) + 5 inherited = 11.
        $this->assertEquals(11, $fourth->fresh()->ex_char_xp);

        $service->injectInheritance($second->fresh(), $first->id);
        $this->assertEquals(90, $second->fresh()->ex_char_xp);
        $this->assertEquals(95, $third->fresh()->ex_char_xp);
        $this->assertEquals(101, $fourth->fresh()->ex_char_xp);
        $this->assertEquals(101, PlayerXp::where('character_name', 'Fourth')->firstOrFail()->total_xp);
        $this->assertEquals(95, $second->graveyardRecord()->firstOrFail()->transferred_xp);
        $this->assertEquals(101, $third->graveyardRecord()->firstOrFail()->transferred_xp);
        $service->injectInheritance($second->fresh(), $first->id);
        $this->assertEquals(101, $fourth->fresh()->total_xp);
    }

    public function test_inheritance_chain_conflict_rolls_back_every_update(): void
    {
        $service = new GraveyardService;
        $owner = User::factory()->create();
        $first = Character::create(['user_id' => $owner->id, 'name' => 'Older', 'quest_xp' => 100]);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'Middle', 'quest_xp' => 10]);
        $third = Character::create(['user_id' => $owner->id, 'name' => 'Younger']);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'Middle', 'mission_xp' => 10, 'total_xp' => 10]);
        $tracker = PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'Younger', 'total_xp' => 0]);
        $service->recordDeathSnapshot($first, 'KIA');
        $service->recordDeathSnapshot($second, 'KIA');
        $service->injectInheritance($third, $second->id);
        $tracker->refresh()->update(['extra_xp' => 999]);

        try {
            $service->injectInheritance($second->fresh(), $first->id);
            $this->fail('A conflicting tracker must roll back the entire chain.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('do not agree', $exception->getMessage());
        }
        $this->assertNull($second->fresh()->inheritance_predecessor_id);
        $this->assertEquals(0, $second->fresh()->ex_char_xp);
        $this->assertEquals(5, $second->graveyardRecord()->firstOrFail()->transferred_xp);
        $this->assertEquals(5, $third->fresh()->ex_char_xp);
    }

    public function test_matching_historical_inheritance_can_be_linked_without_being_added_twice(): void
    {
        $service = new GraveyardService;
        $owner = User::factory()->create();
        $first = Character::create(['user_id' => $owner->id, 'name' => 'Original', 'quest_xp' => 100]);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'Historical', 'ex_char_xp' => 50]);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'Historical', 'extra_xp' => 50, 'total_xp' => 50]);
        $service->recordDeathSnapshot($first, 'KIA');
        $service->injectInheritance($second, $first->id);
        $this->assertEquals(50, $second->fresh()->total_xp);
        $this->assertEquals($first->id, $second->fresh()->inheritance_predecessor_id);
        $this->assertEquals(50, PlayerXp::where('character_name', 'Historical')->firstOrFail()->total_xp);
    }

    public function test_inheritance_rejects_cycles_without_changing_the_chain(): void
    {
        $service = new GraveyardService;
        $owner = User::factory()->create();
        $first = Character::create(['user_id' => $owner->id, 'name' => 'Cycle First', 'quest_xp' => 100]);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'Cycle Second']);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'Cycle Second', 'total_xp' => 0]);
        $service->recordDeathSnapshot($first, 'KIA');
        $service->injectInheritance($second, $first->id);
        $service->recordDeathSnapshot($second->fresh(), 'KIA');
        try {
            $service->injectInheritance($first->fresh(), $second->id);
            $this->fail('A cycle must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('cycle', $exception->getMessage());
        }
        $this->assertNull($first->fresh()->inheritance_predecessor_id);
        $this->assertEquals(50, $second->fresh()->ex_char_xp);
    }

    public function test_inheritance_does_not_overwrite_a_conflicting_character_xp_record(): void
    {
        $service = new GraveyardService();
        $owner = User::factory()->create();
        $first = Character::create(['user_id' => $owner->id, 'name' => 'XP Source', 'quest_xp' => 100]);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'XP Target']);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'XP Target', 'total_xp' => 0]);
        \App\Models\CharacterXp::create(['character_id' => $second->id, 'total_xp' => 3]);
        $service->recordDeathSnapshot($first, 'KIA');

        try {
            $service->injectInheritance($second, $first->id);
            $this->fail('A conflicting XP snapshot must not be overwritten.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('do not agree', $exception->getMessage());
        }
        $this->assertNull($second->fresh()->inheritance_predecessor_id);
        $this->assertEquals(3, $second->xpRecord()->firstOrFail()->total_xp);
        $this->assertEquals(0, PlayerXp::where('character_name', 'XP Target')->firstOrFail()->total_xp);
    }

    public function test_inheritance_preserves_margrave_u_level_bonus(): void
    {
        $service = new GraveyardService();
        $owner = User::factory()->create();
        $first = Character::create(['user_id' => $owner->id, 'name' => 'Fallen for Margrave', 'quest_xp' => 100]);
        $rank = \App\Models\Rank::create(['name' => 'Margrave (U)', 'hierarchy_order' => 7]);
        $second = Character::create(['user_id' => $owner->id, 'name' => 'Margrave successor']);
        $second->rank_id = $rank->id;
        $second->current_level = 2;
        $second->saveQuietly();
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => $second->name, 'rank' => 'Margrave (U)', 'level' => 2]);
        $service->recordDeathSnapshot($first, 'KIA');

        $service->injectInheritance($second, $first->id);
        $this->assertEquals(2, $second->fresh()->current_level);
        $this->assertDatabaseHas('player_xps', ['character_name' => $second->name, 'rank' => 'Margrave (U)', 'level' => 2]);
    }

    public function test_inheritance_rejects_stale_snapshot_and_preserves_existing_xp(): void
    {
        $owner = User::factory()->create();
        $predecessor = Character::create(['user_id' => $owner->id, 'name' => 'Stale Fallen', 'quest_xp' => 100]);
        $service = new GraveyardService;
        $snapshot = $service->recordDeathSnapshot($predecessor, 'KIA');
        $snapshot->update(['transferred_xp' => 999]);
        $successor = Character::create(['user_id' => $owner->id, 'name' => 'Stale Successor']);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => $successor->name, 'total_xp' => 0]);

        try {
            $service->injectInheritance($successor, $predecessor->id);
            $this->fail('A stale snapshot must be reviewed.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('manual review', $exception->getMessage());
        }
        $this->assertEquals(0, $successor->fresh()->total_xp);
        $this->assertNull($successor->fresh()->inheritance_predecessor_id);
    }

    public function test_inheritance_rejects_stale_snapshot_even_when_transfer_total_is_unchanged(): void
    {
        $owner = User::factory()->create();
        $predecessor = Character::create(['user_id' => $owner->id, 'name' => 'Changed Fallen', 'quest_xp' => 100]);
        $service = new GraveyardService();
        $service->recordDeathSnapshot($predecessor, 'KIA');
        $predecessor = $predecessor->fresh();
        $predecessor->quest_xp = 90;
        $predecessor->report_xp = 10;
        $predecessor->saveQuietly();
        $successor = Character::create(['user_id' => $owner->id, 'name' => 'Changed Successor']);
        PlayerXp::create(['user_id' => $owner->id, 'character_name' => $successor->name, 'total_xp' => 0]);

        try {
            $service->injectInheritance($successor, $predecessor->id);
            $this->fail('A snapshot with stale components must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('snapshot no longer agree', $exception->getMessage());
        }
        $this->assertNull($successor->fresh()->inheritance_predecessor_id);
    }

    public function test_batch_xp_mutation_rolls_back_when_an_inheritance_link_is_present(): void
    {
        $owner = User::factory()->create();
        $source = Character::create(['user_id' => $owner->id, 'name' => 'Linked Source', 'status' => 'KIA']);
        $target = Character::create(['user_id' => $owner->id, 'name' => 'Linked Target']);
        $target->inheritance_predecessor_id = $source->id;
        $target->saveQuietly();
        $independent = PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'Independent', 'total_xp' => 0]);
        $linked = PlayerXp::create(['user_id' => $owner->id, 'character_name' => 'Linked Target', 'total_xp' => 0]);
        try {
            app(PlayerXpService::class)->batchAddQuickXp([$independent->id, $linked->id], 100);
            $this->fail('Linked XP cannot be changed through the tracker.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('inheritance link', $exception->getMessage());
        }
        $this->assertEquals(0, $independent->fresh()->total_xp);
        $this->assertEquals(0, $linked->fresh()->total_xp);
    }

    /**
     * Requirement 4.3:
     * Lonca kasası harcamasında `character_id = null` iken transaction'ın başarıyla çalıştığını teyit et.
     */
    public function test_guild_vault_expense_with_null_character_id(): void
    {
        $service = new GuildAccountingService;

        // 1. Create Guild Vault with initial balance 5000 SP
        $vault = GuildVault::create([
            'name' => 'Valiant Main Vault',
            'balance_sp' => 5000.00,
        ]);

        // 2. Perform corporate guild expense transaction (character_id is null)
        $expenseAmount = 1250.00;
        $ledgerEntry = $service->recordGuildExpense(
            $vault->id,
            $expenseAmount,
            'Guild Hall fortification repairs'
        );

        // Verify transaction result
        $this->assertNotNull($ledgerEntry->id);
        $this->assertNull($ledgerEntry->character_id);
        $this->assertEquals($vault->id, $ledgerEntry->guild_vault_id);
        $this->assertEquals(FinancialLedger::ENTITY_GUILD_RESERVE, $ledgerEntry->entity_type);
        $this->assertEquals(-1250.00, $ledgerEntry->amount_sp);
        $this->assertEquals(3750.00, $ledgerEntry->balance_after_sp);
        $this->assertEquals('WITHDRAWAL', $ledgerEntry->transaction_type);

        // Verify Vault balance updated
        $vault->refresh();
        $this->assertEquals(3750.00, (float) $vault->balance_sp);

        // 3. Verify Scopes
        $user = User::factory()->create();
        $char = Character::create(['user_id' => $user->id, 'name' => 'Test Character', 'allowance_sp' => 100.00]);
        $service->recordCharacterShare($char->id, 50.00, 'Mission reward');

        $guildEntries = FinancialLedger::forGuild()->get();
        $this->assertTrue($guildEntries->contains('id', $ledgerEntry->id));

        $charEntries = FinancialLedger::forCharacter($char->id)->get();
        $this->assertFalse($charEntries->contains('id', $ledgerEntry->id));
    }

    /**
     * Extra Verification: Character XP calculations, dynamic levels, and Margrave (U).
     */
    public function test_character_xp_service_floors_and_margrave_u(): void
    {
        $xpService = new CharacterXpService;

        // Inactive floor thresholds (Sütun N)
        $this->assertEquals(0.00, $xpService->calculateInactiveFloor(0));
        $this->assertEquals(0.00, $xpService->calculateInactiveFloor(1));
        $this->assertEquals(1300.00, $xpService->calculateInactiveFloor(2));
        $this->assertEquals(1300.00, $xpService->calculateInactiveFloor(3));
        $this->assertEquals(3300.00, $xpService->calculateInactiveFloor(4));
        $this->assertEquals(3300.00, $xpService->calculateInactiveFloor(5));
        $this->assertEquals(6000.00, $xpService->calculateInactiveFloor(6));
        $this->assertEquals(6000.00, $xpService->calculateInactiveFloor(7));
        $this->assertEquals(10000.00, $xpService->calculateInactiveFloor(8));
        $this->assertEquals(10000.00, $xpService->calculateInactiveFloor(9));
        $this->assertEquals(15000.00, $xpService->calculateInactiveFloor(10));
        $this->assertEquals(15000.00, $xpService->calculateInactiveFloor(15));

        // Clerk fixed floor (3300)
        $this->assertEquals(3300.00, CharacterXpService::CLERK_FLOOR_XP);
        // Margrave (U) gets +1 level
        // e.g. at 0 XP, normal level is 1; Margrave (U) becomes 2
        $normalLevel = $xpService->calculateLevel(0, 'Aday');
        $this->assertEquals(1, $normalLevel);

        $margraveLevel = $xpService->calculateLevel(0, 'Margrave (U)');
        $this->assertEquals(2, $margraveLevel);
        $this->assertEquals(3300, $xpService->nextLevelThreshold(1300, 'Margrave (U)'));
        $this->assertNull($xpService->nextLevelThreshold(1700000, 'Margrave (U)'));
    }

    public function test_clerk_rank_xp_remains_fixed_when_quest_and_report_xp_increase(): void
    {
        $user = User::factory()->create();
        $character = Character::create([
            'user_id' => $user->id, 'name' => 'Clerk floor', 'character_type' => 'CLERK',
            'quest_xp' => 1000, 'report_xp' => 300,
        ]);
        (new CharacterXpService)->syncCharacter($character);
        $this->assertEquals(3300, $character->fresh()->rank_floor_xp);
        $this->assertEquals(4600, $character->fresh()->total_xp);
        $this->assertEquals(3, $character->fresh()->current_level);
    }

    public function test_synchronization_preserves_existing_rank_xp_without_inventing_an_expert_pool_share(): void
    {
        $user = User::factory()->create();
        $rank = \App\Models\Rank::firstOrCreate(['name' => 'Uzman']);
        $character = Character::create([
            'user_id' => $user->id, 'name' => 'Expert snapshot',
            'rank_floor_xp' => 137050, 'quest_xp' => 1000,
        ]);
        $character->rank_id = $rank->id;
        $character->saveQuietly();

        (new CharacterXpService)->syncCharacter($character->fresh());
        $this->assertEquals(137050, $character->fresh()->rank_floor_xp);
        $this->assertEquals(138050, $character->fresh()->total_xp);

        $character->rank_floor_xp = 0;
        $character->saveQuietly();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot synchronize an expert without a verified rank XP snapshot');
        (new CharacterXpService)->syncCharacter($character->fresh());
    }

    public function test_margrave_bonus_survives_synchronization(): void
    {
        $user = User::factory()->create();
        $rank = \App\Models\Rank::firstOrCreate(['name' => 'Margrave (U)']);
        $character = Character::create(['user_id' => $user->id, 'name' => 'Margrave bonus', 'rank_id' => $rank->id]);
        $character->rank_id = $rank->id;
        $character->saveQuietly();
        (new CharacterXpService)->syncCharacter($character->fresh());
        $this->assertEquals(2, $character->fresh()->current_level);
    }

    /**
     * Extra Verification: Quest scopes and relations.
     */
    public function test_quest_scopes_and_character_relations(): void
    {
        $user = User::factory()->create();
        $char = Character::create(['user_id' => $user->id, 'name' => 'Recruit', 'status' => 'ACTIVE']);

        $recruitingQuest = Quest::create([
            'title' => 'Recruiting Quest',
            'board_status' => 'RECRUITING',
            'min_level' => 1,
            'max_level' => 5,
            'max_party_size' => 4,
        ]);

        $approvedQuest = Quest::create([
            'title' => 'Approved Quest',
            'board_status' => 'APPROVED',
            'min_level' => 1,
            'max_level' => 10,
        ]);

        $this->assertTrue(Quest::recruiting()->get()->contains('id', $recruitingQuest->id));
        $this->assertFalse(Quest::recruiting()->get()->contains('id', $approvedQuest->id));

        $this->assertTrue(Quest::approved()->get()->contains('id', $approvedQuest->id));
        $this->assertFalse(Quest::approved()->get()->contains('id', $recruitingQuest->id));

        // Character activeQuests relation
        QuestParticipant::create([
            'quest_id' => $recruitingQuest->id,
            'character_id' => $char->id,
            'attendance_status' => QuestParticipant::STATUS_APPLIED,
        ]);

        $this->assertEquals(1, $char->activeQuests()->count());
        $this->assertEquals($recruitingQuest->id, $char->activeQuests()->first()->id);
    }
}
