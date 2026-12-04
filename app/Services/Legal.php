<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Security;
use DateTimeImmutable;
use RuntimeException;

/**
 * Consumer-law pieces that become relevant once the business is registered:
 * AGB and withdrawal policy (versioned, editable), consent on offer acceptance,
 * the withdrawal function (§ 356a BGB) and the cancellation button (§ 312k BGB).
 */
final class Legal
{
    public const KINDS = [
        'terms'      => ['AGB', 'Allgemeine Geschäftsbedingungen', '/agb', 'agb.md'],
        'withdrawal' => ['Widerrufsbelehrung', 'Widerrufsbelehrung & Muster-Widerrufsformular', '/widerruf', 'widerruf.md'],
    ];
    public const WITHDRAWAL_DAYS = 14;
    public const TERMINATION_TYPES = ['ordinary' => 'Ordentliche Kündigung', 'extraordinary' => 'Außerordentliche Kündigung'];

    public static function enabled(): bool
    {
        return Settings::on('legal_enabled');
    }

    /* ---------- documents ---------- */

    public static function defaultBody(string $kind): string
    {
        return trim((string)file_get_contents(BASE_PATH . '/resources/legal/' . self::KINDS[$kind][3]));
    }

    /** Latest saved version; the shipped default counts as version 1 and is stored on first use. */
    public static function current(string $kind): array
    {
        if (!isset(self::KINDS[$kind])) {
            throw new RuntimeException('Unknown legal document');
        }
        $doc = Db::one('SELECT * FROM legal_documents WHERE kind = ? ORDER BY version DESC LIMIT 1', [$kind]);
        // Shipped text that was never edited follows updates of the shipped text (as a new version, old ones stay).
        if ($doc && $doc['created_by'] === null && trim($doc['body']) !== self::defaultBody($kind)) {
            Db::exec('INSERT OR IGNORE INTO legal_documents (kind, version, body) VALUES (?, ?, ?)', [$kind, (int)$doc['version'] + 1, self::defaultBody($kind)]);
            $doc = Db::one('SELECT * FROM legal_documents WHERE kind = ? ORDER BY version DESC LIMIT 1', [$kind]);
        }
        if ($doc) {
            return $doc;
        }
        Db::exec('INSERT OR IGNORE INTO legal_documents (kind, version, body) VALUES (?, 1, ?)', [$kind, self::defaultBody($kind)]);
        return Db::one('SELECT * FROM legal_documents WHERE kind = ? ORDER BY version DESC LIMIT 1', [$kind]);
    }

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM legal_documents WHERE id = ?', [$id]);
    }

    /** Stores a new version if the text changed. Returns true when a new version was created. */
    public static function save(string $kind, string $body, int $staffId): bool
    {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        $current = self::current($kind);
        if ($body === trim($current['body'])) {
            return false;
        }
        Db::exec('INSERT INTO legal_documents (kind, version, body, created_by) VALUES (?, ?, ?, ?)', [$kind, (int)$current['version'] + 1, $body, $staffId]);
        return true;
    }

    public static function versions(string $kind): array
    {
        return Db::all('SELECT d.id, d.version, d.created_at, s.name AS author FROM legal_documents d LEFT JOIN staff s ON s.id = d.created_by WHERE d.kind = ? ORDER BY d.version DESC LIMIT 20', [$kind]);
    }

    /** Values for {{placeholders}}, taken from the operator details. */
    public static function placeholders(): array
    {
        $b = (array)config('business', []);
        $v = static fn(string $k): string => trim((string)($b[$k] ?? ''));
        $owner = $v('owner');
        $name = $v('name');
        $head = $name !== '' && $name !== $owner ? $owner . ' – ' . $name : $owner;
        $lines = array_filter([$head, $v('street'), trim($v('zip') . ' ' . $v('city')), $v('country') ?: 'Deutschland',
            $v('email') !== '' ? 'E-Mail: ' . $v('email') : '', $v('phone') !== '' ? 'Telefon: ' . $v('phone') : '']);
        return [
            'anbieter'      => implode("\n", $lines),
            'anbieter_kurz' => implode(', ', array_filter([$head, $v('street'), trim($v('zip') . ' ' . $v('city')), $v('email')])),
            'email'         => $v('email'),
            'website'       => RequestService::siteUrl(),
            'zahlungsziel'  => (string)max(1, (int)($b['payment_days'] ?? 14)),
            'karenz'        => (string)max(0, (int)Settings::get('hosting_grace_days')),
        ];
    }

    public static function fill(string $body): string
    {
        $values = self::placeholders();
        return (string)preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static fn(array $m): string => $values[$m[1]] ?? $m[0], $body);
    }

    /**
     * Renders the small markdown subset used by the legal texts:
     * "## " / "### " headings, "- " and "1. " lists, **bold**, blank lines between paragraphs.
     */
    public static function html(string $body): string
    {
        $out = [];
        $list = null;
        $para = [];
        $inline = static function (string $s): string {
            $s = e($s);
            $s = (string)preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $s);
            return (string)preg_replace_callback('#https?://[^\s<]+?(?=[.,;:!?)]*(?:\s|<|$))#', static fn(array $m): string => '<a href="' . $m[0] . '">' . $m[0] . '</a>', $s);
        };
        $flushPara = static function () use (&$para, &$out, $inline): void {
            if ($para) {
                $out[] = '<p>' . implode('<br>', array_map($inline, $para)) . '</p>';
                $para = [];
            }
        };
        $flushList = static function () use (&$list, &$out): void {
            if ($list) {
                $start = $list[0] === 'ol' && ($list[2] ?? 1) > 1 ? ' start="' . (int)$list[2] . '"' : '';
                $out[] = "<{$list[0]}{$start}>" . implode('', $list[1]) . "</{$list[0]}>";
                $list = null;
            }
        };
        foreach (explode("\n", self::fill($body)) as $line) {
            $t = rtrim($line);
            if ($t === '') {
                $flushPara();
                $flushList();
                continue;
            }
            if (preg_match('/^(#{2,3})\s+(.+)$/', $t, $m)) {
                $flushPara();
                $flushList();
                $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
                $out[] = "<{$tag}>" . $inline($m[2]) . "</{$tag}>";
                continue;
            }
            if (preg_match('/^(-|\d+\.)\s+(.+)$/', $t, $m)) {
                $flushPara();
                $type = $m[1] === '-' ? 'ul' : 'ol';
                if ($list && $list[0] !== $type) {
                    $flushList();
                }
                $list ??= [$type, [], $type === 'ol' ? (int)$m[1] : 1];
                $list[1][] = '<li>' . $inline($m[2]) . '</li>';
                continue;
            }
            $flushList();
            $para[] = $t;
        }
        $flushPara();
        $flushList();
        return implode("\n", $out);
    }

    /** Plain-text version for e-mail attachments. */
    public static function text(array $doc): string
    {
        $title = self::KINDS[$doc['kind']][1];
        $body = (string)preg_replace(['/^#{2,3}\s+/m', '/\*\*(.+?)\*\*/'], ['', '$1'], self::fill($doc['body']));
        return $title . "\n" . str_repeat('=', mb_strlen($title)) . "\n\n" . $body
            . "\n\nStand: Version " . (int)$doc['version'] . ' vom ' . date_de($doc['created_at']) . "\n";
    }

    /* ---------- consent on offer acceptance ---------- */

    public static function withdrawalUntil(?string $from = null): string
    {
        return (new DateTimeImmutable($from ?? 'now'))->modify('+' . self::WITHDRAWAL_DAYS . ' days')->format('Y-m-d');
    }

    public static function recordConsent(array $request, array $offer, bool $earlyStart): array
    {
        $terms = self::current('terms');
        $withdrawal = self::current('withdrawal');
        $until = self::withdrawalUntil();
        Db::exec(
            'INSERT INTO offer_consents (offer_id, request_id, terms_id, withdrawal_id, early_start, withdrawal_until, ip_hash, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$offer['id'], $request['id'], $terms['id'], $withdrawal['id'], $earlyStart ? 1 : 0, $until,
             Security::hmac('ip|' . Security::clientIp()), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)]
        );
        return ['terms' => $terms, 'withdrawal' => $withdrawal, 'until' => $until, 'early_start' => $earlyStart];
    }

    public static function consentFor(int $offerId): ?array
    {
        return Db::one(
            'SELECT c.*, t.version AS terms_version, w.version AS withdrawal_version FROM offer_consents c
             LEFT JOIN legal_documents t ON t.id = c.terms_id LEFT JOIN legal_documents w ON w.id = c.withdrawal_id WHERE c.offer_id = ?',
            [$offerId]
        );
    }

    /** True while a consumer could still withdraw (within 14 days, no early start or service not complete). */
    public static function withdrawalOpen(?array $consent): bool
    {
        return $consent !== null && $consent['withdrawal_until'] >= date('Y-m-d');
    }

    /** Contract confirmation on a durable medium (§ 312f BGB) with AGB and withdrawal policy attached. */
    public static function sendConfirmation(array $request, array $offer, array $consent, ?string $receipt = null): bool
    {
        $to = (string)$request['contact_email'];
        if ($to === '' || !Mailer::enabled()) {
            return false;
        }
        $url = $request['customer_id']
            ? RequestService::siteUrl('/konto/anfragen/' . $request['id'])
            : RequestService::trackingUrl(RequestService::tokenFor($request) ?? RequestService::rotateToken((int)$request['id']));
        $paidLine = (int)$offer['amount_cents'] > 0
            ? RequestService::priceLabel((int)$offer['amount_cents']) . ' wurden von deinem Guthaben abgebucht' . ($receipt ? ' (' . InvoiceService::docLabel() . ' ' . $receipt . ' im Kundenpanel)' : '') . '. '
            : '';
        $start = $consent['early_start']
            ? $paidLine . 'Du hast verlangt, dass wir sofort loslegen. Widerrufst du danach, schuldest du Wertersatz für bereits erbrachte Leistungen; bei vollständiger Erbringung erlischt dein Widerrufsrecht.'
            : $paidLine . 'Mit der Arbeit beginnen wir nach Ablauf der Widerrufsfrist am ' . date_de($consent['until']) . '. Möchtest du, dass es früher losgeht, schreib uns einfach.';
        $facts = [
            'Auftrag'   => $request['public_id'] . ' – ' . ($request['title'] ?: Notifier::TYPES[$request['type']]),
            'Preis'     => RequestService::priceLabel((int)$offer['amount_cents']) . ((int)$offer['amount_cents'] > 0 ? ' (' . InvoiceService::priceNote() . ')' : ''),
        ] + ($offer['delivery'] !== '' ? ['Lieferzeit' => $offer['delivery']] : []) + [
            'Geschlossen am' => date_de(gmdate('Y-m-d H:i:s'), true) . ' Uhr',
            'AGB'            => 'Version ' . (int)$consent['terms']['version'],
        ];
        $message = Mailer::compose($request['name'], [
            'danke für deinen Auftrag! Hiermit bestätigen wir ihn. Den Leistungsumfang findest du unten, die AGB und die Widerrufsbelehrung mit dem Muster-Widerrufsformular hängen als Datei an.',
            $start,
            'Widerrufen kannst du als Verbraucher bis zum ' . date_de($consent['until']) . ' – zum Beispiel über ' . RequestService::siteUrl('/vertrag-widerrufen') . '.',
        ], 'Auftrag ansehen', $url, $facts, (string)$offer['description']);
        $message['attachments'] = [
            ['AGB-' . self::slug() . '.txt', self::text($consent['terms'])],
            ['Widerrufsbelehrung-' . self::slug() . '.txt', self::text($consent['withdrawal'])],
        ];
        $sent = Mailer::send($to, 'Auftragsbestätigung: ' . $request['public_id'], $message);
        if ($sent) {
            Db::exec('UPDATE offer_consents SET confirmation_sent = 1 WHERE offer_id = ?', [$offer['id']]);
        }
        return $sent;
    }

    private static function slug(): string
    {
        return preg_replace('/[^A-Za-z0-9.-]+/', '', (string)config('business.name', 'Clyve.dev')) ?: 'Clyve';
    }

    /* ---------- withdrawal function and cancellation button ---------- */

    /** Tries to match the reference the customer typed to one of their requests or services. */
    public static function matchContract(string $kind, string $ref, string $email): array
    {
        $ref = trim($ref);
        $match = ['request_id' => null, 'service_id' => null, 'customer_id' => null];
        $email = mb_strtolower(trim($email));
        if (preg_match('/\b([A-F0-9]{8})\b/i', $ref, $m)) {
            $req = Db::one('SELECT id, customer_id, email FROM requests WHERE upper(public_id) = upper(?)', [$m[1]]);
            $owner = $req ? mb_strtolower((string)($req['customer_id'] ? Db::value('SELECT email FROM customers WHERE id = ?', [$req['customer_id']]) : $req['email'])) : '';
            if ($req && $owner === $email) {
                $match['request_id'] = (int)$req['id'];
                $match['customer_id'] = $req['customer_id'] ? (int)$req['customer_id'] : null;
            }
        }
        if ($kind === 'termination' && preg_match('/(?:#|dienst\s*#?)\s*(\d{1,7})\b/i', $ref, $m)) {
            $svc = Db::one('SELECT s.id, s.customer_id, c.email FROM services s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?', [(int)$m[1]]);
            if ($svc && mb_strtolower((string)$svc['email']) === $email) {
                $match['service_id'] = (int)$svc['id'];
                $match['customer_id'] = (int)$svc['customer_id'];
            }
        }
        return $match;
    }

    public static function declare(string $kind, array $data): array
    {
        $publicId = ($kind === 'withdrawal' ? 'W-' : 'K-') . strtoupper(bin2hex(random_bytes(4)));
        $match = self::matchContract($kind, $data['contract_ref'], $data['email']);
        $id = Db::insert(
            'INSERT INTO contract_declarations (public_id, kind, name, email, contract_ref, termination_type, termination_date, reason, request_id, service_id, customer_id, ip_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$publicId, $kind, $data['name'], $data['email'], $data['contract_ref'], $data['termination_type'] ?? '', $data['termination_date'] ?? '',
             $data['reason'] ?? '', $match['request_id'], $match['service_id'], $match['customer_id'], Security::hmac('ip|' . Security::clientIp())]
        );
        $row = Db::one('SELECT * FROM contract_declarations WHERE id = ?', [$id]);
        if ($match['request_id']) {
            Db::exec("INSERT INTO request_messages (request_id, author_type, body) VALUES (?, 'system', ?)", [$match['request_id'],
                ($kind === 'withdrawal' ? 'Widerruf erklärt' : 'Kündigung erklärt') . ' (' . $publicId . ').']);
        }
        if ($match['service_id']) {
            Hosting::log($match['service_id'], 'termination', 'Kündigung eingegangen (' . $publicId . ').', 'customer');
        }
        self::sendReceipt($row);
        $row = Db::one('SELECT * FROM contract_declarations WHERE id = ?', [$id]);
        Notifier::event(
            ($kind === 'withdrawal' ? 'Widerruf eingegangen: ' : 'Kündigung eingegangen: ') . $publicId,
            $data['contract_ref'],
            ['Name' => $data['name'], 'E-Mail' => $data['email']] + ($match['request_id'] || $match['service_id'] ? ['Zugeordnet' => 'ja'] : ['Zugeordnet' => 'nein, bitte prüfen']),
            'Vertragserklärungen'
        );
        audit('customer:' . ($match['customer_id'] ?? 0), $kind === 'withdrawal' ? 'withdrawal_declared' : 'termination_declared', $publicId);
        return $row;
    }

    /** Receipt on a durable medium, with date and time (§ 312k Abs. 4, § 356a BGB). */
    private static function sendReceipt(array $d): void
    {
        if (!Mailer::enabled()) {
            return;
        }
        $isW = $d['kind'] === 'withdrawal';
        $facts = [
            'Eingangsnummer'     => $d['public_id'],
            'Eingegangen am'     => date_de($d['created_at'], true) . ' Uhr',
            'Vertrag'            => $d['contract_ref'],
            'Name'               => $d['name'],
        ];
        if (!$isW) {
            $facts['Art'] = self::TERMINATION_TYPES[$d['termination_type']] ?? '';
            $facts['Gewünscht zum'] = $d['termination_date'] !== '' ? date_de($d['termination_date']) : 'nächstmöglichen Zeitpunkt';
        }
        $lines = $isW
            ? ['wir haben deinen Widerruf erhalten. Diese E-Mail bestätigt den Eingang mit Datum und Uhrzeit.', 'Wir bearbeiten ihn umgehend und melden uns, falls wir noch etwas von dir brauchen. Bereits geleistete Zahlungen erstatten wir dir innerhalb von 14 Tagen nach den Regeln der Widerrufsbelehrung.']
            : ['wir haben deine Kündigung erhalten. Diese E-Mail bestätigt den Eingang mit Datum und Uhrzeit.', 'Sobald wir sie bearbeitet haben, bekommst du eine Bestätigung, wann dein Vertrag endet.'];
        $sent = Mailer::send($d['email'], ($isW ? 'Eingangsbestätigung deines Widerrufs ' : 'Eingangsbestätigung deiner Kündigung ') . $d['public_id'],
            Mailer::compose($d['name'], $lines, null, null, $facts, $d['reason']));
        if ($sent) {
            Db::exec('UPDATE contract_declarations SET receipt_sent = 1 WHERE id = ?', [$d['id']]);
        }
    }

    public static function openDeclarations(): int
    {
        return (int)Db::value("SELECT COUNT(*) FROM contract_declarations WHERE status = 'open'");
    }
}
