<?php

namespace App\ValiantShade\Http\Controllers;

use App\ValiantShade\Services\GameCounterService;
use App\ValiantShade\Services\InactiveFinderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class InactiveFinderController extends Controller
{
    public function __construct(private InactiveFinderService $finder) {}

    public function index(GameCounterService $games): View
    {
        $activity = $games->characters();

        return view('valiant-shade.content.pages.pages-inaktif-finder', $this->finder->scan($activity) + $games->players($activity) + [
            'history' => $this->finder->history(),
            'threshold' => InactiveFinderService::THRESHOLD_DAYS,
        ]);
    }

    public function run(): RedirectResponse
    {
        $redirect = redirect()->route('valiant-shade.pages-inaktif-finder');

        try {
            $result = $this->finder->run();
        } catch (RuntimeException $exception) {
            report($exception);

            return $redirect->with('error', $exception->getMessage());
        }

        return $redirect
            ->with('success', __(':count characters were moved to Inaktif.', ['count' => count($result['moved'])]))
            ->with('failed', array_column($result['failed'], 'character_name'));
    }
}
