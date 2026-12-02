<?php
/** @var array|null $link @var string $token @var string $base */
$staffArea = APP_CONTEXT === 'staff';
?>
<header class="page-head">
  <div><p class="kicker mono"><?= $staffArea ? 'Persönlich' : 'Kundenbereich' ?></p><h1>Discord verbinden</h1></div>
</header>

<?php if (!$link): ?>
  <section class="panel glass stack">
    <h2>Link abgelaufen</h2>
    <p class="muted">Dieser Link ist ungültig, abgelaufen oder wurde schon benutzt. Schreib im Discord <code>/<?= $staffArea ? 'team verknuepfen' : 'verknuepfen' ?></code>, um einen neuen zu bekommen.</p>
    <div><a class="pill pill-sm pill-ghost" href="<?= e($base) ?>">Zu den Einstellungen</a></div>
  </section>
<?php else: ?>
  <form class="panel glass stack" method="post" action="<?= $staffArea ? '/discord/' : '/konto/discord/' ?><?= e($token) ?>">
    <?= csrf_field() ?>
    <h2>Mit <span class="mono"><?= e($link['discord_name'] ?: $link['discord_id']) ?></span> verbinden?</h2>
    <p>Du bist als <b><?= e($user['name']) ?></b> (<?= e($user['email']) ?>) angemeldet.</p>
    <?php if ($staffArea): ?>
      <p class="muted small">Danach kannst du im Discord Kunden abfragen, auf Tickets antworten und Schnellaktionen wie Passwort-Links auslösen – mit genau den Rechten deines Team-Kontos. Jede Aktion landet im Audit-Log.</p>
    <?php else: ?>
      <p class="muted small">Danach bekommst du auf unserem Discord automatisch die Rolle <b>Kunde</b>, siehst mit <code>/konto</code> eine Übersicht deiner Tickets, Dienste und Rechnungen und erhältst eine Nachricht, wenn wir auf dein Ticket antworten. Deine Adresse und E-Mail-Adresse bleiben privat.</p>
    <?php endif ?>
    <div class="notice notice-warn small">Nur bestätigen, wenn <b>du selbst</b> gerade im Discord <code>/<?= $staffArea ? 'team verknuepfen' : 'verknuepfen' ?></code> benutzt hast. Hat dir jemand diesen Link geschickt? Dann brich ab.</div>
    <div class="row-gap">
      <button class="pill" type="submit">Verbinden</button>
      <a class="pill pill-ghost" href="<?= e($base) ?>">Abbrechen</a>
    </div>
  </form>
<?php endif ?>
