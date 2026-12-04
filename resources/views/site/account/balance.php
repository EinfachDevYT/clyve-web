<?php
use App\Services\Balance;
use App\Services\Hosting;
?>
<header class="page-head">
  <div><p class="kicker mono">Kundenbereich</p><h1>Guthaben</h1>
    <p class="meta"><span>Alles bei uns ist prepaid: Mit deinem Guthaben nimmst du Angebote an und verlängerst deine Bots – ohne Guthaben läuft nichts.</span></p></div>
</header>

<div class="grid-2 gap-lg align-start">
  <section class="panel glass stack">
    <h2>Aktuelles Guthaben</h2>
    <p class="balance-amount"><?= money($balance) ?></p>
    <?php if ($offers): ?>
      <ul class="list small">
        <?php foreach ($offers as $o): $need = \App\Services\InvoiceService::grossCents((int)$o['amount_cents']); ?>
          <li><span><a href="/konto/anfragen/<?= (int)$o['request_id'] ?>">Angebot <?= e($o['title'] ?: $o['public_id']) ?></a><small>offen · <?= money($need) ?></small></span>
            <?= $balance >= $need ? '<span class="badge badge-ok">reicht</span>' : '<span class="badge badge-warn">fehlt ' . e(money($need - $balance)) . '</span>' ?></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <?php if ($services): ?>
      <ul class="list small">
        <?php foreach ($services as $s): $need = Balance::renewalPrice($s); ?>
          <li><span><a href="/konto/dienste/<?= (int)$s['id'] ?>#verlaengern"><?= e($s['name']) ?></a><small>läuft bis <?= date_de($s['expires_on']) ?> · Verlängerung <?= money($need) ?> / <?= e(Hosting::termLabel((int)$s['term_months'])) ?></small></span>
            <?= $balance >= $need ? '<span class="badge badge-ok">reicht</span>' : '<span class="badge badge-warn">fehlt ' . e(money($need - $balance)) . '</span>' ?></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  </section>

  <section class="panel glass stack">
    <h2>Aufladen per Überweisung</h2>
    <?php if ($bank['iban'] !== ''): ?>
      <dl class="kv">
        <dt>Empfänger</dt><dd><?= e($bank['owner']) ?></dd>
        <dt>IBAN</dt><dd class="mono"><?= e($bank['iban']) ?></dd>
        <?php if ($bank['bic'] !== ''): ?><dt>BIC</dt><dd class="mono"><?= e($bank['bic']) ?></dd><?php endif ?>
        <?php if ($bank['bank'] !== ''): ?><dt>Bank</dt><dd><?= e($bank['bank']) ?></dd><?php endif ?>
        <dt>Verwendungszweck</dt><dd class="mono"><b><?= e($reference) ?></b></dd>
      </dl>
      <p class="muted small">Überweise einen beliebigen Betrag mit genau diesem Verwendungszweck. Sobald das Geld da ist, buchen wir es dir gut und du bekommst eine E-Mail. Das dauert meist 1–2 Werktage.</p>
    <?php else: ?>
      <p class="muted">Schreib uns kurz über den <a href="/konto/tickets/neu">Support</a>, wie viel du aufladen möchtest – wir schicken dir die Zahlungsdaten.</p>
    <?php endif ?>
    <p class="muted small">Dein Guthaben verfällt nicht und wird nur für unsere Leistungen verwendet. Nicht genutztes Guthaben zahlen wir dir auf Wunsch jederzeit zurück – melde dich dafür einfach beim Support.</p>
  </section>
</div>

<section class="panel glass mt">
  <h2>Verlauf</h2>
  <?php if (!$entries): ?><p class="empty">Noch keine Buchungen.</p><?php else: ?>
    <div class="table-wrap mt-sm">
      <table class="table">
        <thead><tr><th>Datum</th><th>Art</th><th>Details</th><th class="num">Betrag</th></tr></thead>
        <tbody>
          <?php foreach ($entries as $b): ?>
            <tr>
              <td data-label="Datum"><?= date_de($b['created_at'], true) ?></td>
              <td data-label="Art"><?= e(Balance::KINDS[$b['kind']] ?? $b['kind']) ?></td>
              <td data-label="Details"><?= e(trim(($b['service_name'] ? $b['service_name'] . ' – ' : '') . $b['note'])) ?: '–' ?><?php if ($b['invoice_id']): ?> · <a href="/konto/rechnungen/<?= (int)$b['invoice_id'] ?>"><?= e((string)$b['invoice_number']) ?></a><?php endif ?></td>
              <td data-label="Betrag" class="num <?= (int)$b['amount_cents'] > 0 ? 'pos' : 'neg' ?>"><?= ((int)$b['amount_cents'] > 0 ? '+' : '−') . money(abs((int)$b['amount_cents'])) ?></td>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
  <?php endif ?>
</section>
