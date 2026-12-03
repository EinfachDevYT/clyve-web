<?php
use App\Services\Legal;
?>
<header class="page-head">
  <div><p class="kicker mono">Verträge</p><h1>Widerrufe &amp; Kündigungen</h1>
    <p class="meta"><span>Eingänge über „Vertrag widerrufen“ und „Verträge hier kündigen“. Der Kunde hat automatisch eine Eingangsbestätigung bekommen.</span></p></div>
</header>
<nav class="settings-tabs" aria-label="Status">
  <a href="/erklaerungen"<?= $status === 'open' ? ' aria-current="page"' : '' ?>>Offen</a>
  <a href="/erklaerungen?status=done"<?= $status === 'done' ? ' aria-current="page"' : '' ?>>Erledigt</a>
</nav>

<?php if (!$rows): ?>
  <div class="panel glass"><p class="empty"><?= $status === 'open' ? 'Nichts offen. 🎉' : 'Noch nichts erledigt.' ?></p></div>
<?php endif ?>

<div class="stack-lg">
  <?php foreach ($rows as $d): $isW = $d['kind'] === 'withdrawal'; ?>
    <section class="panel glass stack">
      <div class="row-between">
        <h2><?= $isW ? 'Widerruf' : 'Kündigung' ?> <span class="mono muted"><?= e($d['public_id']) ?></span></h2>
        <span class="badge <?= $isW ? 'badge-warn' : 'badge-info' ?>"><?= date_de($d['created_at'], true) ?></span>
      </div>
      <dl class="kv">
        <dt>Name</dt><dd><?= e($d['name']) ?></dd>
        <dt>E-Mail</dt><dd><a href="mailto:<?= e($d['email']) ?>"><?= e($d['email']) ?></a></dd>
        <dt>Vertrag (Angabe)</dt><dd><?= e($d['contract_ref']) ?></dd>
        <dt>Zugeordnet</dt><dd>
          <?php if ($d['request_id']): ?><a href="/anfragen/<?= (int)$d['request_id'] ?>">Anfrage <?= e($d['request_public_id']) ?></a><?php endif ?>
          <?php if ($d['service_id']): ?><a href="/hosting/<?= (int)$d['service_id'] ?>">Dienst #<?= (int)$d['service_id'] ?> <?= e((string)$d['service_name']) ?></a><?php endif ?>
          <?php if (!$d['request_id'] && !$d['service_id']): ?><span class="muted">nicht automatisch – bitte anhand von Name/E-Mail prüfen</span><?php endif ?>
          <?php if ($d['customer_id']): ?> · <a href="/kunden/<?= (int)$d['customer_id'] ?>">Kunde</a><?php endif ?></dd>
        <?php if (!$isW): ?>
          <dt>Art</dt><dd><?= e(Legal::TERMINATION_TYPES[$d['termination_type']] ?? '–') ?></dd>
          <dt>Zum</dt><dd><?= $d['termination_date'] !== '' ? date_de($d['termination_date']) : 'nächstmöglichen Zeitpunkt' ?></dd>
        <?php endif ?>
        <?php if ($d['reason'] !== ''): ?><dt><?= $isW ? 'Nachricht' : 'Begründung' ?></dt><dd><?= nl2p($d['reason']) ?></dd><?php endif ?>
        <dt>Eingangsbestätigung</dt><dd><?= (int)$d['receipt_sent'] ? 'per E-Mail verschickt' : '<b>nicht verschickt</b> (E-Mail-Versand aus?) – bitte selbst bestätigen' ?></dd>
        <?php if ($d['handled_at']): ?><dt>Erledigt</dt><dd><?= date_de($d['handled_at'], true) ?><?= $d['handler'] ? ' von ' . e($d['handler']) : '' ?></dd><?php endif ?>
      </dl>
      <p class="muted small"><?= $isW
        ? 'To-do: Auftrag stoppen bzw. stornieren, bereits gezahlte Beträge innerhalb von 14 Tagen erstatten (bei sofortigem Beginn abzüglich Wertersatz), Beleg stornieren.'
        : 'To-do: Vertragsende prüfen (befristet = Ende der Laufzeit, unbefristet = 1 Monat zum Monatsende, außerordentlich = Grund prüfen), Dienst unter Hosting kündigen und dem Kunden das Enddatum bestätigen.' ?></p>
      <form class="stack" action="/erklaerungen/<?= (int)$d['id'] ?>" method="post">
        <?= csrf_field() ?>
        <label class="field"><span>Interne Notiz</span><textarea name="note" rows="2" maxlength="1000"><?= e($d['note']) ?></textarea></label>
        <div class="row-end">
          <?php if ($d['status'] === 'open'): ?>
            <button class="pill pill-sm pill-ghost" type="submit">Notiz speichern</button>
            <button class="pill pill-sm" type="submit" name="done" value="1">Erledigt</button>
          <?php else: ?>
            <button class="pill pill-sm pill-ghost" type="submit">Wieder öffnen</button>
          <?php endif ?>
        </div>
      </form>
    </section>
  <?php endforeach ?>
</div>
