<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;

/**
 * Connection to the Clyve Discord bot (repository clyve-bot): API token, linked Discord accounts
 * and the event queue the bot polls to keep roles, ticket posts and DMs in sync with the website.
 */
final class DiscordBot
{
    public const LINK_TTL = 900;
    public const TICKET_STATUSES = ['open' => 'Offen', 'answered' => 'Beantwortet', 'closed' => 'Geschlossen'];

    /* ---------- API token ---------- */

    public static function enabled(): bool
    {
        return Settings::get('bot_token_hash') !== '';
    }

    /** Creates a new token (shown once), the old one stops working immediately. */
    public static function newToken(): string
    {
        $token = 'clybot_' . bin2hex(random_bytes(24));
        Settings::set(['bot_token_hash' => hash('sha256', $token), 'bot_seen_at' => '']);
        return $token;
    }

    public static function revoke(): void
    {
        Settings::set(['bot_token_hash' => '', 'bot_seen_at' => '']);
    }

    public static function checkToken(string $token): bool
    {
        $hash = Settings::get('bot_token_hash');
        return $hash !== '' && $token !== '' && hash_equals($hash, hash('sha256', $token));
    }

    /** Remembers when the bot last called the API (at most one write per minute). */
    public static function seen(): void
    {
        $last = Settings::get('bot_seen_at');
        if ($last === '' || strtotime($last . ' UTC') < time() - 60) {
            Settings::set(['bot_seen_at' => gmdate('Y-m-d H:i:s')]);
        }
    }

    public static function online(): bool
    {
        $last = Settings::get('bot_seen_at');
        return $last !== '' && strtotime($last . ' UTC') > time() - 180;
    }

    /* ---------- events ---------- */

    public static function event(string $type, array $data): void
    {
        if (!self::enabled()) {
            return;
        }
        try {
            Db::exec('INSERT INTO bot_events (type, payload) VALUES (?, ?)', [$type, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            if (random_int(1, 50) === 1) {
                Db::exec("DELETE FROM bot_events WHERE created_at < datetime('now', '-14 days')");
            }
        } catch (\Throwable $e) {
            error_log('[bot] event failed: ' . $e->getMessage());
        }
    }

    public static function lastEventId(): int
    {
        return (int)Db::value('SELECT COALESCE(MAX(id), 0) FROM bot_events');
    }

    public static function events(int $after, int $limit = 100): array
    {
        $rows = Db::all('SELECT * FROM bot_events WHERE id > ? ORDER BY id LIMIT ' . max(1, min(200, $limit)), [$after]);
        return array_map(static fn(array $r) => [
            'id'         => (int)$r['id'],
            'type'       => $r['type'],
            'data'       => json_decode($r['payload'], true) ?: new \stdClass(),
            'created_at' => $r['created_at'],
        ], $rows);
    }

    /** Short excerpt of a message for Discord embeds. */
    public static function excerpt(string $text, int $max = 600): string
    {
        $text = trim((string)preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text)));
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
    }

    public static function ticketEvent(string $type, array $ticket, ?string $body = null, array $extra = []): void
    {
        if (!self::enabled()) {
            return;
        }
        $row = Db::one(
            'SELECT t.id, t.subject, t.category, t.status, t.customer_id, c.name AS customer_name, c.discord_id
             FROM tickets t JOIN customers c ON c.id = t.customer_id WHERE t.id = ?',
            [$ticket['id']]
        );
        if (!$row) {
            return;
        }
        self::event($type, [
            'ticket_id'     => (int)$row['id'],
            'subject'       => $row['subject'],
            'category'      => $row['category'],
            'status'        => $row['status'],
            'customer_id'   => (int)$row['customer_id'],
            'customer_name' => $row['customer_name'],
            'discord_id'    => $row['discord_id'],
            'excerpt'       => $body !== null ? self::excerpt($body) : null,
            'staff_url'     => Account::baseUrl('staff') . '/tickets/' . (int)$row['id'],
            'customer_url'  => Account::baseUrl('customer') . '/konto/tickets/' . (int)$row['id'],
        ] + $extra);
    }

    /* ---------- linking Discord accounts ---------- */

    public static function validId(string $id): bool
    {
        return (bool)preg_match('/^\d{15,22}$/', $id);
    }

    private static function table(string $type): string
    {
        return $type === 'staff' ? 'staff' : 'customers';
    }

