<?php
use App\Services\Legal;
$on = $settings['legal_enabled'] === '1';
?>
<?php App\Core\View::partial('staff/settings/_tabs', ['tabs' => $tabs, 'active' => 'rechtstexte']) ?>

<form class="stack-lg" action="/verwaltung/rechtstexte" method="post" id="legalForm">
  <?= csrf_field() ?>
  <section class="panel glass stack">
    <div class="row-between"><h2>Verbraucherrecht</h2><?= $on ? '<span class="badge badge-ok">live</span>' : '<span class="badge badge-muted">aus</span>' ?></div>
    <label class="toggle<?= invalid('legal_enabled') ?>"><input type="checkbox" name="legal_enabled" value="1"<?= $on ? ' checked' : '' ?>>
      <span class="toggle-ui" aria-hidden="true"></span><span><b>AGB, Widerruf und Kündigungsbutton aktivieren</b>
      <small>Verlinkt AGB und Widerrufsbelehrung im Footer, fragt bei der Annahme eines Angebots die AGB und den sofortigen Beginn ab („Zahlungspflichtig annehmen“), verschickt die Vertragsbestätigung mit beiden Texten als Anhang und schaltet die Widerrufsfunktion frei.</small></span></label>
    <?= error_for('legal_enabled') ?>
    <label class="toggle"><input type="checkbox" name="termination_button" value="1"<?= $settings['termination_button'] === '1' ? ' checked' : '' ?>>
      <span class="toggle-ui" aria-hidden="true"></span><span><b>Kündigungsbutton „Verträge hier kündigen“</b>
      <small>Standardmäßig aus – deine Dienste sind Prepaid und enden ohne Verlängerung von selbst. Hinweis: § 312k BGB verlangt den Button bei laufenden Diensten für Verbraucher; einschalten, falls du auf Nummer sicher gehen willst.</small></span></label>
    <?php if ($mode === 'hobby'): ?>
      <div class="notice">Du bist noch im Modus <b>Hobby</b>. Schalte das hier ein, sobald dein Gewerbe angemeldet ist, und stell gleichzeitig unter „Betreiber“ den Belegmodus um (Kleinunternehmer oder regulär).</div>
    <?php endif ?>
    <?php if ($missing): ?>
      <div class="notice notice-warn">Unter <a href="/verwaltung/betreiber">Betreiber</a> fehlen noch Angaben (<?= e(implode(', ', $missing)) ?>). Sie werden automatisch in die Texte eingesetzt.</div>
    <?php endif ?>
    <p class="muted small">Vorschau (auch wenn ausgeschaltet, nicht verlinkt): <a href="<?= e($siteUrl) ?>/agb" target="_blank" rel="noopener">AGB ↗</a> · <a href="<?= e($siteUrl) ?>/widerruf" target="_blank" rel="noopener">Widerrufsbelehrung ↗</a></p>
  </section>

  <?php foreach ($docs as $kind => $d): [$short, $title] = Legal::KINDS[$kind]; ?>
    <section class="panel glass stack" id="<?= e($kind) ?>">
      <div class="row-between"><h2><?= e($title) ?></h2><span class="badge badge-muted">Version <?= (int)$d['doc']['version'] ?> · <?= date_de($d['doc']['created_at']) ?></span></div>
      <label class="field<?= invalid('body_' . $kind) ?>"><span>Text <small class="muted">(## Überschrift, ### Unterüberschrift, - Liste, 1. nummerierte Liste, **fett**)</small></span>
        <textarea name="body_<?= e($kind) ?>" rows="18" class="mono small" spellcheck="true"><?= e(old('body_' . $kind, $d['doc']['body'])) ?></textarea><?= error_for('body_' . $kind) ?></label>
      <p class="muted small">Platzhalter werden automatisch aus „Betreiber“ gefüllt: <code>{{anbieter}}</code> (Name, Anschrift, E-Mail, Telefon), <code>{{anbieter_kurz}}</code>, <code>{{email}}</code>, <code>{{website}}</code>, <code>{{zahlungsziel}}</code> (Tage), <code>{{karenz}}</code> (Kulanztage Hosting).</p>
      <div class="row-between">
        <details><summary class="small muted">Versionen (<?= count($d['versions']) ?>)</summary>
          <ul class="list small mt-sm">
            <?php foreach ($d['versions'] as $ver): ?><li><span>Version <?= (int)$ver['version'] ?></span><small><?= date_de($ver['created_at'], true) ?><?= $ver['author'] ? ' · ' . e($ver['author']) : ' · mitgeliefert' ?></small></li><?php endforeach ?>
          </ul>
          <p class="muted small">Jede Annahme speichert, welche Version galt. Alte Versionen bleiben deshalb erhalten.</p>
        </details>
        <?php if ($d['custom']): ?>
          <button class="pill pill-sm pill-ghost" type="submit" name="reset" value="<?= e($kind) ?>" formnovalidate>Mitgelieferten Text wiederherstellen</button>
        <?php endif ?>
      </div>
    </section>
  <?php endforeach ?>

  <div class="notice">Die mitgelieferten Texte sind auf deinen Ablauf zugeschnitten (Festpreis-Angebot, Quellcode nur nach Vereinbarung, Bot-Hosting ohne automatische Verlängerung). Sie ersetzen keine Rechtsberatung – lass sie vor dem Start am besten einmal prüfen. Änderungen gelten nur für Angebote, die danach angenommen werden.</div>
  <div class="row-end"><button class="pill" type="submit">Speichern</button></div>
</form>
