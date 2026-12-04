<?php
use App\Services\Tebex;
$shop = \App\Services\Settings::on('shop_enabled');
$check = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
?>
<section id="start" class="hero" data-title="">
  <svg class="branch branch-l" viewBox="0 0 520 420" aria-hidden="true">
    <path d="M-20 30 C 120 60, 210 40, 300 120 S 420 230, 360 330" />
    <path d="M120 -10 C 140 80, 100 140, 200 190" class="thin" />
    <path d="M300 120 C 360 100, 420 110, 470 70" class="thin" />
  </svg>
  <svg class="branch branch-r" viewBox="0 0 520 420" aria-hidden="true">
    <path d="M540 380 C 420 350, 360 300, 300 220 S 220 120, 260 20" />
    <path d="M300 220 C 240 240, 180 230, 120 270" class="thin" />
  </svg>

  <div class="hero-inner">
    <p class="eyebrow mono"><span class="dot<?= $openTypes ? '' : ' dot-off' ?>"></span> <?= e($settings['availability_label']) ?></p>
    <h1>
      Dein Projekt.<br />
      <span class="grad">Einfach</span> umgesetzt.
    </h1>
    <p class="lead">
      <b>FiveM-Scripts</b>, <b>Websites</b> und <b>Discord-Bots</b> nach Maß – mit Festpreis vor dem Start,
      Fortschritt live im Kundenpanel und Support nach dem Release.
    </p>
    <div class="hero-cta">
      <a class="pill" href="#anfrage">Kostenloses Angebot anfragen</a>
      <?php if ($shop): ?>
        <a class="pill pill-ghost" href="/scripts">Fertige Scripts ansehen</a>
      <?php else: ?>
        <a class="pill pill-ghost" href="#leistungen">Leistungen ansehen</a>
      <?php endif ?>
    </div>
    <ul class="trust-row">
      <li><?= $check ?>Festpreis vor Start</li>
      <li><?= $check ?>Antwort in <?= e($settings['response_time']) ?></li>
      <li><?= $check ?>Doku &amp; Einrichtung</li>
      <li><?= $check ?>Support nach Release</li>
    </ul>
  </div>
</section>

<section id="leistungen" class="section" data-title="Leistungen">
  <header class="section-head">
    <p class="kicker mono">Leistungen</p>
    <h2>Was ich für dich baue</h2>
    <p class="sub">Von der kleinen Anpassung bis zum kompletten System – individuell für dein Projekt.</p>
  </header>

  <div class="cards">
    <article class="card reveal" data-service="fivem">
      <div class="card-icon">🚗</div>
      <h3>FiveM-Scripts</h3>
      <p>Jobs, Systeme und NUI-Oberflächen für deinen Roleplay-Server – performant und leicht anpassbar.</p>
      <ul class="ticks">
        <li>ESX, QBCore &amp; Qbox</li>
        <li>Optimiert auf 0.00 ms im Leerlauf</li>
        <li>Übersichtliche Config &amp; Übersetzungen</li>
      </ul>
      <p class="card-fit"><b>Ideal für</b> Server, die sich von der Masse abheben wollen.</p>
      <a class="card-link" href="#anfrage" data-pick="fivem">Script anfragen →</a>
    </article>

    <article class="card reveal" data-service="web">
      <div class="card-icon">🌐</div>
      <h3>Websites</h3>
      <p>Landingpages, Portale und Dashboards mit Login, Tickets und mehr – schnell, sicher und auf jedem Gerät.</p>
      <ul class="ticks">
        <li>Responsive &amp; schnell</li>
        <li>Login, Kundenbereich &amp; Admin</li>
        <li>Einrichtung &amp; Hosting auf Wunsch</li>
      </ul>
      <p class="card-fit"><b>Ideal für</b> Communities, Projekte und kleine Unternehmen.</p>
      <a class="card-link" href="#anfrage" data-pick="web">Website anfragen →</a>
    </article>

    <article class="card reveal" data-service="bot">
      <div class="card-icon">🤖</div>
      <h3>Discord-Bots</h3>
      <p>Tickets, Bewerbungen, Verify, Willkommen und Rollen – genau auf deinen Server zugeschnitten.</p>
      <ul class="ticks">
        <li>Slash-Commands &amp; Buttons</li>
        <li>Datenbank-Anbindung</li>
        <li>24/7-Hosting inklusive möglich</li>
      </ul>
      <p class="card-fit"><b>Ideal für</b> Discord-Server, die Arbeit automatisieren wollen.</p>
      <a class="card-link" href="#anfrage" data-pick="bot">Bot anfragen →</a>
    </article>
  </div>
