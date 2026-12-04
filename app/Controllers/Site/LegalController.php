<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Validator;
use App\Core\View;
use App\Services\Legal;

/** AGB, withdrawal policy, the withdrawal function and the cancellation button. */
final class LegalController
{
    private const FORMS = [
        'withdrawal'  => ['/vertrag-widerrufen', 'Vertrag widerrufen'],
        'termination' => ['/vertraege-kuendigen', 'Verträge hier kündigen'],
    ];

    public function terms(): void
    {
        $this->document('terms');
    }

    public function withdrawal(): void
    {
        $this->document('withdrawal');
    }

    private function document(string $kind): void
    {
        if (!Legal::enabled()) {
            header('X-Robots-Tag: noindex');
        }
        View::render('site/legal/document', ['kind' => $kind, 'doc' => Legal::current($kind)], Legal::KINDS[$kind][0]);
    }

    public function withdrawForm(): void
    {
        $this->form('withdrawal');
    }

    public function terminateForm(): void
    {
        if (!\App\Services\Settings::on('termination_button')) {
            abort(404);
        }
        $this->form('termination');
    }

    public function withdrawReview(): void
    {
        $this->review('withdrawal');
    }

    public function terminateReview(): void
    {
        if (!\App\Services\Settings::on('termination_button')) {
            abort(404);
        }
        $this->review('termination');
    }

    public function withdrawSubmit(): void
    {
        $this->submit('withdrawal');
    }

    public function terminateSubmit(): void
    {
        if (!\App\Services\Settings::on('termination_button')) {
            abort(404);
        }
        $this->submit('termination');
    }

    private function guard(): void
    {
        if (!Legal::enabled()) {
            abort(404);
        }
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store');
    }

    /** Step 1: enter the details. Works without an account, prefilled when signed in. */
    private function form(string $kind): void
    {
        $this->guard();
        $user = Auth::user();
        $pending = $_SESSION['_declaration'][$kind] ?? null;
        View::render('site/legal/declare', [
            'kind'    => $kind,
            'form'    => self::FORMS[$kind],
            'step'    => 'form',
            'values'  => $pending ?? [
                'name'  => $user ? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: (string)($user['name'] ?? '') : '',
                'email' => (string)($user['email'] ?? ''),
                'contract_ref' => mb_substr(trim((string)($_GET['vertrag'] ?? '')), 0, 120),
                'termination_type' => 'ordinary', 'termination_date' => '', 'reason' => '',
            ],
        ], self::FORMS[$kind][1]);
    }

    /** Step 2: check the details, then confirm with the final button. */
    private function review(string $kind): void
    {
        $this->guard();
        $back = self::FORMS[$kind][0];
        $v = new Validator($_POST);
        $data = [
            'name'         => $v->text('name', 2, 120, 'Name'),
            'email'        => $v->email('email'),
            'contract_ref' => $v->text('contract_ref', 2, 120, 'Vertrag'),
            'reason'       => $v->text('reason', 0, 1000, 'Begründung', true),
            'termination_type' => '',
            'termination_date' => '',
        ];
        if ($kind === 'termination') {
            $data['termination_type'] = $v->oneOf('termination_type', array_keys(Legal::TERMINATION_TYPES), 'Bitte wähle die Art der Kündigung.');
            $data['termination_date'] = ($_POST['asap'] ?? '') === '1' ? '' : $v->date('termination_date', true);
            if ($data['termination_type'] === 'extraordinary' && mb_strlen($data['reason']) < 5) {
                $v->addError('reason', 'Bitte nenne den wichtigen Grund für die außerordentliche Kündigung.');
            }
        }
        if ($v->fails()) {
            fail_back($v->errors(), $back);
        }
        $_SESSION['_declaration'][$kind] = $data;
        View::render('site/legal/declare', ['kind' => $kind, 'form' => self::FORMS[$kind], 'step' => 'review', 'values' => $data], self::FORMS[$kind][1]);
    }

    private function submit(string $kind): void
    {
        $this->guard();
        $data = $_SESSION['_declaration'][$kind] ?? null;
        if (!is_array($data)) {
            redirect(self::FORMS[$kind][0]);
        }
        if (!RateLimiter::ip('declaration', [['window' => 3600, 'max' => 6]])) {
            fail_back([], self::FORMS[$kind][0], 'Zu viele Erklärungen in kurzer Zeit. Bitte versuch es später erneut oder schreib uns eine E-Mail.');
        }
        unset($_SESSION['_declaration'][$kind]);
        $row = Legal::declare($kind, $data);
        View::render('site/legal/declare', ['kind' => $kind, 'form' => self::FORMS[$kind], 'step' => 'done', 'values' => $data, 'row' => $row], self::FORMS[$kind][1]);
    }
}
