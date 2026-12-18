<?php

namespace App\ValiantShade\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The bell menu: opening a notification marks it read and follows its link.
 */
class NotificationController extends Controller
{
    public function open(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        $url = $item->data['url'] ?? null;

        return is_string($url) && $this->isLocal($request, $url)
            ? redirect()->to($url)
            : redirect()->back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->back();
    }

    /** Only follow links to this site. */
    private function isLocal(Request $request, string $url): bool
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        return parse_url($url, PHP_URL_HOST) === $request->getHost();
    }
}