</section>

<section id="vorteile" class="section section-tight" data-title="Warum Clyve.dev">
  <header class="section-head">
    <p class="kicker mono">Warum Clyve.dev</p>
    <h2>Worauf du dich verlassen kannst</h2>
  </header>
  <div class="benefits">
    <article class="benefit reveal">
      <span class="benefit-icon" aria-hidden="true">💶</span>
      <h3>Festpreis statt Überraschungen</h3>
      <p>Du bekommst vor dem Start ein klares Angebot zum Festpreis. Bezahlt wird prepaid mit deinem Guthaben – keine Rechnung, die hinterherläuft.</p>
    </article>
    <article class="benefit reveal">
      <span class="benefit-icon" aria-hidden="true">📈</span>
      <h3>Immer wissen, wo dein Projekt steht</h3>
      <p>Status, Fortschritt in Prozent, Nachrichten und Angebote siehst du jederzeit in deinem Kundenpanel.</p>
    </article>
    <article class="benefit reveal">
      <span class="benefit-icon" aria-hidden="true">🧩</span>
      <h3>Sauber gebaut &amp; dokumentiert</h3>
      <p>Strukturierter Code, übersichtliche Config und eine kurze Doku zur Einrichtung. Den Quellcode gibt es auf Wunsch gegen Aufpreis.</p>
    </article>
    <article class="benefit reveal">
      <span class="benefit-icon" aria-hidden="true">🛟</span>
      <h3>Support, auch nach dem Release</h3>
      <p>Fehler in meinem Code behebe ich kostenlos. Für Fragen gibt es Tickets direkt im Kundenpanel.</p>
    </article>
  </div>
</section>

<section id="ablauf" class="section" data-title="Ablauf">
  <header class="section-head">
    <p class="kicker mono">Ablauf</p>
    <h2>In vier Schritten zum Release</h2>
  </header>

  <ol class="steps">
    <li class="step reveal">
      <span class="step-n mono">01</span>
      <h3>Anfrage</h3>
      <p>Du beschreibst dein Projekt über das Formular – kostenlos und unverbindlich.</p>
    </li>
    <li class="step reveal">
      <span class="step-n mono">02</span>
      <h3>Angebot</h3>
      <p>Ich melde mich mit Rückfragen, Zeitrahmen und einem fairen Festpreis.</p>
    </li>
    <li class="step reveal">
      <span class="step-n mono">03</span>
      <h3>Entwicklung</h3>
      <p>Du verfolgst den Fortschritt live und bekommst Zwischenstände zum Testen.</p>
    </li>
    <li class="step reveal">
      <span class="step-n mono">04</span>
      <h3>Übergabe</h3>
      <p>Fertiges Projekt inkl. Einrichtung, Doku, Beleg und Support nach dem Release.</p>
    </li>
  </ol>
</section>

<section id="kundenpanel" class="section section-tight" data-title="Kundenpanel">
  <div class="panel-showcase">
    <div class="panel-copy">
      <p class="kicker mono">Kundenpanel</p>
      <h2>Alles zu deinem Auftrag an einem Ort</h2>
      <p class="sub">Nach deiner Anfrage hast du jederzeit den Überblick – ohne Nachrichten in fünf verschiedenen Chats.</p>
      <ul class="panel-list">
        <li><?= $check ?><span><b>Anfragen &amp; Angebote</b> – Verlauf, Rückfragen und Angebot mit einem Klick annehmen</span></li>
        <li><?= $check ?><span><b>Fortschritt live</b> – Status und Prozent, sobald es losgeht</span></li>
        <li><?= $check ?><span><b>Support-Tickets</b> – direkter Draht, auch nach dem Release</span></li>
        <li><?= $check ?><span><b>Rechnungen als PDF</b> – jederzeit abrufbar</span></li>
        <li><?= $check ?><span><b>Gehostete Bots</b> – Laufzeit und Status im Blick</span></li>
      </ul>
      <div class="hero-cta hero-cta-left">
        <a class="pill" href="/registrieren">Kostenloses Konto erstellen</a>
        <a class="pill pill-ghost" href="/login">Zum Kundenpanel</a>
      </div>
    </div>
    <div class="panel-mock glass" aria-hidden="true">
      <div class="mock-side">
        <img src="/assets/brand/clyve-mark.svg" alt="" width="26" height="26">
        <span class="is-on"></span><span></span><span></span><span></span>
      </div>
      <div class="mock-main">
        <p class="mock-kicker mono">Meine Anfragen</p>
        <div class="mock-card">
          <div class="mock-row"><b>Ticket-Bot für Nova RP</b><span class="badge badge-info">In Arbeit</span></div>
          <div class="mock-progress"><i></i></div>
          <small>65 % · Zwischenstand zum Testen verfügbar</small>
        </div>
        <div class="mock-card">
          <div class="mock-row"><b>Job-Script Mechaniker</b><span class="badge badge-ok">Angebot angenommen</span></div>
          <small>Festpreis bestätigt · Start nächste Woche</small>
        </div>
        <div class="mock-card mock-card-dim">
          <div class="mock-row"><b>Rechnung Q-2026-0004</b><span class="badge badge-ok">Bezahlt</span></div>
          <small>PDF herunterladen</small>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if ($shop && $products): ?>
