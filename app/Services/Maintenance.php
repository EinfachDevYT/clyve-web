<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\View;
use DateTimeImmutable;

/**
 * Maintenance mode for the public site. The staff area, the license API, cron and the
 * legal pages keep working; staff can look at the site through a short-lived preview link.
 */
final class Maintenance
{
    /** Legal pages and the withdrawal/cancellation functions must stay reachable (§ 312k, § 356a BGB). */
    private const OPEN_PATHS = ['/impressum', '/datenschutz', '/agb', '/widerruf', '/vertrag-widerrufen', '/vertrag-widerrufen/bestaetigen',
        '/vertraege-kuendigen', '/vertraege-kuendigen/bestaetigen'];
    private const LINK_TTL = 900;
    private const PREVIEW_TTL = 28800;

    public static function active(): bool
    {
        return Settings::on('maintenance');
    }

    public static function until(): ?DateTimeImmutable
    {
        $raw = Settings::get('maintenance_until');
        $d = $raw !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw) : false;
        return $d ?: null;
    }

    public static function untilLabel(): string
    {
        $d = self::until();
        if (!$d) {
            return '';
        }
        if ($d <= new DateTimeImmutable()) {
            return 'Gleich sind wir wieder da.';
        }
        $day = $d->format('Y-m-d') === date('Y-m-d') ? 'heute' : $d->format('d.m.');
        return 'Voraussichtlich bis ' . $day . ', ' . $d->format('H:i') . ' Uhr.';
    }

    /** Link for staff to see the site anyway (valid 15 minutes, then 8 hours in that browser). */
    public static function previewUrl(int $staffId): string
    {
        $payload = (time() + self::LINK_TTL) . '.' . $staffId;
        return Account::baseUrl('customer') . '/wartung/' . $payload . '.' . self::sign($payload);
    }

    public static function previewing(): bool
    {
        return self::active() && (int)($_SESSION['_maint_preview'] ?? 0) > time();
    }

    /** Runs before routing on the public site. */
    public static function guard(): void
    {
        $path = rtrim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/') ?: '/';

        if (preg_match('#^/wartung/(\d+)\.(\d+)\.([a-f0-9]{64})$#', $path, $m)) {
            if ((int)$m[1] >= time() && hash_equals(self::sign($m[1] . '.' . $m[2]), $m[3])) {
                session_regenerate_id(true);
                $_SESSION['_maint_preview'] = time() + self::PREVIEW_TTL;
                audit('staff:' . (int)$m[2], 'maintenance_preview');
            }
            redirect('/');
        }
        if (!self::active() || self::previewing() || in_array($path, self::OPEN_PATHS, true)) {
            return;
        }

        $until = self::until();
        $retry = $until && $until->getTimestamp() > time() ? $until->getTimestamp() - time() : 1800;
        http_response_code(503);
        header('Retry-After: ' . min($retry, 86400));
        header('Cache-Control: no-store');
        if (wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Die Website wird gerade gewartet. Bitte versuch es später erneut.']);
            exit;
        }
        View::render('errors/maintenance', [
            'title'   => Settings::get('maintenance_title') ?: Settings::DEFAULTS['maintenance_title'],
            'message' => Settings::get('maintenance_message'),
            'until'   => self::untilLabel(),
        ], 'Wartung', null);
        exit;
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', 'maintenance|' . $payload, (string)config('app_secret'));
    }
}
