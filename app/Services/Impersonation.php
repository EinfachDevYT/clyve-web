<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Security;

/**
 * Admins can look at the customer area exactly as a customer sees it ("Als Kunde ansehen").
 * Read-only: nothing can be submitted, nothing is marked as read, and every start is audited.
 */
final class Impersonation
{
    private const LINK_TTL = 60;
    private const VIEW_TTL = 1800;
    /** The only POST requests allowed while viewing. */
    private const ALLOWED_POST = ['/konto/ansicht/beenden', '/logout'];

    /** The fictional customer admins open from the staff menu. Created on first use, never shown in lists. */
    public static function previewCustomerId(): int
    {
        $id = (int)Db::value('SELECT id FROM customers WHERE is_preview = 1 LIMIT 1');
        if ($id) {
            return $id;
        }
        return Db::insert(
            "INSERT INTO customers (email, name, password_hash, email_verified_at, salutation, first_name, last_name, street, house_number, zip, city, country, is_preview)
             VALUES (?, 'Max Vorschau', ?, datetime('now'), 'Herr', 'Max', 'Vorschau', 'Musterstraße', '1', '12345', 'Musterstadt', 'Deutschland', 1)",
            ['vorschau@clyve.invalid', password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]
        );
    }

    /** One-time link from the staff area to the site (separate domains, separate sessions). */
    public static function link(int $customerId, int $staffId): string
    {
        $payload = (time() + self::LINK_TTL) . '.' . $customerId . '.' . $staffId;
        return RequestService::siteUrl('/konto/ansicht/' . $payload . '.' . self::sign($payload));
    }

    public static function active(): ?array
    {
        $imp = $_SESSION['_imp'] ?? null;
        return is_array($imp) && (int)($imp['until'] ?? 0) > time() ? $imp : null;
    }

    /** Opens the view if the link is valid. Returns false for expired or forged links. */
    public static function start(string $token): bool
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)\.([a-f0-9]{64})$/', $token, $m)) {
            return false;
        }
        [, $exp, $customerId, $staffId, $sig] = $m;
        if ((int)$exp < time() || !hash_equals(self::sign($exp . '.' . $customerId . '.' . $staffId), $sig)) {
            return false;
        }
        $staff = Db::one("SELECT id, name, role FROM staff WHERE id = ? AND active = 1 AND role = 'admin'", [(int)$staffId]);
        $customer = Db::one('SELECT id, name, session_version, is_preview FROM customers WHERE id = ? AND deleted_at IS NULL', [(int)$customerId]);
        if (!$staff || !$customer) {
            return false;
        }
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_uid'] = (int)$customer['id'];
        $_SESSION['_fp'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $_SESSION['_sv'] = (int)$customer['session_version'];
        $_SESSION['_imp'] = ['staff' => (int)$staff['id'], 'staff_name' => (string)$staff['name'], 'customer' => (int)$customer['id'],
                             'customer_name' => (string)$customer['name'], 'preview' => (int)$customer['is_preview'] === 1, 'until' => time() + self::VIEW_TTL];
        Security::rotateCsrf();
        audit('staff:' . $staff['id'], 'customer_view_started', '#' . $customer['id']);
        return true;
    }

    public static function stop(): void
    {
        if ($imp = $_SESSION['_imp'] ?? null) {
            audit('staff:' . (int)$imp['staff'], 'customer_view_ended', '#' . (int)$imp['customer']);
        }
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /** Runs before routing on the site: ends expired views and blocks every change while viewing. */
    public static function guard(): void
    {
        $imp = $_SESSION['_imp'] ?? null;
        if (!is_array($imp)) {
            return;
        }
        if ((int)$imp['until'] <= time()) {
            self::stop();
            flash('info', 'Die Kundenansicht ist abgelaufen.');
            redirect('/');
        }
        $path = rtrim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/') ?: '/';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        if ($path === '/logout') {
            self::stop();
            redirect('/');
        }
        if (!in_array($path, self::ALLOWED_POST, true)) {
            flash('error', 'Nur-Lese-Ansicht: Als Admin kannst du hier nichts im Namen des Kunden absenden.');
            back('/konto');
        }
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', 'impersonate|' . $payload, (string)config('app_secret'));
    }
}