<section id="scripts" class="section section-tight" data-title="Scripts">
  <header class="section-head">
    <p class="kicker mono">Script-Shop</p>
    <h2>Fertige Scripts – sofort einsatzbereit</h2>
    <p class="sub">Kauf und Auslieferung laufen sicher über Tebex.</p>
  </header>
  <div class="product-grid product-grid-home">
    <?php foreach ($products as $pr): ?>
      <article class="product glass reveal">
        <div class="product-media">
          <?php if ($pr['image_url'] !== '' && Tebex::safeImage($pr['image_url']) !== ''): ?>
            <img src="<?= e($pr['image_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
          <?php else: ?>
            <img class="product-placeholder" src="/assets/brand/clyve-mark.svg" alt="">
          <?php endif ?>
        </div>
        <div class="product-body">
          <?php if ($pr['category']): ?><p class="kicker mono"><?= e($pr['category']) ?></p><?php endif ?>
          <h3><?= e($pr['title']) ?></h3>
          <?php if ($pr['summary']): ?><p class="muted"><?= e($pr['summary']) ?></p><?php endif ?>
        </div>
        <footer class="product-foot">
          <b class="product-price"><?= e($pr['price_label']) ?></b>
          <a class="card-link" href="/scripts">Details →</a>
        </footer>
      </article>
    <?php endforeach ?>
  </div>
  <p class="center-cta"><a class="pill pill-ghost" href="/scripts">Alle Scripts ansehen</a></p>
</section>
<?php endif ?>

