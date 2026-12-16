<?php

namespace App\ValiantShade\Http\Controllers;

use App\ValiantShade\Http\Controllers\Controller;
use App\ValiantShade\Services\CharacterTraitsService;
use App\ValiantShade\Services\PathfinderFeatsService;
use App\Models\CharacterFeat;
use App\Models\CharacterProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FeatsListController extends Controller
{
    protected PathfinderFeatsService $featsService;
    protected CharacterTraitsService $traitsService;

    public function __construct(PathfinderFeatsService $featsService, CharacterTraitsService $traitsService)
    {
        $this->featsService = $featsService;
        $this->traitsService = $traitsService;
    }

    /**
     * Display the Feats List & Character Progression Dashboard.
     */
    public function index(Request $request)
    {
        $featsInitialized = $this->featsService->ensureInitialized();

        $sortBy = $request->query('sort', 'name_asc');
        $characters = $this->featsService->getCharactersList($sortBy);
        $selectedChar = $request->query('character');

        // Check if selected character exists, otherwise pick the user's own or the first
        if (empty($selectedChar) || !$characters->contains('character_name', $selectedChar)) {
            $selectedChar = ($characters->firstWhere('user_id', $request->user()->id) ?? $characters->first())?->character_name ?? '';
        }

        $dossier = $this->featsService->getCharacterDossier($selectedChar);
        $traitsProgression = $this->traitsService->getCharacterTraitsProgression($selectedChar, $dossier['profile'] ?? null);
        $masterTable = $this->featsService->getMasterFeatsTable($sortBy);
        $library = $this->featsService->getCommonFeatsLibrary();
        $activeView = $request->query('view', 'dossier'); // 'dossier' (orange sheet) or 'table' (google sheet)
        $isAdmin = $request->user()->isAdmin();
        $races = collect(require config_path('enums/races.php'))
            ->filter(fn ($race) => isset($race['race_points']) && is_numeric($race['race_points']) && (float) $race['race_points'] <= 20)
            ->sortBy('name');
        $classes = collect(require config_path('enums/classes.php'))->sortBy('name');
        $openSlotCounts = $this->featsService->getOpenSlotCounts($characters);
        $canManageAll = $request->user()->hasPermission('hr.create');
        $canEditStats = $request->user()->hasPermission('hr.update');
        $canCreateFeat = $this->mayChange($request, $selectedChar, 'hr.create');
        $canUpdateFeat = $this->mayChange($request, $selectedChar, 'hr.update');
        $canDeleteFeat = $this->mayChange($request, $selectedChar, 'hr.delete');
        $canEditTraits = $this->mayChange($request, $selectedChar, 'hr.create', 'hr.update');
        $owners = $isAdmin ? User::query()->orderBy('name')->get(['id', 'name']) : collect();

        return view('valiant-shade.content.pages.pages-feats-list', compact(
            'characters',
            'featsInitialized',
            'selectedChar',
            'dossier',
            'traitsProgression',
            'masterTable',
            'library',
            'activeView',
            'sortBy',
            'isAdmin',
            'races',
            'classes',
            'canCreateFeat',
            'canUpdateFeat',
            'canDeleteFeat',
            'canEditTraits',
            'canEditStats',
            'canManageAll',
            'openSlotCounts',
            'owners'
        ));
    }

    /**
     * Feats and traits may be changed with an hr permission, or by the player who owns the character.
     */
    private function mayChange(Request $request, ?string $characterName, string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($request->user()->hasPermission($permission)) {
                return true;
            }
        }

        // Feats are linked by name, so every profile with that name must belong to the player.
        $owners = CharacterProfile::query()->where('character_name', (string) $characterName)->pluck('user_id');

        return $owners->isNotEmpty() && $owners->every(fn ($id) => (int) $id === (int) $request->user()->id);
    }

    public function createCharacter(Request $request, UserProfile $userProfile): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $races = collect(require config_path('enums/races.php'))
            ->filter(fn ($race) => isset($race['race_points']) && is_numeric($race['race_points']) && (float) $race['race_points'] <= 20)
            ->pluck('name')->all();
        $classes = collect(require config_path('enums/classes.php'))->pluck('name')->all();
        $validated = $request->validate([
            'owner_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'race' => ['required', 'string', Rule::in($races)],
            'class_name' => ['required', 'string', Rule::in($classes)],
        ]);
        $owner = User::findOrFail($validated['owner_id']);

        return app(\App\ValiantShade\Services\ExpertPoolService::class)->transaction(fn () => $userProfile->createCharacterForUser($request, $owner));
    }

    /**
     * Store a new feat or class ability.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($this->mayChange($request, $request->string('character_name')->toString(), 'hr.create'), 403);
        $validated = $request->validate([
            'character_name' => ['required', 'string', 'max:100', Rule::exists('character_profiles', 'character_name')->whereNull('deleted_at')],
            'level'          => ['required', 'integer', 'min:1', 'max:20'],
            'slot_type'      => ['required', 'string', 'in:standard,racial_bonus,class_bonus,class_talent,trait,reserve'],
            'feat_name'      => ['required', 'string', 'max:255'],
            'class_feat_name'=> ['nullable', 'string', 'max:255'],
            'category'       => ['nullable', 'string', 'max:100'],
            'prerequisites'  => ['nullable', 'string', 'max:255'],
            'notes'          => ['nullable', 'string', 'max:500'],
            'is_class_feat'  => ['nullable', 'boolean'],
        ]);

        $feat = $this->featsService->storeFeat($validated);

        return response()->json([
            'success' => true,
            'message' => __('Feat successfully recorded to character progression.'),
            'feat'    => $feat,
        ]);
    }

    /**
     * Update an existing feat.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless($this->mayChange($request, CharacterFeat::find($id)?->character_name, 'hr.update'), 403);
        $validated = $request->validate([
            'level'          => ['sometimes', 'integer', 'min:1', 'max:20'],
            'slot_type'      => ['sometimes', 'string', 'in:standard,racial_bonus,class_bonus,class_talent,trait,reserve'],
            'feat_name'      => ['required', 'string', 'max:255'],
            'class_feat_name'=> ['nullable', 'string', 'max:255'],
            'category'       => ['nullable', 'string', 'max:100'],
            'prerequisites'  => ['nullable', 'string', 'max:255'],
            'notes'          => ['nullable', 'string', 'max:500'],
            'is_class_feat'  => ['nullable', 'boolean'],
        ]);

        $feat = $this->featsService->updateFeat($id, $validated);

        return response()->json([
            'success' => true,
            'message' => __('Feat updated successfully.'),
            'feat'    => $feat,
        ]);
    }

    /**
     * Delete a feat.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        abort_unless($this->mayChange($request, CharacterFeat::find($id)?->character_name, 'hr.delete'), 403);
        $deleted = $this->featsService->deleteFeat($id);

        return response()->json([
            'success' => $deleted,
            'message' => $deleted ? __('Feat removed from character.') : __('Failed to remove feat.'),
        ]);
    }

    /**
     * Update character profile stats (Attributes, Class, Level).
     */
    public function updateStats(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('hr.update'), 403);
        $profile = CharacterProfile::where('character_name', $request->input('character_name'))->firstOrFail();
        $races = collect(require config_path('enums/races.php'))
            ->filter(fn ($race) => isset($race['race_points']) && is_numeric($race['race_points']) && (float) $race['race_points'] <= 20)
            ->pluck('name')->push($profile->race)->filter()->all();
        $classes = collect(require config_path('enums/classes.php'))->pluck('name')->push($profile->class_name)->filter()->all();
        $validated = $request->validate([
            'character_name' => ['required', 'string', 'max:100'],
            'race'           => ['nullable', 'string', 'max:100', Rule::in($races)],
            'class_name'     => ['nullable', 'string', 'max:100', Rule::in($classes)],
            'archetype'      => ['nullable', 'string', 'max:100'],
            'level'          => ['required', 'integer', 'min:1', 'max:20'],
            'rank'           => ['nullable', 'string', 'max:50'],
            'str'            => ['nullable', 'integer', 'min:1', 'max:40'],
            'dex'            => ['nullable', 'integer', 'min:1', 'max:40'],
            'con'            => ['nullable', 'integer', 'min:1', 'max:40'],
            'int'            => ['nullable', 'integer', 'min:1', 'max:40'],
            'wis'            => ['nullable', 'integer', 'min:1', 'max:40'],
            'cha'            => ['nullable', 'integer', 'min:1', 'max:40'],
            'hp'             => ['nullable', 'integer', 'min:1', 'max:1000'],
            'bab'            => ['nullable', 'string', 'max:50'],
            'fort_save'      => ['nullable', 'string', 'max:50'],
            'ref_save'       => ['nullable', 'string', 'max:50'],
            'will_save'      => ['nullable', 'string', 'max:50'],
            'notes'          => ['nullable', 'string', 'max:1000'],
        ]);

        $profile = $this->featsService->updateProfileStats(
            $validated['character_name'],
            $validated,
            $request->user()->isAdmin()
        );

        return response()->json([
            'success' => true,
            'message' => __('Character stats updated successfully.'),
            'profile' => $profile,
        ]);
    }

    /**
     * Reset all feats and profiles to initial defaults (testing only).
     */
    public function resetExcel(): JsonResponse
    {
        if (!app()->environment('testing')) {
            return response()->json([
                'success' => false,
                'message' => __('Demo karakterler kaldırılmıştır. Gerçek hesap karakterleri koruma altındadır.'),
            ], 403);
        }

        $this->featsService->seedDefaults();

        return response()->json([
            'success' => true,
            'message' => __('Feats and character sheets successfully restored!'),
        ]);
    }

    /**
     * Delete a character and all their associated feats from the system.
     */
    public function deleteCharacter(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        return response()->json([
            'success' => false,
            'message' => __('Site genelinde karakter silme henüz desteklenmiyor; ilişkili kayıtlar korunuyor.'),
        ], 409);
    }

    /**
     * Save an assigned trait for a character in a specific slot (Üye, Kıdemli, Uzman).
     */
    public function saveTrait(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'character_name' => ['required', 'string'],
            'slot_key'       => ['required', 'string', 'in:uye,kidemli,uzman'],
            'trait_name'     => ['required', 'string', 'max:255'],
            'category'       => ['nullable', 'string', 'max:100'],
            'description'    => ['nullable', 'string', 'max:1000'],
            'source_url'     => ['nullable', 'string', 'max:500'],
        ]);

        abort_unless($this->mayChange($request, $validated['character_name'], 'hr.create', 'hr.update'), 403);
        $res = $this->traitsService->saveTrait($validated['character_name'], $validated['slot_key'], $validated);
        return response()->json($res, $res['status'] ?? 200);
    }

    /**
     * Clear an assigned trait from a character slot.
     */
    public function clearTrait(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'character_name' => ['required', 'string'],
            'slot_key'       => ['required', 'string', 'in:uye,kidemli,uzman'],
        ]);

        abort_unless($this->mayChange($request, $validated['character_name'], 'hr.create', 'hr.update'), 403);
        $res = $this->traitsService->clearTrait($validated['character_name'], $validated['slot_key']);
        return response()->json($res, $res['status'] ?? 200);
    }

    /**
     * Search the Pathfinder Traits Catalog.
     */
    public function searchTraits(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $traits = $this->traitsService->searchCatalog($q, 100, (string) $request->query('category', ''));

        return response()->json([
            'success' => true,
            'traits'  => $traits,
            'total'   => count($traits),
        ]);
    }
}
