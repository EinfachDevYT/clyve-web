<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <meta name="theme-color" content="#0D0B14">
  <title>Wartung · Clyve.dev</title>
  <link rel="icon" href="/assets/brand/clyve-icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
  <script src="<?= e(asset('/assets/js/main.js')) ?>" defer></script>
</head>
<body class="maint-body">
  <canvas id="petals" aria-hidden="true"></canvas>
  <main class="maint">
    <svg class="branch maint-branch-a" viewBox="0 0 520 420" aria-hidden="true">
      <path d="M-20 40 C 120 70, 220 40, 300 130 S 400 250, 340 360" />
      <path d="M130 0 C 150 80, 110 150, 210 200" class="thin" />
      <path d="M300 130 C 360 110, 420 120, 480 80" class="thin" />
    </svg>
    <svg class="branch maint-branch-b" viewBox="0 0 520 420" aria-hidden="true">
      <path d="M560 400 C 430 360, 360 300, 300 220 S 220 110, 270 10" />
      <path d="M300 220 C 240 240, 180 230, 110 280" class="thin" />
    </svg>
    <div class="maint-card">
      <img class="maint-logo" src="/assets/brand/clyve-logo.svg" alt="Clyve.dev" width="190" height="56">
      <p class="kicker mono">Wartung</p>
      <h1><?= e($title) ?></h1>
      <p class="maint-text"><?= nl2p($message) ?></p>
      <?php if ($until !== ''): ?><p class="maint-until mono"><?= e($until) ?></p><?php endif ?>
      <p class="maint-links"><a href="/impressum">Impressum</a> · <a href="/datenschutz">Datenschutz</a><?php if (\App\Services\Legal::enabled()): ?> · <a href="/agb">AGB</a> · <a href="/vertrag-widerrufen">Vertrag widerrufen</a> · <a href="/vertraege-kuendigen">Verträge hier kündigen</a><?php endif ?></p>
    </div>
    <div class="maint-foot"><?php App\Core\View::partial('shared/signature') ?></div>
  </main>
</body>
</html>
