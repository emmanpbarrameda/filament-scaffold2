<?php

namespace Emmanpbarrameda\FilamentScaffold2\Support;

use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Throwable;

/******
 * ! src/Support/ScaffoldNotifier.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold notifications (toast, database, terminal)
 * - Shows the toast now and, when possible, also stores it as a database notification
 * - capture() collects them instead, for the terminal (scaffold2:make prints them)
 * ******/
final class ScaffoldNotifier
{
    /** @var list<Notification>|null collected notifications while capture() runs */
    protected static ?array $captured = null;

    public static function notify(Notification $notification): void
    {
        // STEP 0: Terminal — keep it for the command to print
        if (self::$captured !== null) {
            self::$captured[] = $notification;

            return;
        }

        // STEP 1: Toast (always)
        $notification->send();

        // STEP 2: Database notification (only for a Notifiable user)
        $user = auth()->user();

        if (!$user || !method_exists($user, 'notify')) {
            return;
        }

        // Optional: needs the notifications table + Notifiable; a missing table is not an error
        try {
            $notification->sendToDatabase($user);
        } catch (Throwable $e) {
            Log::debug('[filament-scaffold2] Database notification skipped', ['message' => $e->getMessage()]);
        }
    }

    /******
     * ! MARK: TERMINAL
     * ******/

    /**
     * Runs the callback and collects the notifications it sends, instead of showing them.
     * The list is filled even when the callback throws, through $captured (see finally).
     *
     * @param  list<Notification>  $captured  filled with the notifications, also when the callback throws
     */
    public static function capture(callable $callback, ?array &$captured = null): mixed
    {
        self::$captured = [];

        try {
            return $callback();
        } finally {
            $captured = self::$captured;
            self::$captured = null;
        }
    }

    // Notification -> [status, title, plain-text body] for the terminal
    public static function toText(Notification $notification): array
    {
        $body = $notification->getBody();
        $body = $body instanceof Htmlable ? $body->toHtml() : (string) $body;
        $body = preg_replace('/<br\s*\/?>/i', "\n", $body);
        $body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5);
        $body = trim(preg_replace("/[ \t]+/", ' ', $body));

        return [(string) $notification->getStatus(), (string) $notification->getTitle(), $body];
    }
}
