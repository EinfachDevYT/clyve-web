<?php
use App\Services\Legal;
[$action, $title] = $form;
$isW = $kind === 'withdrawal';
$type = Legal::TERMINATION_TYPES[$values['termination_type'] ?? ''] ?? '';
?>
<section class="legal declare">
  <p class="kicker mono"><?= $isW ? 'Widerrufsfunktion' : 'Kündigung' ?></p>
  <h1><?= e($title) ?></h1>

  <?php if ($step === 'form'): ?>
    <p><?= $isW
      ? 'Hier widerrufst du als Verbraucher einen Vertrag, den du in den letzten 14 Tagen mit uns geschlossen hast. Ein Grund ist nicht nötig. Nach dem Absenden bekommst du sofort eine Eingangsbestätigung per E-Mail.'
      : 'Hier beendest du einen laufenden Prepaid-Dienst bei uns, zum Beispiel dein Bot-Hosting. Rechtlich ist auch eine Prepaid-Buchung ein Vertrag – deshalb heißt der Button so. Ohne Verlängerung endet ein Dienst sowieso automatisch; kündigen musst du nur, wenn du ihn vorher beenden willst (z. B. aus wichtigem Grund). Nicht verbrauchtes Guthaben zahlen wir dir auf Wunsch aus. Du brauchst dafür kein Konto und bekommst sofort eine Eingangsbestätigung per E-Mail.' ?></p>
    <form class="panel glass stack" action="<?= e($action) ?>" method="post" novalidate>
      <?= csrf_field() ?>
      <div class="grid-2">
        <label class="field<?= invalid('name') ?>"><span>Vor- und Nachname</span>
          <input type="text" name="name" maxlength="120" required autocomplete="name" value="<?= e(old('name', $values['name'])) ?>"><?= error_for('name') ?></label>
        <label class="field<?= invalid('email') ?>"><span>E-Mail-Adresse <small class="muted">(für die Bestätigung)</small></span>
          <input type="email" name="email" maxlength="190" required autocomplete="email" value="<?= e(old('email', $values['email'])) ?>"><?= error_for('email') ?></label>
      </div>
      <label class="field<?= invalid('contract_ref') ?>"><span><?= $isW ? 'Welchen Vertrag widerrufst du?' : 'Welchen Vertrag kündigst du?' ?></span>
        <input type="text" name="contract_ref" maxlength="120" required value="<?= e(old('contract_ref', $values['contract_ref'])) ?>"
          placeholder="<?= $isW ? 'z. B. Anfrage 3FA9C21B oder „Discord-Bot vom 01.12.“' : 'z. B. Dienst #12, „Ticket-Bot Hosting“ oder Anfrage 3FA9C21B' ?>"><?= error_for('contract_ref') ?>
        <small class="muted">Die Nummer findest du in deinem Kundenpanel oder in unseren E-Mails. Eine Beschreibung reicht auch.</small></label>
      <?php if (!$isW): ?>
        <fieldset class="field<?= invalid('termination_type') ?>"><span>Art der Kündigung</span>
          <?php foreach (Legal::TERMINATION_TYPES as $key => $label): ?>
            <label class="consent"><input type="radio" name="termination_type" value="<?= e($key) ?>"<?= old('termination_type', $values['termination_type']) === $key ? ' checked' : '' ?>>
              <span><b><?= e($label) ?></b> – <?= $key === 'ordinary' ? 'zum Ende der Laufzeit bzw. zum nächstmöglichen Termin' : 'aus wichtigem Grund, bitte unten begründen' ?></span></label>
          <?php endforeach ?><?= error_for('termination_type') ?>
        </fieldset>
        <div class="grid-2">
          <label class="consent"><input type="checkbox" name="asap" value="1"<?= old('asap', $values['termination_date'] === '' ? '1' : '') === '1' ? ' checked' : '' ?>><span>Zum <b>nächstmöglichen Zeitpunkt</b></span></label>
          <label class="field<?= invalid('termination_date') ?>"><span>oder zum Datum</span>
            <input type="date" name="termination_date" value="<?= e(old('termination_date', $values['termination_date'])) ?>" min="<?= date('Y-m-d') ?>"><?= error_for('termination_date') ?></label>
        </div>
      <?php endif ?>
      <label class="field<?= invalid('reason') ?>"><span><?= $isW ? 'Nachricht' : 'Begründung' ?> <small class="muted">(<?= $isW ? 'freiwillig' : 'nur bei außerordentlicher Kündigung nötig' ?>)</small></span>
        <textarea name="reason" rows="3" maxlength="1000"><?= e(old('reason', $values['reason'])) ?></textarea><?= error_for('reason') ?></label>
      <div class="row-end"><button class="pill" type="submit">Weiter zur Bestätigung</button></div>
    </form>
    <p class="muted small">Du kannst <?= $isW ? 'den Widerruf' : 'die Kündigung' ?> natürlich auch per E-Mail an <a href="mailto:<?= e((string)config('business.email', '')) ?>"><?= e((string)config('business.email', '')) ?></a> schicken.</p>

  <?php elseif ($step === 'review'): ?>
    <p>Bitte prüfe deine Angaben. Erst mit dem Klick auf den Button unten ist <?= $isW ? 'dein Widerruf' : 'deine Kündigung' ?> abgegeben.</p>
    <div class="panel glass">
      <dl class="kv">
        <dt>Name</dt><dd><?= e($values['name']) ?></dd>
        <dt>E-Mail</dt><dd><?= e($values['email']) ?></dd>
        <dt>Vertrag</dt><dd><?= e($values['contract_ref']) ?></dd>
        <?php if (!$isW): ?>
          <dt>Art</dt><dd><?= e($type) ?></dd>
          <dt>Zum</dt><dd><?= $values['termination_date'] !== '' ? date_de($values['termination_date']) : 'nächstmöglichen Zeitpunkt' ?></dd>
        <?php endif ?>
        <?php if ($values['reason'] !== ''): ?><dt><?= $isW ? 'Nachricht' : 'Begründung' ?></dt><dd><?= nl2p($values['reason']) ?></dd><?php endif ?>
      </dl>
    </div>
    <div class="actions mt">
      <form action="<?= e($action) ?>/bestaetigen" method="post">
        <?= csrf_field() ?><button class="pill" type="submit"><?= $isW ? 'Widerruf bestätigen' : 'Jetzt kündigen' ?></button>
      </form>
      <a class="pill pill-ghost" href="<?= e($action) ?>">Angaben ändern</a>
    </div>

  <?php else: ?>
    <div class="notice notice-ok"><b><?= $isW ? 'Dein Widerruf ist eingegangen.' : 'Deine Kündigung ist eingegangen.' ?></b></div>
    <div class="panel glass mt">
      <dl class="kv">
        <dt>Eingangsnummer</dt><dd class="mono"><?= e($row['public_id']) ?></dd>
        <dt>Eingegangen am</dt><dd><?= date_de($row['created_at'], true) ?> Uhr</dd>
        <dt>Vertrag</dt><dd><?= e($row['contract_ref']) ?></dd>
        <?php if (!$isW): ?><dt>Zum</dt><dd><?= $row['termination_date'] !== '' ? date_de($row['termination_date']) : 'nächstmöglichen Zeitpunkt' ?></dd><?php endif ?>
      </dl>
    </div>
    <p class="mt"><?= (int)$row['receipt_sent'] === 1
      ? 'Eine Bestätigung mit Datum und Uhrzeit haben wir an <b>' . e($row['email']) . '</b> geschickt. Bitte heb sie auf.'
      : 'Bitte speichere diese Seite oder mach einen Screenshot als Nachweis. Wir melden uns bei <b>' . e($row['email']) . '</b>.' ?></p>
    <p><?= $isW ? 'Wir bearbeiten deinen Widerruf umgehend und erstatten bereits gezahlte Beträge nach den Regeln der Widerrufsbelehrung.' : 'Nach der Bearbeitung bekommst du eine Bestätigung, wann dein Vertrag endet.' ?></p>
  <?php endif ?>
</section>
