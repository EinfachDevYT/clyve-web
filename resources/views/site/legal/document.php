<?php
use App\Services\Legal;
[$short, $title] = Legal::KINDS[$kind];
?>
<section class="legal">
  <p class="kicker mono">Rechtliches</p>
  <h1><?= e($title) ?></h1>
  <?php if (!Legal::enabled()): ?>
    <div class="notice">Vorschau – diese Seite ist noch nicht verlinkt und gilt erst, wenn sie in der Verwaltung freigeschaltet ist.</div>
  <?php endif ?>
  <?= Legal::html($doc['body']) ?>
  <p class="legal-stand mono">Stand: Version <?= (int)$doc['version'] ?> vom <?= date_de($doc['created_at']) ?></p>
  <?php if ($kind === 'withdrawal' && Legal::enabled()): ?>
    <p class="legal-actions"><a class="pill" href="/vertrag-widerrufen">Vertrag widerrufen</a></p>
  <?php endif ?>
</section>
