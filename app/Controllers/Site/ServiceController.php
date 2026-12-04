<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Validator;
use App\Core\View;
use App\Services\Balance;
use App\Services\Hosting;
use App\Services\Legal;
use App\Services\Settings;
use RuntimeException;

final class ServiceController
{
    public function index(): void
    {
        $user = $this->guard();
        View::render('site/account/services', [
            'services' => Db::all("SELECT * FROM services WHERE customer_id = ? ORDER BY status = 'cancelled', expires_on IS NULL, expires_on, id DESC", [$user['id']]),
        ], 'Meine Dienste', 'portal');
    }

    public function show(array $p): void
    {
        $user = $this->guard();
        $s = Hosting::find(id_param($p), (int)$user['id']);
        if (!$s) {
            abort(404);
        }
        View::render('site/account/service', [
            's'       => $s,
            'events'  => Hosting::events((int)$s['id'], false),
            'balance' => Balance::of((int)$user['id']),
            'price'   => Balance::renewalPrice($s),
            'blocker' => Balance::renewBlocker($s, $user),
        ], $s['name'], 'portal');
    }

    /** Renew one term from the prepaid balance. */
    public function renew(array $p): void
    {
        $user = $this->guard();
        $s = Hosting::find(id_param($p), (int)$user['id']) ?? abort(404);
        $back = '/konto/dienste/' . $s['id'];
        $early = true;
        if (Legal::enabled()) {
            $v = new Validator($_POST);
            $v->accepted('terms', 'Bitte bestätige die AGB.');
            $v->accepted('early_start', 'Bitte bestätige, dass die Verlängerung sofort gelten soll.');
            if ($v->fails()) {
                fail_back($v->errors(), $back, 'Bitte bestätige beide Punkte, um zu verlängern.');
            }
        }
        try {
            $r = Balance::renew($s, $user, $early);
        } catch (RuntimeException $e) {
            fail_back([], $back, $e->getMessage());
        }
        flash('success', 'Verlängert bis ' . date_de($r['until']) . '. ' . money($r['price']) . ' wurden von deinem Guthaben abgebucht.');
        redirect($back);
    }

    public function balance(): void
    {
        $user = Auth::require();
        View::render('site/account/balance', [
            'balance'   => Balance::of((int)$user['id']),
            'entries'   => Balance::entries((int)$user['id']),
            'reference' => Balance::reference((int)$user['id']),
            'bank'      => Balance::bank(),
            'services'  => Settings::on('hosting_customer_view') ? Db::all("SELECT * FROM services WHERE customer_id = ? AND status <> 'cancelled' AND price_cents > 0 AND term_months > 0 ORDER BY expires_on", [$user['id']]) : [],
            'offers'    => Db::all("SELECT o.amount_cents, r.id AS request_id, r.public_id, r.title FROM request_offers o JOIN requests r ON r.id = o.request_id
                                    WHERE r.customer_id = ? AND o.status = 'pending' AND o.amount_cents > 0 ORDER BY o.id DESC", [$user['id']]),
        ], 'Guthaben', 'portal');
    }

    private function guard(): array
    {
        $user = Auth::require();
        if (!Settings::on('hosting_customer_view')) {
            abort(404);
        }
        return $user;
    }
}
