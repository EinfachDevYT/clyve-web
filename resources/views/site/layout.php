<?php use App\Core\View; ?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ? $pageTitle . ' · Clyve.dev' : 'Clyve.dev – FiveM Scripts, Websites & Discord Bots') ?></title>
  <?php $meta = ($meta ?? []) + ['description' => 'FiveM Scripts, Websites & Discord Bots nach Maß – sauber, performant, aus dem Saarland.']; ?>
  <meta name="description" content="<?= e($meta['description']) ?>">
  <?php if (!empty($meta['noindex'])): ?><meta name="robots" content="noindex, nofollow"><?php endif ?>
  <?php if (!empty($meta['url'])): ?>
  <meta property="og:site_name" content="Clyve.dev">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($meta['description']) ?>">
  <meta property="og:type" content="<?= e($meta['type'] ?? 'website') ?>">
  <meta property="og:url" content="<?= e($meta['url']) ?>">
  <?php endif ?>
  <meta name="theme-color" content="<?= e($meta['theme'] ?? '#0D0B14') ?>">
  <meta name="author" content="EinfachDev · einfachdev.de">
  <link rel="author" href="/humans.txt">
  <link rel="icon" href="/assets/brand/clyve-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
  <script src="<?= e(asset('/assets/js/main.js')) ?>" defer></script>
</head>
<body>
  <?php if (\App\Services\Maintenance::previewing()): ?><div class="maint-banner" role="status">🛠️ Wartungsmodus aktiv – nur du siehst die Website gerade.</div><?php endif ?>
  <canvas id="petals" aria-hidden="true"></canvas>
  <div class="progress" id="progress" aria-hidden="true"></div>

  <header class="nav" data-swap="nav">
    <a class="brand" href="/" aria-label="Clyve.dev Startseite">
      <img src="/assets/brand/clyve-logo.svg" alt="Clyve.dev" class="brand-logo" width="162" height="38">
    </a>
    <nav class="nav-links" id="navLinks">
      <a href="/#leistungen">Leistungen</a>
      <a href="/#ablauf">Ablauf</a>
      <a href="/#faq">FAQ</a>
      <?php if (\App\Services\Settings::on('shop_enabled')): ?><a href="/scripts"<?= View::active('/scripts') ?>>Scripts</a><?php endif ?>
      <?php if ($user): ?>
        <a href="/konto"<?= View::active('/konto') ?>>Mein Konto</a>
        <form action="/logout" method="post" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="link-btn">Abmelden</button>
        </form>
      <?php else: ?>
        <a href="/login"<?= View::active('/login') ?>>Kundenpanel</a>
      <?php endif ?>
      <a class="pill pill-sm" href="/#anfrage">Auftrag anfragen</a>
    </nav>
    <button class="nav-toggle" id="navToggle" aria-label="Menü" aria-expanded="false"><span></span><span></span></button>
  </header>

  <main id="app" data-swap="main">
    <?php if (($announcement = \App\Services\Settings::get('announcement')) !== ''): ?>
      <div class="announcement" role="note"><?= e($announcement) ?></div>
    <?php endif ?>
    <?php if ($flashes): ?>
      <div class="toasts" data-toasts>
        <?php foreach ($flashes as $f): ?>
          <div class="toast toast-<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div>
        <?php endforeach ?>
      </div>
    <?php endif ?>
    <?= $content ?>
  </main>

  <footer class="footer">
    <svg class="branch branch-f" viewBox="0 0 1200 140" preserveAspectRatio="none" aria-hidden="true">
      <path d="M0 110 C 260 60, 420 120, 620 80 S 980 40, 1200 90" />
    </svg>
    <div class="footer-inner footer-grid">
      <div class="footer-brand">
        <a class="brand" href="/" aria-label="Clyve.dev"><img src="/assets/brand/clyve-logo.svg" alt="Clyve.dev" class="brand-logo brand-logo-lg" width="170" height="40"></a>
        <p class="muted">FiveM-Scripts, Websites und Discord-Bots nach Maß – mit Festpreis, Kundenpanel und Support.</p>
        <a class="pill pill-sm" href="/#anfrage">Projekt anfragen</a>
      </div>
      <nav class="footer-col" aria-label="Leistungen">
        <h3>Leistungen</h3>
        <a href="/?typ=fivem#anfrage">FiveM-Scripts</a>
        <a href="/?typ=web#anfrage">Websites</a>
        <a href="/?typ=bot#anfrage">Discord-Bots</a>
        <?php if (\App\Services\Settings::on('shop_enabled')): ?><a href="/scripts">Script-Shop</a><?php endif ?>
      </nav>
      <nav class="footer-col" aria-label="Kunden">
        <h3>Kunden</h3>
        <a href="/login">Kundenpanel</a>
        <a href="/registrieren">Konto erstellen</a>
        <a href="/#ablauf">So läuft ein Auftrag</a>
        <a href="/#faq">Häufige Fragen</a>
      </nav>
      <nav class="footer-col" aria-label="Kontakt &amp; Rechtliches">
        <h3>Kontakt &amp; Recht</h3>
        <?php if (($mail = (string)config('business.email', '')) !== ''): ?><a href="mailto:<?= e($mail) ?>"><?= e($mail) ?></a><?php endif ?>
        <a href="https://discord.com/users/267311011520970752" target="_blank" rel="noopener">Discord</a>
        <a href="https://github.com/EinfachDevYT" target="_blank" rel="noopener">GitHub</a>
        <a href="/impressum">Impressum</a>
        <a href="/datenschutz">Datenschutz</a>
        <?php if (\App\Services\Legal::enabled()): ?>
          <a href="/agb">AGB</a>
          <a href="/widerruf">Widerrufsbelehrung</a>
          <a href="/vertrag-widerrufen">Vertrag widerrufen</a>
          <a class="footer-strong" href="/vertraege-kuendigen">Verträge hier kündigen</a>
        <?php endif ?>
      </nav>
    </div>
    <div class="footer-bar">
      <span class="mono muted">© <?= date('Y') ?> Clyve.dev · Alle Rechte vorbehalten</span>
      <?php App\Core\View::partial('shared/signature') ?>
    </div>
  </footer>
</body>
</html>
