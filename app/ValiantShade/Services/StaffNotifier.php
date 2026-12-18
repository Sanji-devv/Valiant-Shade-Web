<?php

namespace App\ValiantShade\Services;

use App\Models\User;
use App\ValiantShade\Notifications\GuildNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Sends bell notifications to the guild staff: administrators and every bailiff role.
 */
class StaffNotifier
{
    /**
     * @return Collection<int, User>
     */
    public function staff(): Collection
    {
        return User::query()
            ->with('roles')
            ->where('status', 1)
            ->get()
            ->filter(fn (User $user) => $user->isBailiff())
            ->values();
    }

    public function notifyStaff(GuildNotification $notification, ?User $except = null): int
    {
        $recipients = $this->staff()
            ->reject(fn (User $user) => $except !== null && $user->is($except));

        Notification::send($recipients, $notification);

        return $recipients->count();
    }
}
