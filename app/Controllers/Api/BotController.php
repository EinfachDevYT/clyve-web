<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Site\TicketController as SiteTickets;
use App\Core\Db;
use App\Core\RateLimiter;
use App\Services\Account;
use App\Services\DiscordBot;
use App\Services\Mailer;
use App\Services\Settings;

/**
 * API for the Clyve Discord bot (repository clyve-bot), /api/v1/bot/…
 *
 * Every call needs "Authorization: Bearer clybot_…" (Verwaltung → Integrationen → Discord-Bot).
 * Staff calls also send "X-Discord-User: <id>" – the website checks that this Discord account is
 * linked to an active staff account, so the bot can never do more than the person clicking.
 */
final class BotController
{
    private ?array $input = null;

    /* ---------- general ---------- */

    public function ping(): void
    {
        $this->guard();
        $this->out([
            'ok'              => true,
            'name'            => (string)config('business.name', 'Clyve.dev'),
            'site_url'        => Account::baseUrl('customer'),
            'staff_url'       => Account::baseUrl('staff'),
            'tickets_enabled' => Settings::on('tickets_enabled'),
            'dm_customers'    => Settings::on('bot_dm_customers'),
            'categories'      => SiteTickets::CATEGORIES,
            'last_event_id'   => DiscordBot::lastEventId(),
        ]);
    }

    /** Without "after" only the newest id is returned, so a fresh bot doesn't replay old events. */
    public function events(): void
    {
        $this->guard();
        $after = $_GET['after'] ?? null;
        if ($after === null || !ctype_digit((string)$after)) {
            $this->out(['events' => [], 'last_id' => DiscordBot::lastEventId()]);
        }
        $events = DiscordBot::events((int)$after);
        $this->out(['events' => $events, 'last_id' => $events ? end($events)['id'] : (int)$after]);
    }

    /** All linked Discord accounts, for the periodic role sync. */
    public function members(): void
    {
        $this->guard();
        $this->out([
            'customers' => array_map(static fn($r) => ['discord_id' => $r['discord_id'], 'customer_id' => (int)$r['id']],
                Db::all('SELECT id, discord_id FROM customers WHERE discord_id IS NOT NULL AND deleted_at IS NULL')),
            'staff'     => array_map(static fn($r) => ['discord_id' => $r['discord_id'], 'staff_id' => (int)$r['id'], 'role' => $r['role']],
                Db::all('SELECT id, discord_id, role FROM staff WHERE discord_id IS NOT NULL AND active = 1')),
        ]);
    }

    /* ---------- the member's own account ---------- */

    public function member(): void
    {
        $this->guard();
        $id = $this->discordId((string)($_GET['discord_id'] ?? ''));
        $customer = DiscordBot::byDiscord('customer', $id);
        $staff = DiscordBot::byDiscord('staff', $id);
        $this->out([
            'customer' => $customer ? DiscordBot::customerOverview($customer) : null,
            'staff'    => $staff ? ['id' => (int)$staff['id'], 'name' => $staff['name'], 'role' => $staff['role']] : null,
        ]);
    }

    public function link(): void
    {
        $this->guard();
        $id = $this->discordId($this->str('discord_id', 22));
        $type = $this->str('type', 10) === 'staff' ? 'staff' : 'customer';
        if (!RateLimiter::hit('bot_link', $id, [['window' => 600, 'max' => 5]])) {
            $this->fail(429, 'rate_limited', 'Bitte warte ein paar Minuten, bevor du einen neuen Link anforderst.');
        }
        $url = DiscordBot::createLink($type, $id, $this->str('discord_name', 40));
        $this->out(['url' => $url, 'expires_minutes' => intdiv(DiscordBot::LINK_TTL, 60)]);
    }

    public function unlink(): void
    {
        $this->guard();
        $id = $this->discordId($this->str('discord_id', 22));
        $type = $this->str('type', 10) === 'staff' ? 'staff' : 'customer';
        $account = DiscordBot::byDiscord($type, $id);
        if (!$account) {
            $this->fail(404, 'not_linked', 'Dieses Discord-Konto ist nicht verknüpft.');
        }
        DiscordBot::unlink($type, (int)$account['id'], 'discord:' . $id);
        $this->out(['ok' => true]);
    }

    /* ---------- staff: customers ---------- */