<section id="anfrage" class="section" data-title="Auftrag anfragen">
  <header class="section-head">
    <p class="kicker mono">Projekt anfragen</p>
    <h2>Erzähl mir von deinem Projekt</h2>
    <p class="sub">Kostenlos &amp; unverbindlich – in 4 kurzen Schritten. Du bekommst in der Regel innerhalb von <?= e($settings['response_time']) ?> eine Antwort.</p>
  </header>

  <?php
    $typeLabels = ['fivem' => '🚗 FiveM Script', 'web' => '🌐 Website', 'bot' => '🤖 Discord Bot', 'other' => '✨ Etwas anderes'];
    $typeHints = [
      'fivem' => 'Jobs, Systeme, NUI, MLOs, Anpassungen',
      'web'   => 'Landingpages, Portale, Dashboards',
      'bot'   => 'Tickets, Bewerbungen, Verify & mehr',
      'other' => 'Etwas, das nicht in die Liste passt',
    ];
  ?>

  <?php if (!$openTypes): ?>
    <div class="closed-panel glass">
      <img src="/assets/brand/clyve-mark.svg" alt="" width="56" height="56">
      <h3>Gerade keine neuen Aufträge</h3>
      <p><?= e($settings['requests_closed_message']) ?></p>
      <a class="pill pill-ghost" href="https://discord.com/users/267311011520970752" target="_blank" rel="noopener">Auf Discord schreiben</a>
    </div>
  <?php else: ?>
  <form class="form glass wizard" id="requestForm" data-json<?= $user ? ' data-logged-in="1"' : '' ?> action="/anfrage" method="post">
    <?= csrf_field() ?>

    <ol class="steps-nav" aria-hidden="true">
      <li data-step-dot="1"><span>1</span>Kategorie</li>
      <li data-step-dot="2"><span>2</span>Details</li>
      <li data-step-dot="3"><span>3</span>Beschreibung</li>
      <li data-step-dot="4"><span>4</span>Kontakt</li>
    </ol>

    <fieldset class="wizard-step" data-step="1">
      <legend class="step-title">Was soll entstehen? <i>*</i></legend>
      <div class="type-cards" role="radiogroup">
        <?php foreach ($typeLabels as $key => $label): $open = in_array($key, $openTypes, true); ?>
          <label class="type-card<?= $open ? '' : ' is-closed' ?>">
            <input type="radio" name="type" value="<?= e($key) ?>"<?= $open ? '' : ' disabled' ?> required>
            <span class="type-card-body">
              <b><?= e($label) ?></b>
              <small><?= $open ? e($typeHints[$key]) : 'Gerade geschlossen' ?></small>
            </span>
          </label>
        <?php endforeach ?>
      </div>
      <p class="hint">Fertige Scripts findest du im <a href="/scripts">Script-Shop</a>.</p>
    </fieldset>

    <fieldset class="wizard-step" data-step="2">
      <legend class="step-title">Ein paar Details</legend>
      <?php foreach ($details as $type => $fields): if (!$fields) continue; ?>
        <div class="type-details" data-for-type="<?= e($type) ?>">
          <?php foreach ($fields as $key => $f): ?>
            <?php if ($f['kind'] === 'multi'): ?>
              <fieldset class="field">
                <legend><?= e($f['label']) ?> <small class="muted">(mehrere möglich)</small></legend>
                <div class="chips">
                  <?php foreach ($f['options'] as $opt): ?>
                    <label class="chip"><input type="checkbox" name="details[<?= e($key) ?>][]" value="<?= e($opt) ?>"><span><?= e($opt) ?></span></label>
                  <?php endforeach ?>
                </div>
              </fieldset>
            <?php else: ?>
              <label class="field"><span><?= e($f['label']) ?></span>
                <select name="details[<?= e($key) ?>]">
                  <option value="">Bitte wählen…</option>
                  <?php foreach ($f['options'] as $opt): ?><option><?= e($opt) ?></option><?php endforeach ?>
                </select>
              </label>
            <?php endif ?>
          <?php endforeach ?>
        </div>
      <?php endforeach ?>

      <label class="field">
        <span>Projekttitel</span>
        <input type="text" name="title" maxlength="120" placeholder="z. B. Garagen-System mit NUI">
      </label>
      <div class="grid-2">
        <label class="field">
          <span>Budget</span>
          <select name="budget">
            <option value="">Noch unklar</option>
            <?php foreach ($budgets as $b): ?><option><?= e($b) ?></option><?php endforeach ?>
          </select>
        </label>
        <label class="field">
          <span>Wunschtermin</span>
          <input type="date" name="deadline">
        </label>
      </div>
    </fieldset>

    <fieldset class="wizard-step" data-step="3">
      <legend class="step-title">Beschreib dein Projekt <i>*</i></legend>
      <label class="field">
        <span class="sr-only">Beschreibung</span>
        <textarea name="message" rows="8" maxlength="4000" required placeholder="Was soll es können? Wie soll es aussehen? Gibt es Beispiele oder Referenzen (Links)?"></textarea>
        <small class="counter mono"><span id="msgCount">0</span> / 4000 · mindestens 20 Zeichen</small>
      </label>
    </fieldset>

    <fieldset class="wizard-step" data-step="4">
      <legend class="step-title">Wie erreiche ich dich?</legend>
      <div class="grid-2">
        <label class="field">
          <span>Name / Nickname <i>*</i></span>
          <input type="text" name="name" maxlength="80" autocomplete="nickname" required placeholder="z. B. Max" value="<?= e($user['name'] ?? '') ?>">
        </label>
        <label class="field">
          <span>Discord-Name</span>
          <input type="text" name="discord" maxlength="32" placeholder="z. B. max.dev" value="<?= e($user['discord'] ?? '') ?>">
        </label>
      </div>
      <label class="field">
        <span>E-Mail <small class="muted">(empfohlen – dann bekommst du Antworten direkt zugeschickt)</small></span>
        <input type="email" name="email" maxlength="160" autocomplete="email" placeholder="du@beispiel.de" value="<?= e($user['email'] ?? '') ?>">
      </label>
      <p class="hint" id="contactHint">Mindestens Discord <b>oder</b> E-Mail angeben.</p>

      <div class="summary" id="requestSummary" hidden></div>

      <label class="hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>

      <label class="consent">
        <input type="checkbox" name="consent" value="1" required>
        <span>Ich habe die <a href="/datenschutz">Datenschutzerklärung</a> gelesen. Meine Angaben werden zur Bearbeitung der Anfrage gespeichert (Art. 6 Abs. 1 lit. b DSGVO). <i>*</i></span>
      </label>
    </fieldset>

    <div class="form-foot wizard-foot">
      <button class="pill pill-ghost" type="button" data-step-prev hidden>Zurück</button>
      <button class="pill" type="button" data-step-next hidden>Weiter</button>
      <button class="pill" type="submit" id="submitBtn">
        <span class="btn-label">Anfrage absenden</span>
        <span class="spinner" aria-hidden="true"></span>
      </button>
      <p class="form-status" id="formStatus" role="status"></p>
    </div>
  </form>

  <div class="form glass success-panel" id="requestSuccess" hidden>
    <img src="/assets/brand/clyve-mark.svg" alt="" width="56" height="56">
    <h3 id="successTitle">Danke!</h3>
    <p id="successText"></p>
    <a class="pill" id="successLink" href="#">Anfrage ansehen</a>
    <p class="hint">Speichere dir den Link – darüber siehst du den Stand, kannst mir antworten und Angebote annehmen.</p>
  </div>
  <?php endif ?>
