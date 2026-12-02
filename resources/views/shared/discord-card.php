<?php
/** Discord connection status on the personal settings page (customers and staff). */
$staffArea = APP_CONTEXT === 'staff';
$linked = !empty($user['discord_id']);
?>
<section class="panel glass stack">
  <div class="row-between"><h2>Discord</h2><?= $linked ? '<span class="badge badge-ok">verbunden</span>' : '<span class="badge badge-muted">nicht verbunden</span>' ?></div>
  <?php if ($linked): ?>
    <p class="muted small">Verbunden<?= !$staffArea && $user['discord'] !== '' ? ' als <b class="mono">' . e($user['discord']) . '</b>' : '' ?> seit <?= date_de($user['discord_linked_at'] ?? null, true) ?>.
      <?= $staffArea ? 'Du kannst die Team-Befehle des Bots nutzen.' : 'Du hast auf unserem Discord die Rolle „Kunde“.' ?></p>
    <form action="<?= $staffArea ? '/einstellungen/discord/trennen' : '/konto/einstellungen/discord/trennen' ?>" method="post">
      <?= csrf_field() ?><button class="pill pill-sm pill-ghost" type="submit">Verbindung trennen</button>
    </form>
  <?php else: ?>
    <p class="muted small"><?= $staffArea
        ? 'Schreib auf dem Discord-Server <code>/team verknuepfen</code> und öffne den Link, den dir der Bot zeigt. Danach kannst du Kunden abfragen und auf Tickets antworten.'
        : 'Schreib auf unserem Discord-Server <code>/verknuepfen</code> und öffne den Link, den dir der Bot zeigt. Du bekommst dann automatisch die Kunden-Rolle und Ticket-Benachrichtigungen.' ?></p>
  <?php endif ?>
</section>
