<?php use App\Core\View; ?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="author" content="EinfachDev · einfachdev.de">
  <title><?= e($pageTitle ? $pageTitle . ' · Staff' : 'Staff · Clyve.dev') ?></title>
  <link rel="icon" href="/assets/brand/clyve-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
  <script src="<?= e(asset('/assets/js/main.js')) ?>" defer></script>
</head>
<body class="is-staff">
  <div class="progress" id="progress" aria-hidden="true"></div>
  <?php if (!$user): ?>
    <main id="app" data-swap="main"><?= $content ?></main>
  <?php else: ?>
  <div class="staff">
    <aside class="staff-side" data-swap="nav">
      <a class="brand" href="/" aria-label="Dashboard"><img src="/assets/brand/clyve-mark.svg" alt="" class="brand-mark" width="30" height="30"><img src="/assets/brand/clyve-logo.svg" alt="Clyve.dev" class="brand-logo" width="112" height="26"><small class="mono">staff</small></a>
      <nav class="staff-nav">
        <a href="/"<?= View::active('/') ?>>Dashboard</a>
        <a href="/anfragen"<?= View::active('/anfragen') ?>>Anfragen</a>
        <a href="/tickets"<?= View::active('/tickets') ?>>Tickets</a>
        <a href="/kunden"<?= View::active('/kunden') ?>>Kunden</a>
        <a href="/rechnungen"<?= View::active('/rechnungen') ?>>Rechnungen</a>
        <a href="/hosting"<?= View::active('/hosting') ?>>Hosting</a>
        <a href="/scripts"<?= View::active('/scripts') ?>>Scripts</a>
        <a href="/devlog"<?= View::active('/devlog') ?>>Devlog</a>
        <?php if (\App\Services\Legal::enabled() || ($openDecl = \App\Services\Legal::openDeclarations()) > 0): $openDecl ??= \App\Services\Legal::openDeclarations(); ?>
          <a href="/erklaerungen"<?= View::active('/erklaerungen') ?>>Widerrufe &amp; Kündigungen<?= $openDecl ? ' <span class="badge badge-warn">' . $openDecl . '</span>' : '' ?></a>
        <?php endif ?>
        <?php if ($user['role'] === 'admin'): ?>
          <span class="nav-label mono">Verwaltung</span>
          <a href="/verwaltung"<?= View::active('/verwaltung') ?>>Website &amp; System</a>
          <a href="/mitarbeiter"<?= View::active('/mitarbeiter') ?>>Mitarbeiter</a>
          <a href="/kundenansicht" target="_blank" rel="noopener noreferrer" title="Kundenpanel als fiktiver Vorschau-Kunde öffnen – nur lesen">👁 Kundenansicht</a>
        <?php endif ?>
        <span class="nav-label mono">Persönlich</span>
        <a href="/einstellungen"<?= View::active('/einstellungen') ?>>Einstellungen</a>
      </nav>
      <?php View::partial('shared/signature', ['compact' => true]) ?>
      <div class="staff-me">
        <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
        <a class="staff-me-link" href="/einstellungen" title="Einstellungen"><b><?= e($user['name']) ?></b><small><?= $user['role'] === 'admin' ? 'Admin' : 'Mitarbeiter' ?></small></a>
        <form action="/logout" method="post"><?= csrf_field() ?><button class="icon-btn" type="submit" aria-label="Abmelden" title="Abmelden">⏻</button></form>
      </div>
    </aside>
    <main id="app" class="staff-main" data-swap="main">
      <?php if (\App\Services\Maintenance::active()): ?><div class="notice notice-warn maint-staff">🛠️ <b>Wartungsmodus ist an</b> – Besucher sehen nur die Wartungsseite.<?php if (($user['role'] ?? '') === 'admin'): ?> <a href="/verwaltung#wartung">Ausschalten</a><?php endif ?></div><?php endif ?>
      <?php if ($flashes): ?>
        <div class="toasts" data-toasts>
          <?php foreach ($flashes as $f): ?><div class="toast toast-<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div><?php endforeach ?>
        </div>
      <?php endif ?>
      <?= $content ?>
    </main>
  </div>
  <?php endif ?>
</body>
</html>
