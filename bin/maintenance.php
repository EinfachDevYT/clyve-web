<?php
declare(strict_types=1);

// php bin/maintenance.php on ["Text"] [--titel "Überschrift"] [--bis "2026-11-27 18:00"] | off | status
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('APP_CONTEXT', 'cron');
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Maintenance;
use App\Services\Settings;

$args = array_slice($argv, 1);
$cmd = $args[0] ?? 'status';

if ($cmd === 'on') {
    $values = ['maintenance' => '1'];
    $rest = array_slice($args, 1);
    if (($i = array_search('--bis', $rest, true)) !== false) {
        $d = DateTimeImmutable::createFromFormat('Y-m-d H:i', (string)($rest[$i + 1] ?? ''));
        if (!$d) {
            fwrite(STDERR, "Ungültiges Datum, Format: --bis \"2026-11-27 18:00\"\n");
            exit(1);
        }
        $values['maintenance_until'] = $d->format('Y-m-d\TH:i');
        array_splice($rest, $i, 2);
    }
    if (($i = array_search('--titel', $rest, true)) !== false) {
        $title = trim((string)($rest[$i + 1] ?? ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > 80) {
            fwrite(STDERR, "Titel muss 2–80 Zeichen haben.\n");
            exit(1);
        }
        $values['maintenance_title'] = $title;
        array_splice($rest, $i, 2);
    }
    if ($rest && trim($rest[0]) !== '') {
        $values['maintenance_message'] = mb_substr(trim($rest[0]), 0, 400);
    }
    Settings::set($values);
    audit('cli', 'maintenance_on');
    echo "Wartungsmodus AN. " . Maintenance::untilLabel() . "\n";
} elseif ($cmd === 'off') {
    Settings::set(['maintenance' => '0', 'maintenance_until' => '']);
    audit('cli', 'maintenance_off');
    echo "Wartungsmodus AUS – die Website ist wieder erreichbar.\n";
} elseif ($cmd === 'status') {
    echo Maintenance::active() ? 'AN. ' . Maintenance::untilLabel() . "\n" : "AUS\n";
} else {
    fwrite(STDERR, "Verwendung: php bin/maintenance.php on [\"Text\"] [--titel \"Überschrift\"] [--bis \"JJJJ-MM-TT HH:MM\"] | off | status\n");
    exit(1);
}
