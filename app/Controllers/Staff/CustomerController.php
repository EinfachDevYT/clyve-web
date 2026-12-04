<?php
declare(strict_types=1);

namespace App\Controllers\Staff;

use App\Core\Auth;
use App\Core\Db;
use App\Core\View;
use App\Services\CustomerDeletion;

final class CustomerController
{
    public function index(): void
    {
        Auth::require();
        $q = trim((string)($_GET['q'] ?? ''));
        $q = mb_substr($q, 0, 80);

        $customers = $q === ''
            ? Db::all('SELECT * FROM customers WHERE is_preview = 0 ORDER BY deleted_at IS NOT NULL, id DESC LIMIT 200')
            : Db::all(
                "SELECT * FROM customers WHERE is_preview = 0 AND (name LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\' OR discord LIKE ? ESCAPE '\\') ORDER BY name LIMIT 200",
                array_fill(0, 3, '%' . addcslashes($q, '%_\\') . '%')
            );

        View::render('staff/customers/index', ['customers' => $customers, 'q' => $q], 'Kunden');
    }

    public function show(array $p): void
    {
        Auth::require();
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        $id = (int)$customer['id'];

        View::render('staff/customers/show', [
            'customer' => $customer,
            'requests' => Db::all('SELECT * FROM requests WHERE customer_id = ? ORDER BY id DESC', [$id]),
            'tickets'  => Db::all('SELECT * FROM tickets WHERE customer_id = ? ORDER BY updated_at DESC', [$id]),
            'invoices' => Db::all('SELECT * FROM invoices WHERE customer_id = ? ORDER BY id DESC', [$id]),
            'services' => Db::all("SELECT * FROM services WHERE customer_id = ? ORDER BY status = 'cancelled', id DESC", [$id]),
            'lastLogin' => \App\Services\Account::lastLogin('customer', $id),
            'resetLink' => $this->takeLink($id),
            'deleteBlockers' => CustomerDeletion::adminBlockers($customer),
            'mustKeep'  => CustomerDeletion::mustKeep($customer),
            'unpaid'    => (int)Db::value("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status = 'issued'", [$id]),
            'balance'   => \App\Services\Balance::of($id),
            'balanceEntries' => \App\Services\Balance::entries($id, 15),
        ], $customer['name']);
    }

    /** Staff menu „Kundenansicht“: opens the fictional preview customer. */
    public function viewPreview(): void
    {
        $staff = Auth::requireAdmin();
        header('Location: ' . \App\Services\Impersonation::link(\App\Services\Impersonation::previewCustomerId(), (int)$staff['id']), true, 303);
        header('Referrer-Policy: no-referrer');
        exit;
    }

    /** "Als Kunde ansehen": read-only view of the customer area, opened in a new tab. */
    public function viewAs(array $p): void
    {
        $staff = Auth::requireAdmin();
        $customer = Db::one('SELECT id, deleted_at FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        if ($customer['deleted_at']) {
            fail_back([], '/kunden/' . $customer['id'], 'Gelöschte Konten können nicht angesehen werden.');
        }
        header('Location: ' . \App\Services\Impersonation::link((int)$customer['id'], (int)$staff['id']), true, 303);
        header('Referrer-Policy: no-referrer');
        exit;
    }

    /** Books a top-up (transfer arrived), a payout of the remaining balance or a correction. */
    public function bookBalance(array $p): void
    {
        $staff = Auth::requireAdmin();
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        $back = '/kunden/' . $customer['id'] . '#guthaben';
        $v = new \App\Core\Validator($_POST);
        $kind = $v->oneOf('kind', ['topup', 'payout', 'correction'], 'Bitte wähle die Art der Buchung.');
        $note = $v->text('note', 0, 200, 'Notiz');
        $raw = trim((string)($_POST['amount'] ?? ''));
        $negative = str_starts_with($raw, '-');
        $cents = parse_money(ltrim($raw, '-+ '));
        if ($cents === null || $cents <= 0) {
            $v->addError('amount', 'Bitte einen Betrag größer 0 eingeben.');
        }
        if ($v->fails()) {
            fail_back($v->errors(), $back);
        }
        try {
            \App\Services\Balance::book((int)$customer['id'], $negative ? -$cents : $cents, $kind, $note, (int)$staff['id']);
        } catch (\RuntimeException) {
            fail_back([], $back, 'Das Guthaben darf nicht negativ werden.');
        }
        audit('staff:' . $staff['id'], 'balance_' . $kind, '#' . $customer['id'] . ' ' . ($negative ? '-' : '') . $cents);
        flash('success', \App\Services\Balance::KINDS[$kind] . ' gebucht. Neues Guthaben: ' . money(\App\Services\Balance::of((int)$customer['id'])) . '.');
        redirect($back);
    }