</section>

<section id="faq" class="section" data-title="FAQ">
  <header class="section-head">
    <p class="kicker mono">FAQ</p>
    <h2>Häufige Fragen</h2>
  </header>

  <div class="faq">
    <details class="glass reveal">
      <summary>Was kostet ein Projekt?</summary>
      <p>Das hängt vom Umfang ab. Nach deiner Anfrage bekommst du einen transparenten Festpreis – ohne versteckte Kosten. Die Anfrage selbst ist kostenlos und unverbindlich.</p>
    </details>
    <details class="glass reveal">
      <summary>Wie wird bezahlt?</summary>
      <p>Prepaid über dein Guthaben: Du lädst dein Kundenkonto per Überweisung auf. Nimmst du ein Angebot an, wird der Festpreis direkt abgebucht und du bekommst den Beleg – passt es dir nicht, lehnst du einfach ab. Bot-Hosting verlängerst du genauso. Keine versteckten Kosten – Extras gibt es nur nach Absprache.</p>
    </details>
    <details class="glass reveal">
      <summary>Wie verfolge ich den Stand meines Projekts?</summary>
      <p>Über dein Kundenpanel – oder ohne Konto über den privaten Link aus deiner Bestätigungs-Mail. Dort siehst du Status, Fortschritt und alle Nachrichten.</p>
    </details>
    <details class="glass reveal">
      <summary>Bekomme ich den Quellcode?</summary>
      <p>Auf Wunsch ja: Den vollständigen, offenen Quellcode (Open Source) gibt es gegen Aufpreis – sag es einfach in deiner Anfrage, dann steht es direkt im Angebot. Ohne diese Option bekommst du das fertige Projekt zur Nutzung, mit Config für alle wichtigen Einstellungen.</p>
    </details>
    <details class="glass reveal">
      <summary>Gibt es Support nach der Übergabe?</summary>
      <p>Klar. Bugs, die auf meinen Code zurückgehen, behebe ich kostenlos. Erweiterungen sprechen wir gerne separat ab.</p>
    </details>
    <details class="glass reveal">
      <summary>Kannst du meinen Discord-Bot auch hosten?</summary>
      <p>Ja. Auf Wunsch läuft dein Bot bei mir rund um die Uhr – Laufzeit und Status siehst du im Kundenpanel, vor Ablauf bekommst du eine Erinnerung.</p>
    </details>
  </div>
</section>

<section class="section section-tight">
  <div class="final-cta glass">
    <div>
      <h2>Bereit für dein Projekt?</h2>
      <p class="muted">Beschreib kurz, was du brauchst – du bekommst ein unverbindliches Angebot mit Festpreis.</p>
    </div>
    <div class="hero-cta">
      <a class="pill" href="#anfrage">Jetzt anfragen</a>
      <a class="pill pill-ghost" href="https://discord.com/users/267311011520970752" target="_blank" rel="noopener">Auf Discord schreiben</a>
    </div>
  </div>
</section>