    public function searchCustomers(): void
    {
        $this->staff();
        $q = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 80));
        if ($q === '') {
            $this->fail(422, 'invalid', 'Suchbegriff fehlt.');
        }
        if (preg_match('/^<@!?(\d{15,22})>$/', $q, $m) || preg_match('/^(\d{15,22})$/', $q, $m)) {
            $rows = Db::all('SELECT * FROM customers WHERE discord_id = ?', [$m[1]]);
        } elseif (preg_match('/^(?:#|K-?)?0*(\d{1,9})$/i', $q, $m)) {
            $rows = Db::all('SELECT * FROM customers WHERE id = ?', [(int)$m[1]]);
        } else {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $rows = Db::all(
                "SELECT * FROM customers WHERE deleted_at IS NULL AND is_preview = 0 AND (name LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\' OR discord LIKE ? ESCAPE '\\' OR company LIKE ? ESCAPE '\\')
                 ORDER BY name LIMIT 10",
                array_fill(0, 4, $like)
            );
        }
        $this->out(['results' => array_map(static fn($c) => [
            'id' => (int)$c['id'], 'number' => sprintf('K-%05d', $c['id']), 'name' => $c['name'], 'email' => $c['email'],
            'discord' => $c['discord'], 'discord_id' => $c['discord_id'], 'deleted' => !empty($c['deleted_at']),
        ], $rows)]);
    }

    public function customer(): void
    {
        $this->staff();
        $c = $this->findCustomer();
        $this->out(['customer' => DiscordBot::customerForStaff($c)]);
    }

    public function customerAction(): void
    {
        $staff = $this->staff();
        $c = $this->findCustomer();
        $actor = 'staff:' . $staff['id'];
        $admin = $staff['role'] === 'admin';
        $subject = '#' . $c['id'] . ' (Discord)';
        if (!empty($c['deleted_at'])) {
            $this->fail(409, 'deleted', 'Dieses Konto ist geschlossen.');
        }
        if (!RateLimiter::hit('bot_action', 's' . $staff['id'], [['window' => 600, 'max' => 20]])) {
            $this->fail(429, 'rate_limited', 'Zu viele Aktionen – bitte kurz warten.');
        }

        switch ($this->str('action', 30)) {
            case 'reset_link':
                if (!$admin && !Settings::on('bot_staff_resets')) {
                    $this->fail(403, 'admin_only', 'Nur Admins dürfen Passwort-Links senden.');
                }
                if (!$admin && !Mailer::enabled()) {
                    $this->fail(409, 'no_mail', 'E-Mail-Versand ist nicht eingerichtet – den Link kann nur ein Admin erstellen.');
                }
                $url = Account::baseUrl('customer') . '/passwort-zuruecksetzen/' . Account::createToken('reset', 'customer', (int)$c['id'], '', 86400);
                $sent = Mailer::send($c['email'], 'Passwort zurücksetzen', Mailer::compose(explode(' ', (string)$c['name'])[0], [
                    'über den folgenden Link kannst du ein neues Passwort für dein Kundenkonto festlegen. Er ist 24 Stunden gültig und funktioniert nur einmal.',
                    'Den Link hat dir unser Support auf deine Anfrage hin geschickt. Wenn du das nicht wolltest, kannst du diese E-Mail ignorieren.',
                ], 'Neues Passwort festlegen', $url));
                audit($actor, 'customer_reset_link', $subject);
                $this->out([
                    'ok'      => true,
                    'sent'    => $sent,
                    'message' => $sent ? 'Passwort-Link an ' . self::maskEmail($c['email']) . ' gesendet (24 h gültig).' : 'E-Mail konnte nicht gesendet werden – Link erstellt.',
                    // the raw link only ever goes to admins, and only when the mail did not go out
                    'url'     => !$sent && $admin ? $url : null,
                ]);
                // no break – out() exits
            case 'resend_verify':
                if (!empty($c['email_verified_at'])) {
                    $this->fail(409, 'verified', 'Die E-Mail-Adresse ist schon bestätigt.');
                }
                if (!Mailer::enabled()) {
                    $this->fail(409, 'no_mail', 'E-Mail-Versand ist nicht eingerichtet.');
                }
                $sent = Account::sendVerification($c);
                audit($actor, 'customer_verify_resent', $subject);
                $this->out(['ok' => $sent, 'message' => $sent ? 'Bestätigungs-Mail erneut gesendet.' : 'Die E-Mail konnte nicht gesendet werden.']);
            case 'verify_email':
                $this->admin($staff);
                Account::markVerified((int)$c['id']);
                audit($actor, 'customer_email_verified', $subject);
                $this->out(['ok' => true, 'message' => 'E-Mail-Adresse als bestätigt markiert.']);
            case 'reset_2fa':
                $this->admin($staff);
                if (empty($c['totp_enabled_at'])) {
                    $this->fail(409, 'no_2fa', 'Der Kunde hat keine Zwei-Faktor-Anmeldung aktiv.');
                }
                Account::disableTwoFactor('customer', (int)$c['id'], 'twofa_reset');
                Account::revokeSessions('customer', (int)$c['id']);
                Account::notify($c, 'Zwei-Faktor-Anmeldung zurückgesetzt', ['auf deine Anfrage hin wurde die Zwei-Faktor-Anmeldung deines Kontos zurückgesetzt. Du kannst sie in deinen Einstellungen neu einrichten.']);
                audit($actor, 'customer_2fa_reset', $subject);
                $this->out(['ok' => true, 'message' => 'Zwei-Faktor-Anmeldung zurückgesetzt, alle Sitzungen beendet.']);
            case 'logout_all':
                Account::revokeSessions('customer', (int)$c['id']);
                Account::log('customer', (int)$c['id'], 'sessions_revoked');
                audit($actor, 'customer_sessions_revoked', $subject);
                $this->out(['ok' => true, 'message' => 'Der Kunde wurde auf allen Geräten abgemeldet.']);
            case 'unlink_discord':
                if (!DiscordBot::unlink('customer', (int)$c['id'], $actor)) {
                    $this->fail(409, 'not_linked', 'Der Kunde hat kein Discord-Konto verknüpft.');
                }
                $this->out(['ok' => true, 'message' => 'Discord-Verknüpfung entfernt.']);
            default:
                $this->fail(422, 'invalid', 'Unbekannte Aktion.');
        }
    }

    /* ---------- staff: tickets ---------- */

    public function tickets(): void
    {
        $this->staff();
        $status = (string)($_GET['status'] ?? 'open');
        $where = $status === 'active' ? "t.status <> 'closed'" : 't.status = ?';
        $params = $status === 'active' ? [] : [array_key_exists($status, DiscordBot::TICKET_STATUSES) ? $status : 'open'];
        $rows = Db::all(
            "SELECT t.*, c.name AS customer_name, c.discord_id FROM tickets t JOIN customers c ON c.id = t.customer_id
             WHERE {$where} ORDER BY t.updated_at DESC LIMIT 25",
            $params
        );
        $staffUrl = Account::baseUrl('staff');
        $this->out(['tickets' => array_map(static fn($t) => [
            'id' => (int)$t['id'], 'subject' => $t['subject'], 'status' => $t['status'],
            'status_label' => DiscordBot::TICKET_STATUSES[$t['status']] ?? $t['status'],
            'category' => SiteTickets::CATEGORIES[$t['category']] ?? $t['category'],
            'customer_id' => (int)$t['customer_id'], 'customer_name' => $t['customer_name'], 'discord_id' => $t['discord_id'],
            'updated_at' => $t['updated_at'], 'staff_url' => $staffUrl . '/tickets/' . (int)$t['id'],
        ], $rows)]);
    }

    public function ticket(): void
    {
        $this->staff();
        $t = $this->findTicket((int)($_GET['id'] ?? 0));
        $messages = Db::all(
            "SELECT m.author_type, m.body, m.via, m.created_at, CASE m.author_type WHEN 'staff' THEN s.name ELSE c.name END AS author_name
             FROM ticket_messages m
             LEFT JOIN staff s ON m.author_type = 'staff' AND s.id = m.author_id
             LEFT JOIN customers c ON m.author_type = 'customer' AND c.id = m.author_id
             WHERE m.ticket_id = ? ORDER BY m.id DESC LIMIT 6",
            [$t['id']]
        );
        $this->out(['ticket' => [
            'id' => (int)$t['id'], 'subject' => $t['subject'], 'status' => $t['status'],
            'status_label' => DiscordBot::TICKET_STATUSES[$t['status']] ?? $t['status'],
            'category' => SiteTickets::CATEGORIES[$t['category']] ?? $t['category'],
            'customer_id' => (int)$t['customer_id'], 'customer_name' => $t['customer_name'], 'discord_id' => $t['discord_id'],
            'created_at' => $t['created_at'], 'updated_at' => $t['updated_at'],
            'staff_url' => Account::baseUrl('staff') . '/tickets/' . (int)$t['id'],
            'messages' => array_reverse(array_map(static fn($m) => [
                'author_type' => $m['author_type'], 'author_name' => $m['author_name'] ?? 'Gelöscht', 'via' => $m['via'],
                'body' => DiscordBot::excerpt((string)$m['body'], 900), 'created_at' => $m['created_at'],
            ], $messages)),
        ]]);
    }

    public function ticketReply(): void
    {
        $staff = $this->staff();
        $t = $this->findTicket((int)$this->str('id', 10));
        $body = trim(str_replace("\r", '', $this->str('body', 5000)));
        if (mb_strlen($body) < 2) {
            $this->fail(422, 'invalid', 'Die Antwort ist zu kurz.');
        }
        $close = (bool)($this->input()['close'] ?? false);
        Db::transaction(static function () use ($t, $staff, $body, $close): void {
            Db::exec("INSERT INTO ticket_messages (ticket_id, author_type, author_id, body, via) VALUES (?, 'staff', ?, ?, 'discord')", [$t['id'], $staff['id'], $body]);
            Db::exec("UPDATE tickets SET status = ?, updated_at = datetime('now') WHERE id = ?", [$close ? 'closed' : 'answered', $t['id']]);
        });
        audit('staff:' . $staff['id'], 'ticket_reply_discord', '#' . $t['id']);
        DiscordBot::ticketEvent('ticket.staff_reply', $t, $body, ['staff_name' => $staff['name'], 'via' => 'discord']);
        $this->out(['ok' => true, 'status' => $close ? 'closed' : 'answered']);
    }

    public function ticketStatus(): void
    {
        $staff = $this->staff();
        $t = $this->findTicket((int)$this->str('id', 10));
        $status = $this->str('status', 10);
        if (!array_key_exists($status, DiscordBot::TICKET_STATUSES)) {
            $this->fail(422, 'invalid', 'Unbekannter Status.');
        }
        Db::exec("UPDATE tickets SET status = ?, updated_at = datetime('now') WHERE id = ?", [$status, $t['id']]);
        audit('staff:' . $staff['id'], 'ticket_status', "#{$t['id']} {$status} (Discord)");
        DiscordBot::ticketEvent('ticket.status', $t, null, ['staff_name' => $staff['name']]);
        $this->out(['ok' => true, 'status' => $status]);
    }

    /* ---------- helpers ---------- */

    private function guard(): void
    {
        header('X-Robots-Tag: noindex');
        if (!DiscordBot::enabled()) {
            $this->fail(503, 'disabled', 'Der Discord-Bot ist auf der Website nicht eingerichtet.');
        }
        $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $token = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : '';
        if (!DiscordBot::checkToken($token)) {
            if (!RateLimiter::ip('bot_fail', [['window' => 600, 'max' => 20]])) {
                header('Retry-After: 600');
                $this->fail(429, 'rate_limited', 'Zu viele ungültige Versuche.');
            }
            $this->fail(401, 'unauthorized', 'Ungültiger Bot-Token.');
        }
        DiscordBot::seen();
    }

    /** The staff member behind the click, identified by their linked Discord account. */
    private function staff(): array
    {
        $this->guard();
        $id = (string)($_SERVER['HTTP_X_DISCORD_USER'] ?? '');
        $staff = DiscordBot::validId($id) ? DiscordBot::byDiscord('staff', $id) : null;
        if (!$staff) {
            $this->fail(403, 'not_staff', 'Dein Discord-Konto ist mit keinem Team-Konto verknüpft. Nutze /team verknuepfen.');
        }
        return $staff;
    }

    private function admin(array $staff): void
    {
        if ($staff['role'] !== 'admin') {
            $this->fail(403, 'admin_only', 'Das dürfen nur Admins.');
        }
    }

    private function findCustomer(): array
    {
        $in = $this->input();
        $id = (int)($in['customer_id'] ?? $_GET['id'] ?? 0);
        $discord = (string)($in['discord_id'] ?? $_GET['discord_id'] ?? '');
        $c = $id > 0
            ? Db::one('SELECT * FROM customers WHERE id = ?', [$id])
            : (DiscordBot::validId($discord) ? Db::one('SELECT * FROM customers WHERE discord_id = ?', [$discord]) : null);
        if (!$c) {
            $this->fail(404, 'not_found', 'Kunde nicht gefunden.');
        }
        return $c;
    }

    private function findTicket(int $id): array
    {
        $t = $id > 0 ? Db::one(
            'SELECT t.*, c.name AS customer_name, c.discord_id FROM tickets t JOIN customers c ON c.id = t.customer_id WHERE t.id = ?',
            [$id]
        ) : null;
        if (!$t) {
            $this->fail(404, 'not_found', 'Ticket nicht gefunden.');
        }
        return $t;
    }

    private function discordId(string $id): string
    {
        if (!DiscordBot::validId($id)) {
            $this->fail(422, 'invalid', 'Ungültige Discord-ID.');
        }
        return $id;
    }

    private function input(): array
    {
        if ($this->input !== null) {
            return $this->input;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return $this->input = [];
        }
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
            $this->fail(413, 'too_large', 'Anfrage zu groß.');
        }
        $data = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        return $this->input = is_array($data) ? $data : [];
    }

    private function str(string $key, int $max): string
    {
        $v = $this->input()[$key] ?? '';
        return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : '';
    }

    private static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($local, 0, 2) . str_repeat('•', max(1, min(6, mb_strlen($local) - 2))) . '@' . $domain;
    }

    private function fail(int $status, string $code, string $message): never
    {
        $this->out(['ok' => false, 'code' => $code, 'message' => $message], $status);
    }

    private function out(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
