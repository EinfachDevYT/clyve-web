<?php
use App\Core\View;
use App\Services\Hosting;
use App\Services\Settings;
$state = Hosting::state($s);
$left = Hosting::daysLeft($s);
$progress = Hosting::termProgress($s);
?>
<header class="page-head">
  <div>
    <p class="kicker mono"><a href="/konto/dienste">Dienste</a> / #<?= (int)$s['id'] ?></p>
    <h1><?= e($s['name']) ?></h1>
    <p class="meta"><?= Hosting::badge($s) ?><?php if ($s['plan_name']): ?> <span><?= e($s['plan_name']) ?></span><?php endif ?></p>
  </div>
  <?php if (Settings::on('tickets_enabled') && $s['status'] !== 'cancelled'): ?>
    <a class="pill pill-sm pill-ghost" href="/konto/tickets/neu">Hilfe anfragen</a>
  <?php endif ?>
</header>

<?php if ($s['status'] === 'suspended'): ?>
  <div class="notice notice-warn"><b>Dieser Dienst ist pausiert</b><?= $s['suspended_by'] === 'auto' ? ', weil die Laufzeit abgelaufen ist. Nach einer Verlängerung läuft er automatisch wieder.' : ($s['suspended_reason'] !== '' ? ': ' . e($s['suspended_reason']) : '.') ?></div>
<?php elseif ($state === 'grace' || $state === 'overdue'): ?>
  <div class="notice notice-warn">Die Laufzeit ist am <?= date_de($s['expires_on']) ?> abgelaufen.<?= $state === 'grace' ? ' Der Dienst läuft noch bis ' . date_de(Hosting::graceUntil($s)) . ' weiter – bitte verlängere rechtzeitig.' : '' ?></div>
<?php elseif ($left !== null && $left <= 14 && $s['status'] === 'active'): ?>
  <div class="notice">Läuft in <?= $left ?> <?= $left === 1 ? 'Tag' : 'Tagen' ?> ab (<?= date_de($s['expires_on']) ?>).</div>
<?php endif ?>

<div class="grid-2 gap-lg align-start">
  <section class="panel glass stack">
    <h2>Laufzeit</h2>
    <dl class="kv">
      <dt>Start</dt><dd><?= date_de($s['starts_on']) ?></dd>
      <dt>Läuft bis</dt><dd><?= $s['expires_on'] ? date_de($s['expires_on']) : 'Unbefristet' ?></dd>
      <?php if ($left !== null && $s['status'] === 'active' && $left >= 0): ?><dt>Restlaufzeit</dt><dd><?= $left ?> <?= $left === 1 ? 'Tag' : 'Tage' ?></dd><?php endif ?>
      <dt>Preis</dt><dd><?= e(Hosting::priceLabel($s)) ?></dd>
    </dl>
    <?php if ($progress !== null && $s['status'] === 'active'): ?>
      <div class="progress-bar" title="<?= $progress ?> % der Laufzeit"><span data-progress="<?= $progress ?>"></span></div>
    <?php endif ?>
  </section>

  <section class="panel glass stack">
    <h2>Lizenz</h2>
    <dl class="kv">
      <dt>Schlüssel</dt><dd class="mono"><?= e($s['license_hint'] ?: '–') ?></dd>
      <dt>Zuletzt online</dt><dd><?= $s['last_check_at'] ? date_de($s['last_check_at'], true) : 'noch nicht' ?></dd>
    </dl>
    <p class="muted small">Den vollständigen Schlüssel hast du bei der Einrichtung erhalten. Brauchst du einen neuen, melde dich über den Support.</p>
  </section>
</div>

<?php if ($s['status'] !== 'cancelled' && (int)$s['term_months'] > 0 && (int)$s['price_cents'] > 0): ?>
  <section class="panel glass stack mt" id="verlaengern">
    <div class="row-between"><h2>Verlängern</h2><span class="badge badge-muted">Guthaben: <?= money($balance) ?></span></div>
    <p class="muted small">Dein Dienst läuft nur, solange er bezahlt ist: Verlängern kannst du jederzeit selbst mit deinem Guthaben – ohne Guthaben keine Verlängerung, der Dienst läuft dann einfach aus. Es gibt keine automatische Verlängerung.</p>
    <dl class="kv">
      <dt>Verlängerung</dt><dd><b><?= money($price) ?></b> für <?= e(Hosting::termLabel((int)$s['term_months'])) ?><br><small class="muted"><?= e(\App\Services\InvoiceService::priceNote()) ?></small></dd>
      <dt>Neues Ende</dt><dd><?= date_de(Hosting::addMonths(new DateTimeImmutable($s['expires_on'] && $s['expires_on'] >= date('Y-m-d') ? $s['expires_on'] : 'today'), (int)$s['term_months'])->format('Y-m-d')) ?></dd>
    </dl>
    <?php if ($blocker): ?>
      <div class="notice notice-warn"><?= e($blocker) ?><?php if (str_contains($blocker, 'Guthaben')): ?> <a href="/konto/guthaben">Guthaben aufladen</a><?php endif ?></div>
    <?php else: ?>
      <form class="stack" action="/konto/dienste/<?= (int)$s['id'] ?>/verlaengern" method="post" data-confirm="<?= e(money($price)) ?> vom Guthaben abbuchen und verlängern?">
        <?= csrf_field() ?>
        <?php if (\App\Services\Legal::enabled()): ?>
          <label class="consent<?= invalid('terms') ?>"><input type="checkbox" name="terms" value="1" required><span>Ich habe die <a href="/agb" target="_blank" rel="noopener">AGB</a> gelesen und akzeptiere sie. Die <a href="/widerruf" target="_blank" rel="noopener">Widerrufsbelehrung</a> habe ich zur Kenntnis genommen. <i>*</i></span></label>
          <label class="consent<?= invalid('early_start') ?>"><input type="checkbox" name="early_start" value="1" required><span>Ich verlange ausdrücklich, dass die Verlängerung sofort gilt und der Dienst ohne Unterbrechung weiterläuft. Mir ist bekannt, dass ich bei einem Widerruf Wertersatz für die bis dahin genutzte Zeit schulde. <i>*</i></span></label>
        <?php endif ?>
        <div class="row-end"><button class="pill" type="submit">Zahlungspflichtig verlängern (<?= e(money($price)) ?> vom Guthaben)</button></div>
      </form>
    <?php endif ?>
  </section>
<?php endif ?>

<?php if (\App\Services\Legal::enabled() && \App\Services\Settings::on('termination_button') && $s['status'] !== 'cancelled'): ?>
  <p class="muted small mt">Du möchtest den Dienst beenden? <a href="/vertraege-kuendigen?vertrag=<?= e(urlencode('Dienst #' . (int)$s['id'] . ' ' . $s['name'])) ?>">Vertrag hier kündigen</a></p>
<?php endif ?>

<?php if ($events): ?>
  <section class="panel glass mt">
    <h2>Verlauf</h2>
    <ul class="timeline mt-sm">
      <?php foreach ($events as $ev): ?>
        <li><span class="muted small"><?= date_de($ev['created_at'], true) ?></span><span><?= e($ev['detail']) ?></span></li>
      <?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