    public static function createLink(string $type, string $discordId, string $discordName): string
    {
        $token = bin2hex(random_bytes(20));
        Db::exec('DELETE FROM discord_link_tokens WHERE (discord_id = ? AND account_type = ? AND used_at IS NULL) OR expires_at < datetime(\'now\', \'-1 day\')', [$discordId, $type]);
        Db::exec(
            "INSERT INTO discord_link_tokens (account_type, discord_id, discord_name, token_hash, expires_at) VALUES (?, ?, ?, ?, datetime('now', ?))",
            [$type, $discordId, mb_substr($discordName, 0, 40), hash('sha256', $token), '+' . self::LINK_TTL . ' seconds']
        );
        return Account::baseUrl($type) . ($type === 'staff' ? '/discord/' : '/konto/discord/') . $token;
    }

    public static function findLink(string $type, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }
        return Db::one(
            "SELECT * FROM discord_link_tokens WHERE token_hash = ? AND account_type = ? AND used_at IS NULL AND expires_at > datetime('now')",
            [hash('sha256', $token), $type]
        );
    }

    /** Connects the Discord account of the token with the signed-in account. */
    public static function link(string $type, array $account, array $token): bool
    {
        $table = self::table($type);
        $previous = Db::one("SELECT id FROM {$table} WHERE discord_id = ? AND id <> ?", [$token['discord_id'], $account['id']]);
        $ok = Db::transaction(static function () use ($table, $type, $account, $token, $previous): bool {
            if (Db::exec("UPDATE discord_link_tokens SET used_at = datetime('now') WHERE id = ? AND used_at IS NULL", [$token['id']])->rowCount() !== 1) {
                return false;
            }
            if ($previous) {
                Db::exec("UPDATE {$table} SET discord_id = NULL, discord_linked_at = NULL WHERE id = ?", [$previous['id']]);
            }
            $set = $type === 'customer' && $token['discord_name'] !== '' ? ', discord = ?' : '';
            $params = [$token['discord_id'], ...($set !== '' ? [mb_substr((string)$token['discord_name'], 0, 32)] : []), $account['id']];
            Db::exec("UPDATE {$table} SET discord_id = ?, discord_linked_at = datetime('now'){$set} WHERE id = ?", $params);
            return true;
        });
        if (!$ok) {
            return false;
        }
        if (!empty($account['discord_id']) && $account['discord_id'] !== $token['discord_id']) {
            self::event('unlink.' . $type, ['discord_id' => $account['discord_id'], 'account_id' => (int)$account['id']]);
        }
        if ($previous) {
            self::event('unlink.' . $type, ['discord_id' => $token['discord_id'], 'account_id' => (int)$previous['id']]);
        }
        self::event('link.' . $type, [
            'discord_id' => $token['discord_id'],
            'account_id' => (int)$account['id'],
            'name'       => explode(' ', (string)$account['name'])[0],
        ] + ($type === 'staff' ? ['role' => $account['role']] : []));
        Account::log($type, (int)$account['id'], 'discord_linked');
        Account::notify($account, 'Discord-Konto verbunden', [
            'dein Konto wurde gerade mit dem Discord-Konto „' . $token['discord_name'] . '“ verbunden. Über unseren Discord-Bot siehst du jetzt eine Übersicht deines Kontos.',
        ]);
        return true;
    }

    public static function unlink(string $type, int $id, string $actor): bool
    {
        $table = self::table($type);
        $row = Db::one("SELECT id, discord_id FROM {$table} WHERE id = ?", [$id]);
        if (!$row || $row['discord_id'] === null) {
            return false;
        }
        Db::exec("UPDATE {$table} SET discord_id = NULL, discord_linked_at = NULL WHERE id = ?", [$id]);
        self::event('unlink.' . $type, ['discord_id' => $row['discord_id'], 'account_id' => $id]);
        Account::log($type, $id, 'discord_unlinked');
        audit($actor, $type . '_discord_unlinked', '#' . $id);
        return true;
    }

    public static function byDiscord(string $type, string $discordId): ?array
    {
        if (!self::validId($discordId)) {
            return null;
        }
        $active = $type === 'staff' ? ' AND active = 1' : ' AND deleted_at IS NULL';
        return Db::one('SELECT * FROM ' . self::table($type) . ' WHERE discord_id = ?' . $active, [$discordId]);
    }

    /* ---------- data for the bot ---------- */

    /** What a customer may see about their own account in Discord (no address, no e-mail). */
    public static function customerOverview(array $c): array
    {
        $id = (int)$c['id'];
        $site = Account::baseUrl('customer');
        $tickets = Db::all("SELECT id, subject, status, updated_at FROM tickets WHERE customer_id = ? AND status <> 'closed' ORDER BY updated_at DESC LIMIT 5", [$id]);
        $open = RequestService::OPEN_STATUSES;
        $requests = Db::all(
            'SELECT id, title, type, status, progress FROM requests WHERE customer_id = ? AND status IN (' . implode(',', array_fill(0, count($open), '?')) . ') ORDER BY updated_at DESC LIMIT 5',
            [$id, ...$open]
        );
        $services = Db::all("SELECT * FROM services WHERE customer_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 5", [$id]);
        $unpaid = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(total_cents), 0) AS cents FROM invoices WHERE customer_id = ? AND status = 'issued'", [$id]);

        return [
            'id'          => $id,
            'number'      => sprintf('K-%05d', $id),
            'name'        => (string)$c['name'],
            'first_name'  => (string)($c['first_name'] ?: explode(' ', (string)$c['name'])[0]),
            'since'       => substr((string)$c['created_at'], 0, 10),
            'linked_at'   => $c['discord_linked_at'] ?? null,
            'tickets'     => array_map(static fn($t) => [
                'id' => (int)$t['id'], 'subject' => $t['subject'], 'status' => $t['status'],
                'status_label' => self::TICKET_STATUSES[$t['status']] ?? $t['status'], 'updated_at' => $t['updated_at'],
                'url' => $site . '/konto/tickets/' . (int)$t['id'],
            ], $tickets),
            'requests'    => array_map(static fn($r) => [
                'id' => (int)$r['id'], 'title' => $r['title'] !== '' ? $r['title'] : (Notifier::TYPES[$r['type']] ?? $r['type']),
                'status_label' => RequestService::STATUSES[$r['status']] ?? $r['status'], 'progress' => (int)$r['progress'],
                'url' => $site . '/konto/anfragen/' . (int)$r['id'],
            ], $requests),
            'services'    => array_map(static fn($s) => [
                'id' => (int)$s['id'], 'name' => $s['name'], 'state' => Hosting::state($s),
                'state_label' => Hosting::STATES[Hosting::state($s)][0], 'expires_on' => $s['expires_on'],
                'days_left' => Hosting::daysLeft($s), 'url' => $site . '/konto/dienste/' . (int)$s['id'],
            ], $services),
            'unpaid'      => ['count' => (int)$unpaid['n'], 'total' => money((int)$unpaid['cents'])],
            'links'       => [
                'account'    => $site . '/konto',
                'new_ticket' => $site . '/konto/tickets/neu',
                'tickets'    => $site . '/konto/tickets',
                'invoices'   => $site . '/konto/rechnungen',
                'settings'   => $site . '/konto/einstellungen',
            ],
            'tickets_enabled' => Settings::on('tickets_enabled'),
        ];
    }

    /** Customer details for staff commands. Still no full address – that stays in the staff area. */
    public static function customerForStaff(array $c): array
    {
        $id = (int)$c['id'];
        $out = self::customerOverview($c);
        $out += [
            'email'          => (string)$c['email'],
            'company'        => (string)$c['company'],
            'city'           => trim($c['zip'] . ' ' . $c['city']),
            'discord'        => (string)$c['discord'],
            'discord_id'     => $c['discord_id'],
            'verified'       => !empty($c['email_verified_at']),
            'twofa'          => !empty($c['totp_enabled_at']),
            'deleted'        => !empty($c['deleted_at']),
            'last_login'     => Account::lastLogin('customer', $id),
            'counts'         => [
                'tickets'  => (int)Db::value('SELECT COUNT(*) FROM tickets WHERE customer_id = ?', [$id]),
                'requests' => (int)Db::value('SELECT COUNT(*) FROM requests WHERE customer_id = ?', [$id]),
                'invoices' => (int)Db::value("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status <> 'draft'", [$id]),
                'services' => (int)Db::value('SELECT COUNT(*) FROM services WHERE customer_id = ?', [$id]),
            ],
            'staff_url'      => Account::baseUrl('staff') . '/kunden/' . $id,
            'mail_enabled'   => Mailer::enabled(),
        ];
        return $out;
    }
}
