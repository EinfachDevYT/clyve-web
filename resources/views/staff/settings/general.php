<?php
$toggle = static function (string $key, string $label, string $hint) use ($settings): string {
    return '<label class="toggle"><input type="checkbox" name="' . e($key) . '" value="1"' . ($settings[$key] === '1' ? ' checked' : '') . '>'
        . '<span class="toggle-ui" aria-hidden="true"></span><span><b>' . e($label) . '</b><small>' . e($hint) . '</small></span></label>';
};
?>
<?php App\Core\View::partial('staff/settings/_tabs', ['tabs' => $tabs, 'active' => 'allgemein']) ?>

<form class="stack-lg" action="/verwaltung" method="post">
  <?= csrf_field() ?>
  <section class="panel glass stack" id="wartung">
    <div class="row-between"><h2>Wartungsmodus</h2><?= $settings['maintenance'] === '1' ? '<span class="badge badge-warn">aktiv</span>' : '<span class="badge badge-muted">aus</span>' ?></div>
    <?= $toggle('maintenance', 'Website in Wartung', 'Besucher sehen eine Wartungsseite. Staff-Bereich, Impressum, Datenschutz und die Lizenz-API für Bots laufen weiter.') ?>
    <label class="field<?= invalid('maintenance_title') ?>"><span>Überschrift der Wartungsseite</span>
      <input type="text" name="maintenance_title" maxlength="80" required value="<?= e(old('maintenance_title', $settings['maintenance_title'])) ?>"><?= error_for('maintenance_title') ?></label>
    <div class="grid-2">
      <label class="field<?= invalid('maintenance_message') ?>"><span>Text auf der Wartungsseite</span>
        <textarea name="maintenance_message" rows="3" maxlength="400"><?= e(old('maintenance_message', $settings['maintenance_message'])) ?></textarea><?= error_for('maintenance_message') ?></label>
      <label class="field<?= invalid('maintenance_until') ?>"><span>Voraussichtlich bis <small class="muted">(optional, nur Anzeige)</small></span>
        <input type="datetime-local" name="maintenance_until" value="<?= e(old('maintenance_until', $settings['maintenance_until'])) ?>"><?= error_for('maintenance_until') ?></label>
    </div>
    <?php if ($settings['maintenance'] === '1'): ?>
      <p class="muted small">Selbst ansehen: <a href="<?= e(\App\Services\Maintenance::previewUrl((int)$user['id'])) ?>" target="_blank" rel="noopener noreferrer" class="maint-preview-link">Website im Wartungsmodus öffnen ↗</a> (Link gilt 15 Minuten, danach 8 Stunden in diesem Browser)</p>
    <?php endif ?>
  </section>
  <div class="grid-2 gap-lg align-start">
    <section class="panel glass stack">
      <h2>Aufträge</h2>
      <?= $toggle('requests_open', 'Anfragen annehmen', 'Aus = das Formular wird durch deinen Hinweis ersetzt.') ?>
      <div class="toggle-group">
        <?= $toggle('type_fivem', 'FiveM Scripts', 'Kategorie im Formular') ?>
        <?= $toggle('type_web', 'Websites', 'Kategorie im Formular') ?>
        <?= $toggle('type_bot', 'Discord Bots', 'Kategorie im Formular') ?>
        <?= $toggle('type_other', 'Sonstiges', 'Kategorie im Formular') ?>
      </div>
      <label class="field<?= invalid('requests_closed_message') ?>"><span>Hinweis, wenn Anfragen geschlossen sind</span>
        <textarea name="requests_closed_message" rows="3" maxlength="300"><?= e(old('requests_closed_message', $settings['requests_closed_message'])) ?></textarea><?= error_for('requests_closed_message') ?></label>
    </section>

    <section class="panel glass stack">
      <h2>Bereiche</h2>
      <?= $toggle('registration_open', 'Registrierung', 'Neue Kundenkonten erlauben') ?>
      <?= $toggle('registration_verify', 'E-Mail-Bestätigung', 'Neue Kunden müssen ihre Adresse per Link bestätigen, bevor sie ins Konto kommen' . (\App\Services\Mailer::enabled() ? '' : ' – wirkt erst mit eingerichtetem E-Mail-Versand')) ?>
      <?= $toggle('tickets_enabled', 'Support-Tickets', 'Kunden können neue Tickets erstellen') ?>
      <?= $toggle('shop_enabled', 'Script-Shop', 'Seite /scripts mit deinen Tebex-Produkten') ?>

      <h2 class="mt">Texte auf der Startseite</h2>
      <label class="field<?= invalid('availability_label') ?>"><span>Verfügbarkeit (oben im Hero)</span>
        <input type="text" name="availability_label" maxlength="60" value="<?= e(old('availability_label', $settings['availability_label'])) ?>"><?= error_for('availability_label') ?></label>
      <label class="field<?= invalid('response_time') ?>"><span>Antwortzeit</span>
        <input type="text" name="response_time" maxlength="20" value="<?= e(old('response_time', $settings['response_time'])) ?>"><?= error_for('response_time') ?></label>
      <label class="field<?= invalid('announcement') ?>"><span>Ankündigung (Banner auf allen Seiten, leer = aus)</span>
        <input type="text" name="announcement" maxlength="200" value="<?= e(old('announcement', $settings['announcement'])) ?>" placeholder="z. B. Urlaub bis 20.11. – Antworten dauern etwas länger"><?= error_for('announcement') ?></label>
    </section>
  </div>
  <div class="row-end"><button class="pill" type="submit">Speichern</button></div>
</form>