    private function takeLink(int $id): ?array
    {
        $link = $_SESSION['_customer_link'] ?? null;
        unset($_SESSION['_customer_link']);
        return is_array($link) && (int)$link['id'] === $id ? $link : null;
    }

    public function resetTwoFactor(array $p): void
    {
        $admin = Auth::requireAdmin();
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        \App\Services\Account::disableTwoFactor('customer', (int)$customer['id'], 'twofa_reset');
        \App\Services\Account::revokeSessions('customer', (int)$customer['id']);
        \App\Services\Account::notify($customer, 'Zwei-Faktor-Anmeldung zurückgesetzt', ['auf deine Anfrage hin wurde die Zwei-Faktor-Anmeldung deines Kontos zurückgesetzt. Du kannst sie in deinen Einstellungen neu einrichten.']);
        audit('staff:' . $admin['id'], 'customer_2fa_reset', '#' . $customer['id']);
        flash('success', 'Zwei-Faktor-Anmeldung des Kunden zurückgesetzt.');
        redirect('/kunden/' . $customer['id']);
    }

    public function verifyEmail(array $p): void
    {
        $admin = Auth::requireAdmin();
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        \App\Services\Account::markVerified((int)$customer['id']);
        audit('staff:' . $admin['id'], 'customer_email_verified', '#' . $customer['id']);
        flash('success', 'E-Mail-Adresse als bestätigt markiert.');
        redirect('/kunden/' . $customer['id']);
    }

    public function destroy(array $p): void
    {
        $admin = Auth::requireAdmin();
        $customer = Db::one('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [id_param($p)]) ?? abort(404);
        $back = '/kunden/' . $customer['id'];
        if ($blockers = CustomerDeletion::adminBlockers($customer)) {
            fail_back([], $back, $blockers[0]);
        }
        if (trim((string)($_POST['confirm'] ?? '')) !== 'LÖSCHEN') {
            fail_back(['confirm' => 'Bitte genau LÖSCHEN eintippen.'], $back);
        }
        $result = CustomerDeletion::close($customer);
        if (($_POST['notify'] ?? '') === '1') {
            CustomerDeletion::confirm($customer, $result);
        }
        audit('staff:' . $admin['id'], 'customer_' . $result, '#' . $customer['id']);
        flash('success', $result === 'deleted' ? 'Kunde vollständig gelöscht.' : 'Konto geschlossen und anonymisiert – Belege bleiben erhalten.');
        redirect($result === 'deleted' ? '/kunden' : $back);
    }

    public function unlinkDiscord(array $p): void
    {
        $admin = Auth::requireAdmin();
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        \App\Services\DiscordBot::unlink('customer', (int)$customer['id'], 'staff:' . $admin['id']);
        flash('success', 'Discord-Verknüpfung entfernt.');
        redirect('/kunden/' . $customer['id']);
    }

    public function sendResetLink(array $p): void
    {
        $admin = Auth::requireAdmin();
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [id_param($p)]) ?? abort(404);
        $url = \App\Services\Account::baseUrl('customer') . '/passwort-zuruecksetzen/'
            . \App\Services\Account::createToken('reset', 'customer', (int)$customer['id'], '', 86400);
        $sent = \App\Services\Mailer::send($customer['email'], 'Passwort zurücksetzen', \App\Services\Mailer::compose(explode(' ', (string)$customer['name'])[0], [
            'über den folgenden Link kannst du ein neues Passwort für dein Kundenkonto festlegen. Er ist 24 Stunden gültig und funktioniert nur einmal.',
        ], 'Neues Passwort festlegen', $url));
        $_SESSION['_customer_link'] = ['id' => $customer['id'], 'url' => $url, 'sent' => $sent];
        audit('staff:' . $admin['id'], 'customer_reset_link', '#' . $customer['id']);
        flash('success', $sent ? 'Link per E-Mail an den Kunden gesendet.' : 'Link erstellt – gib ihn dem Kunden sicher weiter.');
        redirect('/kunden/' . $customer['id']);
    }
}
