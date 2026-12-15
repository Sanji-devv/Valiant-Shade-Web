<?php

namespace App\ValiantShade\Http\Controllers;

use App\Models\QuestNarrativeReport;
use App\Models\User;
use App\ValiantShade\Services\CharacterAssignmentService;
use App\ValiantShade\Services\ExcelXpCalculator;
use App\ValiantShade\Services\NewCharacterService;
use App\ValiantShade\Services\QuestReportService;
use App\ValiantShade\Services\ValiantShadeRouteAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuestReportsController extends Controller
{
    public function __construct(
        protected QuestReportService $service
    ) {}

    /**
     * Display the Quest Reports (Görev Raporları) page.
     */
    public function index(Request $request): View|JsonResponse
    {
        $filters = [
            'type' => $request->get('type', 'all'),
            'gm' => $request->get('gm', 'all'),
            'level' => $request->get('level', 'all'),
            'search' => $request->get('search'),
        ];

        $reports = $this->service->getReports($filters);
        $stats = $this->service->getStatistics();
        $gms = $this->service->getDistinctGms();
        $adventurers = $this->service->getAvailableAdventurers();
        $guildPoolData = $this->service->getGuildPoolData();
        $characterLevels = $this->service->getCharacterLevels();
        $archiveLinks = $this->buildArchiveLinks($reports);
        $unclaimedCharacters = $this->unclaimedCharacters($request);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'reports' => $reports,
                'stats' => $stats,
                'gms' => $gms,
                'adventurers' => $adventurers,
                'guildPoolData' => $guildPoolData,
                'characterLevels' => $characterLevels,
                'archiveLinks' => $archiveLinks,
            ]);
        }

        $players = User::orderBy('name')->pluck('name')->filter()
            ->reject(fn (string $name) => str_starts_with(mb_strtolower($name), 'unknown'))->unique()->values();

        return view('valiant-shade.content.pages.pages-quest-reports', compact(
            'players',
            'reports',
            'stats',
            'gms',
            'adventurers',
            'filters',
            'guildPoolData',
            'characterLevels',
            'unclaimedCharacters',
            'archiveLinks'
        ));
    }

    /**
     * Import a master-sheet JSON file into the report archive and quest tables.
     */
    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required|file|max:20480',
        ]);

        try {
            $rows = json_decode(
                file_get_contents($validated['file']->getRealPath()),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            return response()->json([
                'success' => false,
                'message' => __('The selected file is not valid JSON.'),
            ], 422);
        }

        if (! is_array($rows) || ! array_is_list($rows) || ! collect($rows)->contains(
            fn ($row) => is_array($row) && trim((string) ($row['Görev adı'] ?? '')) !== ''
        )) {
            return response()->json([
                'success' => false,
                'message' => __('No quest reports were found in the JSON file.'),
            ], 422);
        }

        try {
            $exitCode = Artisan::call('migrate', [
                '--force' => true,
                '--no-interaction' => true,
                '--path' => [
                    'database/migrations/2026_11_16_000001_create_quest_report_xp_distributions_table.php',
                    'database/migrations/2026_11_16_000002_create_quest_report_xp_entries_table.php',
                ],
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => __('Database migration failed. No reports were imported. Check the server logs.'),
            ], 500);
        }

        if ($exitCode !== 0) {
            Log::error('Quest report import migration failed.', [
                'exit_code' => $exitCode,
                'output' => Artisan::output(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('Database migration failed. No reports were imported. Check the server logs.'),
            ], 500);
        }

        $result = $this->service->importReports($rows);

        return response()->json([
            'success' => true,
            'message' => __(':imported reports were added; :skipped existing or invalid rows were skipped.', [
                'imported' => $result['imported'],
                'skipped' => $result['skipped'],
            ]),
            ...$result,
            'stats' => $this->service->getStatistics(),
            'gms' => $this->service->getDistinctGms(),
        ]);
    }

    /**
     * Get a specific mission report by ID for detail/edit modal.
     */
    public function show(int|string $id): JsonResponse
    {
        $report = $this->service->getReportById($id);

        if (! $report) {
            return response()->json([
                'success' => false,
                'message' => __('Quest report not found.'),
            ], 404);
        }

        return response()->json([
            'success' => true,
            'report' => $report,
        ]);
    }

    /**
     * Store a newly created quest report with live formula calculation.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'date' => 'required|string|max:50',
            'mq' => 'nullable|string|in:none,main,epic,✗,✓,✓✓,🗸🗸,side',
            'tier_type' => 'nullable|string',
            'level' => 'required|integer|min:1|max:20',
            'total_xp' => 'nullable|numeric',
            'depo_status' => 'nullable',
            'rapor_cut' => 'nullable|numeric|min:0',
            'extra_reward' => 'nullable|numeric|min:0',
            'gm' => 'required|string|max:100',
            'reporter' => 'required|string|max:100',
            'other_players' => 'nullable|array',
            'location' => 'nullable|string|max:255',
            'enemies' => 'nullable|string|max:255',
            'report_summary' => 'nullable|string',
            'full_report' => 'nullable|string',
            'status' => 'nullable|string|in:success,failed',
            'distribute_xp_auto' => 'nullable|boolean',
            'auto_party_level' => 'nullable|boolean',
            'depo_cut_override' => 'nullable|numeric|min:0',
            'other_players.*' => 'required|string|max:100|distinct:ignore_case',
        ] + $this->newCharacterRules());
        $this->authorizeCharacterChanges($request, $validated);

        $distributeResult = null;
        $newReport = $this->service->createReport($validated, $distributeResult);

        return response()->json([
            'success' => true,
            'message' => __('Quest report saved successfully.'),
            'report' => $newReport,
            'stats' => $this->service->getStatistics(),
            'gms' => $this->service->getDistinctGms(),
            'unclaimedCharacters' => $this->unclaimedCharacters($request),
            'distribution' => $distributeResult,
            'characterLevels' => $this->service->getCharacterLevels(),
        ]);
    }

    /**
     * Starting level of a character that is not registered yet, for the report form.
     */
    public function startingCharacter(Request $request, NewCharacterService $characters): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:100',
            'player' => 'nullable|string|max:100',
            'rank' => ['nullable', Rule::in(NewCharacterService::RANKS)],
            'fates' => 'nullable|array',
            'fates.*' => ['required', Rule::in(NewCharacterService::FATES)],
        ]);
        $player = $characters->findPlayer($validated['player'] ?? null);
        // A registered character without a known player keeps its XP, so it has its own calculation.
        $unclaimed = isset($validated['name']) && $request->user()?->isAdmin()
            ? app(CharacterAssignmentService::class)->previewUnclaimed($validated['name'], $validated['rank'] ?? null)
            : null;

        return response()->json([
            'success' => true,
            'player_exists' => $player !== null,
            'plan' => $unclaimed ?? $characters->plan($player, $validated['rank'] ?? null, $validated['fates'] ?? []),
        ]);
    }

    private function newCharacterRules(): array
    {
        return [
            'new_characters' => 'nullable|array',
            'new_characters.*.name' => 'required|string|max:100|distinct:ignore_case',
            'new_characters.*.player' => 'required|string|max:100',
            'new_characters.*.rank' => ['nullable', Rule::in(NewCharacterService::RANKS)],
            'new_characters.*.fates' => 'nullable|array',
            'new_characters.*.fates.*' => ['required', Rule::in(NewCharacterService::FATES)],
        ];
    }

    /** Characters whose player is still unknown; only administrators may complete them. */
    private function unclaimedCharacters(Request $request): array
    {
        return $request->user()?->isAdmin() ? app(CharacterAssignmentService::class)->unclaimedNames()->all() : [];
    }

    /** Changing an existing character needs the same permission here as on the XP Tracker. */
    private function authorizeCharacterChanges(Request $request, array $validated): void
    {
        if (! empty($validated['new_characters']) && ! $request->user()?->isAdmin()) {
            $names = array_map(fn (array $entry) => ExcelXpCalculator::nameKey($entry['name']), $validated['new_characters']);
            abort_if(app(CharacterAssignmentService::class)->unclaimedNames()
                ->contains(fn (string $name) => in_array(ExcelXpCalculator::nameKey($name), $names, true)),
                403, __('Only an administrator can set the player of an existing character.'));
        }
        if (! collect($validated['new_characters'] ?? [])->contains(fn (array $entry) => ! empty($entry['fates']))) {
            return;
        }
        $authorization = app(ValiantShadeRouteAuthorization::class);
        $rule = $authorization->accessRule('valiant-shade.pages-xp-tracker.status', 'POST');
        abort_unless($authorization->userMayAccess($request->user(), $rule), 403, __('Access denied. You do not have permission for this section.'));
    }

    /**
     * Update an existing quest report.
     */
    public function update(Request $request, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'date' => 'required|string|max:50',
            'mq' => 'nullable|string|in:none,main,epic,✗,✓,✓✓,🗸🗸,side',
            'tier_type' => 'nullable|string',
            'level' => 'required|integer|min:1|max:20',
            'total_xp' => 'nullable|numeric',
            'depo_status' => 'nullable',
            'rapor_cut' => 'nullable|numeric|min:0',
            'extra_reward' => 'nullable|numeric|min:0',
            'gm' => 'required|string|max:100',
            'reporter' => 'required|string|max:100',
            'other_players' => 'nullable|array',
            'location' => 'nullable|string|max:255',
            'enemies' => 'nullable|string|max:255',
            'report_summary' => 'nullable|string',
            'full_report' => 'nullable|string',
            'status' => 'nullable|string|in:success,failed',
            'auto_party_level' => 'nullable|boolean',
            'depo_cut_override' => 'nullable|numeric|min:0',
            'other_players.*' => 'required|string|max:100|distinct:ignore_case',
        ] + $this->newCharacterRules());
        $this->authorizeCharacterChanges($request, $validated);

        $updated = $this->service->updateReport($id, $validated);

        if (! $updated) {
            return response()->json([
                'success' => false,
                'message' => __('Quest report to update not found.'),
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => __('Quest report updated successfully.'),
            'report' => $updated,
            'stats' => $this->service->getStatistics(),
            'gms' => $this->service->getDistinctGms(),
            'xp_warning' => $updated['xp_warning'] ?? null,
            'xp_unlinked' => $updated['xp_unlinked'] ?? [],
            'unclaimedCharacters' => $this->unclaimedCharacters($request),
            'characterLevels' => $this->service->getCharacterLevels(),
        ]);
    }

    /**
     * Delete a quest report.
     */
    public function destroy(int|string $id): JsonResponse
    {
        $xpWarning = null;
        $deleted = $this->service->deleteReport($id, $xpWarning);

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => __('Quest report to delete not found.'),
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => __('Quest report deleted successfully.'),
            'stats' => $this->service->getStatistics(),
            'gms' => $this->service->getDistinctGms(),
            'xp_warning' => $xpWarning,
            'characterLevels' => $this->service->getCharacterLevels(),
        ]);
    }

    public function clear(): JsonResponse
    {
        $this->service->clearReportsAndPlayerXp();

        return response()->json([
            'success' => true,
            'message' => __('All reports, quest records and player XP have been reset.'),
        ]);
    }

    /**
     * Reset quest reports dataset to the original 32 master rows.
     */
    public function resetDefaults(): JsonResponse
    {
        $this->service->resetToDefaults();

        return response()->json([
            'success' => true,
            'message' => __('Quest Reports table reset to original Master Sheet 32 rows.'),
            'reports' => $this->service->getAllReportsData(),
            'stats' => $this->service->getStatistics(),
            'gms' => $this->service->getDistinctGms(),
        ]);
    }

    public function resetExcel(): JsonResponse
    {
        return $this->resetDefaults();
    }

    /**
     * Distribute average XP of a report to Player XP Tracker models.
     */
    public function distributeXp(int|string $id): JsonResponse
    {
        try {
            $result = $this->service->distributeXpToPlayers($id);

            return response()->json([
                'success' => true,
                'message' => __('Successfully awarded +:xp XP to :count adventurers under Report #:id.', [
                    'id' => $id,
                    'count' => $result['total_awarded_count'],
                    'xp' => $result['xp_per_player'],
                ]),
                'data' => $result,
                'characterLevels' => $this->service->getCharacterLevels(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get the active Guild Ranks & XP Pool allocation dataset (Columns BU..CA).
     */
    public function getGuildPool(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'guildPoolData' => $this->service->getGuildPoolData(),
        ]);
    }

    /**
     * Update the Guild Ranks & XP Pool allocation dataset with live formula recalculation.
     */
    public function updateGuildPool(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wiki_xp' => 'nullable|array',
            'guild_xp' => 'nullable|array',
            'extra_fund' => 'nullable|numeric',
            'pool_total' => 'nullable|numeric',
            'ranks' => 'nullable|array',
        ]);

        $updated = $this->service->updateGuildPoolData($validated);

        return response()->json([
            'success' => true,
            'message' => __('Guild XP Pool and Ranks data updated successfully.'),
            'guildPoolData' => $updated,
        ]);
    }

    /**
     * Import the Görev Raporları 2.0 JSON summary into the active guild pool.
     */
    public function importGuildPool(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required|file|max:5120',
        ]);

        try {
            $rows = json_decode(
                file_get_contents($validated['file']->getRealPath()),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            return response()->json([
                'success' => false,
                'message' => __('The selected file is not valid JSON.'),
            ], 422);
        }

        if (! is_array($rows) || ! array_is_list($rows)) {
            return response()->json([
                'success' => false,
                'message' => __('The selected file does not contain a valid guild pool table.'),
            ], 422);
        }

        $guildPoolData = $this->service->importGuildPoolSheet($rows);

        return response()->json([
            'success' => true,
            'message' => __('Guild pool and rank data imported successfully.'),
            'guildPoolData' => $guildPoolData,
        ]);
    }

    /**
     * Reset the Guild Ranks & XP Pool dataset to the Google Sheet default values.
     */
    public function resetGuildPool(): JsonResponse
    {
        $reset = $this->service->resetGuildPoolDefaults();

        return response()->json([
            'success' => true,
            'message' => __('Guild XP Pool and Ranks table reset to Google Sheet original values.'),
            'guildPoolData' => $reset,
        ]);
    }

    /**
     * Map quest report IDs to matching Quest Archive record IDs.
     *
     * @param  Collection<int, array<string, mixed>>  $reports
     * @return array<int, int>
     */
    private function buildArchiveLinks(Collection $reports): array
    {
        $columns = ['id', 'search_title'];
        $hasReportId = Schema::hasColumn('quest_narrative_reports', 'quest_report_id');
        if ($hasReportId) {
            $columns[] = 'quest_report_id';
        } else {
            Log::warning('Quest archive report links require the quest_report_id migration; matching by title only.');
        }

        $archives = QuestNarrativeReport::query()
            ->select($columns)
            ->get();

        $byQuestReportId = [];
        $byTitle = [];

        foreach ($archives as $archive) {
            if ($hasReportId && $archive->quest_report_id) {
                $byQuestReportId[(int) $archive->quest_report_id] = (int) $archive->id;
            }
            if ($archive->search_title !== '' && ! isset($byTitle[$archive->search_title])) {
                $byTitle[$archive->search_title] = (int) $archive->id;
            }
        }

        $links = [];
        foreach ($reports as $report) {
            $reportId = (int) ($report['id'] ?? 0);
            if ($reportId <= 0) {
                continue;
            }

            if (isset($byQuestReportId[$reportId])) {
                $links[$reportId] = $byQuestReportId[$reportId];

                continue;
            }

            $normalizedTitle = QuestNarrativeReport::normalizeSearch((string) ($report['title'] ?? ''));
            if ($normalizedTitle !== '' && isset($byTitle[$normalizedTitle])) {
                $links[$reportId] = $byTitle[$normalizedTitle];
            }
        }

        return $links;
    }
}
