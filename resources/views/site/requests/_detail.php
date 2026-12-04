<?php
use App\Core\View;
use App\Services\RequestService;
use App\Services\Notifier;
use App\Services\InvoiceService;
use App\Services\Legal;
$closed = in_array($request['status'], ['done', 'declined', 'cancelled'], true);
?>
<header class="page-head">
  <div>
    <p class="kicker mono"><?= $inAccount ? '<a href="/konto/anfragen">Anfragen</a> / ' : 'Anfrage / ' ?><?= e($request['public_id']) ?></p>
    <h1><?= e($request['title'] ?: Notifier::TYPES[$request['type']]) ?></h1>
    <p class="meta"><?= View::badge($request['status']) ?> <span><?= e(Notifier::TYPES[$request['type']]) ?></span> <span>seit <?= date_de($request['created_at']) ?></span></p>
    <?php if (in_array($request['status'], ['in_progress', 'delivered', 'done'], true)): ?>
      <div class="progress-bar" role="progressbar" aria-valuenow="<?= (int)$request['progress'] ?>" aria-valuemin="0" aria-valuemax="100" title="<?= (int)$request['progress'] ?> %"><span data-progress="<?= (int)$request['progress'] ?>"></span></div>
    <?php endif ?>
  </div>
</header>

<div class="request-layout">
  <div class="stack-lg">
    <?php if ($offer): ?>
      <section class="offer-card">
        <p class="kicker mono">Dein Angebot</p>
        <?php $paid = (int)$offer['amount_cents'] > 0; $legal = Legal::enabled(); ?>
        <div class="offer-price"><?= e(RequestService::priceLabel((int)$offer['amount_cents'])) ?></div>
        <?php if ($paid): $block = \App\Services\Balance::projectBlocker($request, $offer); ?>
          <div class="offer-note"><?= e(InvoiceService::priceNote()) ?> · Bezahlt wird mit deinem Guthaben: Beim Annehmen wird der Preis sofort abgebucht.<?php if ($request['customer_id']): ?> Dein Guthaben: <b><?= money(\App\Services\Balance::of((int)$request['customer_id'])) ?></b><?php endif ?></div>
        <?php else: $block = null; endif ?>
        <?php if ($offer['delivery'] !== ''): ?><div class="offer-meta">Lieferzeit: <?= e($offer['delivery']) ?></div><?php endif ?>
        <div class="offer-text"><?= nl2p($offer['description']) ?></div>
        <?php if ($block): ?><div class="notice notice-warn mt-sm"><?= e($block) ?></div><?php endif ?>
        <form id="offerAccept" action="<?= e($base) ?>/angebot" method="post" data-confirm="<?= $paid ? 'Angebot jetzt zahlungspflichtig annehmen?' : 'Angebot verbindlich annehmen?' ?>">
          <?= csrf_field() ?><input type="hidden" name="decision" value="accept">
          <?php if ($legal): ?>
            <div class="offer-legal">
              <label class="consent<?= invalid('terms') ?>"><input type="checkbox" name="terms" value="1" required>
                <span>Ich habe die <a href="/agb" target="_blank" rel="noopener">AGB</a> gelesen und akzeptiere sie. Die <a href="/widerruf" target="_blank" rel="noopener">Widerrufsbelehrung</a> habe ich zur Kenntnis genommen. <i>*</i></span></label>
              <?php if ($paid): ?>
                <label class="consent"><input type="checkbox" name="early_start" value="1">
                  <span><b>Sofort loslegen (freiwillig):</b> Ich verlange ausdrücklich, dass ihr schon vor Ablauf der 14-tägigen Widerrufsfrist mit der Arbeit beginnt. Mir ist bekannt, dass ich bei einem Widerruf Wertersatz für bereits erbrachte Leistungen schulde und mein Widerrufsrecht bei vollständiger Vertragserfüllung verliere. Ohne Häkchen beginnen wir nach Ablauf der Widerrufsfrist.</span></label>
              <?php endif ?>
            </div>
          <?php endif ?>
        </form>
        <div class="actions mt-sm">
          <?php if ($block): ?>
            <?php if ($request['customer_id']): ?><a class="pill" href="/konto/guthaben">Guthaben aufladen</a><?php else: ?><a class="pill" href="/registrieren">Konto erstellen</a><a class="pill pill-ghost" href="/login">Anmelden</a><?php endif ?>
          <?php else: ?>
            <button class="pill" type="submit" form="offerAccept"><?= $paid ? 'Zahlungspflichtig annehmen (' . e(RequestService::priceLabel((int)$offer['amount_cents'])) . ' vom Guthaben)' : 'Kostenlos annehmen' ?></button>
          <?php endif ?>
          <form action="<?= e($base) ?>/angebot" method="post" data-confirm="Angebot ablehnen? Du kannst danach weiter schreiben.">
            <?= csrf_field() ?><input type="hidden" name="decision" value="decline">
            <button class="pill pill-ghost" type="submit">Ablehnen</button>
          </form>
        </div>
      </section>
    <?php endif ?>

    <section>
      <h2 class="sr-only">Verlauf</h2>
      <?php if (!$messages): ?>
        <div class="panel glass"><p class="empty">Noch keine Nachrichten. Ich melde mich in der Regel innerhalb von <?= e(\App\Services\Settings::get('response_time')) ?>.</p></div>
      <?php else: ?>
        <?php View::partial('shared/thread', ['messages' => $messages, 'viewer' => 'customer']) ?>
      <?php endif ?>
    </section>

    <?php if ($request['status'] !== 'cancelled'): ?>
      <form class="panel glass stack reply" action="<?= e($base) ?>/antwort" method="post">
        <?= csrf_field() ?>
        <label class="field<?= invalid('body') ?>"><span>Nachricht schreiben</span>
          <textarea name="body" rows="4" maxlength="5000" required placeholder="Fragen, Änderungswünsche, Links …"><?= e(old('body')) ?></textarea><?= error_for('body') ?></label>
        <div class="row-end"><button class="pill" type="submit">Senden</button></div>
      </form>
    <?php endif ?>
  </div>

  <aside>
    <section class="panel glass">
      <h2>Deine Angaben</h2>
      <dl class="kv mt-sm">
        <?php foreach ($details as $label => $value): ?><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd><?php endforeach ?>
        <?php if ($request['budget']): ?><dt>Budget</dt><dd><?= e($request['budget']) ?></dd><?php endif ?>
        <?php if ($request['deadline']): ?><dt>Termin</dt><dd><?= date_de($request['deadline']) ?></dd><?php endif ?>
        <?php if ($request['contact_email']): ?><dt>E-Mail</dt><dd><?= e($request['contact_email']) ?></dd><?php endif ?>
        <?php if ($request['discord']): ?><dt>Discord</dt><dd><?= e($request['discord']) ?></dd><?php endif ?>
      </dl>
      <details class="mt-sm"><summary class="small muted">Ursprüngliche Beschreibung</summary><div class="prose small"><?= nl2p($request['message']) ?></div></details>
    </section>

    <?php if ($accepted): ?>
      <section class="panel glass">
        <h2>Vereinbart</h2>
        <dl class="kv mt-sm">
          <dt>Preis</dt><dd><b><?= e(RequestService::priceLabel((int)$accepted['amount_cents'])) ?></b><?php if ((int)$accepted['amount_cents'] > 0): ?><br><small class="muted"><?= e(InvoiceService::priceNote()) ?></small><?php endif ?></dd>
          <?php if ($accepted['delivery'] !== ''): ?><dt>Lieferzeit</dt><dd><?= e($accepted['delivery']) ?></dd><?php endif ?>
          <?php if ($accepted['responded_at']): ?><dt>Angenommen</dt><dd><?= date_de($accepted['responded_at'], true) ?></dd><?php endif ?>
          <?php if ((int)$accepted['amount_cents'] > 0):
            $live = array_values(array_filter($invoices, static fn($i) => $i['status'] !== 'cancelled'));
            $doc = $live[0] ?? null; ?>
            <dt>Zahlung</dt><dd><?php if ($doc && $doc['status'] === 'paid'): ?>bezahlt ✓ – <a href="/konto/rechnungen/<?= (int)$doc['id'] ?>"><?= e(InvoiceService::docLabel()) ?> <?= e($doc['number']) ?></a><?php elseif ($doc): ?><b>offen</b> – <a href="/konto/rechnungen/<?= (int)$doc['id'] ?>"><?= e(InvoiceService::docLabel()) ?> <?= e($doc['number']) ?> ansehen</a><?php else: ?>vom Guthaben abgebucht<?php endif ?></dd>
          <?php endif ?>
          <?php if ($consent = Legal::consentFor((int)$accepted['id'])): ?>
            <dt>AGB</dt><dd>Version <?= (int)$consent['terms_version'] ?></dd>
            <?php if ((int)$accepted['amount_cents'] > 0): ?>
              <dt>Widerrufsfrist</dt><dd>bis <?= date_de($consent['withdrawal_until']) ?><br><small class="muted"><?= $consent['early_start'] ? 'Du hast den sofortigen Beginn verlangt.' : 'Wir starten nach Ablauf der Frist.' ?></small></dd>
            <?php endif ?>
          <?php endif ?>
        </dl>
        <?php if (!empty($consent) && (int)$accepted['amount_cents'] > 0 && Legal::enabled() && Legal::withdrawalOpen($consent)): ?>
          <p class="mt-sm small"><a href="/vertrag-widerrufen?vertrag=<?= e(urlencode('Anfrage ' . $request['public_id'])) ?>">Vertrag widerrufen</a></p>
        <?php endif ?>
      </section>
    <?php endif ?>

    <?php if ($invoices): ?>
      <section class="panel glass">
        <h2>Belege</h2>
        <ul class="list">
          <?php foreach ($invoices as $i): ?>
            <li><a href="/konto/rechnungen/<?= (int)$i['id'] ?>"><b class="mono"><?= e($i['number']) ?></b><small><?= money((int)$i['total_cents']) ?></small></a><?= View::badge($i['status']) ?></li>
          <?php endforeach ?>
        </ul>
      </section>
    <?php elseif (!$request['customer_id'] && in_array($request['status'], ['accepted', 'in_progress', 'delivered', 'done'], true)): ?>
      <section class="panel glass">
        <h2>Belege &amp; Überblick</h2>
        <p class="muted small">Mit einem kostenlosen Kundenkonto (gleiche E-Mail) siehst du alle Anfragen und Belege an einem Ort.</p>
        <?php if (\App\Services\Settings::on('registration_open')): ?><a class="pill pill-sm" href="/registrieren">Konto erstellen</a><?php endif ?>
      </section>
    <?php endif ?>

    <?php if (!$inAccount): ?>
      <p class="muted small">🔒 Das ist dein privater Link zu dieser Anfrage. Gib ihn nicht weiter.</p>
    <?php endif ?>
  </aside>
</div>
