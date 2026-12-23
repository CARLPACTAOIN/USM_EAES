<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;

/** The published privacy notice and each student's agreement to it (final audit M-12). */
class PrivacyNotice
{
    /** Change this date whenever the notice's meaning changes; students are then asked again. */
    public const VERSION = '2026-12-24';

    public static function acceptedBy(User $user): bool
    {
        return $user->privacy_accepted_version === self::VERSION;
    }

    public static function accept(User $user): void
    {
        if (self::acceptedBy($user)) {
            return;
        }

        $user->forceFill(['privacy_accepted_version' => self::VERSION, 'privacy_accepted_at' => now()])->save();
        AuditLog::create([
            'target_id' => $user->id,
            'admin_id' => $user->id,
            'action' => 'privacy-notice-accepted',
            'details' => ['version' => self::VERSION],
        ]);
    }
}
