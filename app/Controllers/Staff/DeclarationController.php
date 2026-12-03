<?php
declare(strict_types=1);

namespace App\Controllers\Staff;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Validator;
use App\Core\View;

/** Withdrawals and cancellations customers declared on the website. */
final class DeclarationController
{
    public function index(): void
    {
        Auth::require();
        $status = ($_GET['status'] ?? 'open') === 'done' ? 'done' : 'open';
        View::render('staff/declarations', [
            'status' => $status,
            'rows'   => Db::all(
                "SELECT d.*, r.public_id AS request_public_id, s.name AS service_name, st.name AS handler
                 FROM contract_declarations d
                 LEFT JOIN requests r ON r.id = d.request_id
                 LEFT JOIN services s ON s.id = d.service_id
                 LEFT JOIN staff st ON st.id = d.handled_by
                 WHERE d.status = ? ORDER BY d.id DESC LIMIT 200",
                [$status]
            ),
        ], 'Widerrufe & Kündigungen');
    }

    public function update(array $p): void
    {
        $staff = Auth::require();
        $row = Db::one('SELECT * FROM contract_declarations WHERE id = ?', [id_param($p)]) ?? abort(404);
        $v = new Validator($_POST);
        $note = $v->text('note', 0, 1000, 'Notiz', true);
        if ($v->fails()) {
            fail_back($v->errors(), '/erklaerungen');
        }
        $done = ($_POST['done'] ?? '') === '1';
        Db::exec(
            "UPDATE contract_declarations SET note = ?, status = ?, handled_by = ?, handled_at = " . ($done ? "datetime('now')" : 'NULL') . ' WHERE id = ?',
            [$note, $done ? 'done' : 'open', $done ? $staff['id'] : null, $row['id']]
        );
        audit('staff:' . $staff['id'], $done ? 'declaration_done' : 'declaration_reopened', $row['public_id']);
        flash('success', $done ? $row['public_id'] . ' als erledigt markiert.' : 'Gespeichert.');
        redirect('/erklaerungen' . ($done ? '' : '?status=' . $row['status']));
    }
}
