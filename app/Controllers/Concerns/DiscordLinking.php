<?php
declare(strict_types=1);

namespace App\Controllers\Concerns;

use App\Core\Auth;
use App\Core\View;
use App\Services\Account;
use App\Services\DiscordBot;

/**
 * Connecting a Discord account via the one-time link from the bot (/verknuepfen, /team verknuepfen).
 * The link proves the Discord account, the login proves the website account – the person confirms both here.
 */
trait DiscordLinking
{
    abstract protected function base(): string;

    public function showDiscordLink(array $p): void
    {
        Auth::require();
        $token = DiscordBot::findLink(Account::type(), (string)($p['token'] ?? ''));
        View::render('shared/discord-link', ['link' => $token, 'token' => (string)($p['token'] ?? ''), 'base' => $this->base()],
            'Discord verbinden', APP_CONTEXT === 'staff' ? 'layout' : 'portal');
    }

    public function confirmDiscordLink(array $p): void
    {
        $user = Auth::require();
        $type = Account::type();
        $token = DiscordBot::findLink($type, (string)($p['token'] ?? ''));
        if (!$token || !DiscordBot::link($type, $user, $token)) {
            flash('error', 'Der Link ist abgelaufen oder wurde schon benutzt. Hol dir im Discord mit /verknuepfen einen neuen.');
            redirect($this->base());
        }
        audit($type . ':' . $user['id'], $type . '_discord_linked', '#' . $user['id'] . ' ' . $token['discord_id']);
        flash('success', 'Discord-Konto „' . $token['discord_name'] . '“ verbunden.' . ($type === 'customer' ? ' Deine Kunden-Rolle kommt in wenigen Sekunden. 🌸' : ''));
        redirect($this->base());
    }

    public function unlinkDiscord(): void
    {
        $user = Auth::require();
        $type = Account::type();
        if (DiscordBot::unlink($type, (int)$user['id'], $type . ':' . $user['id'])) {
            flash('success', 'Discord-Verknüpfung entfernt.');
        }
        redirect($this->base());
    }
}
