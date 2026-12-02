# Discord: server setup + bot

Two parts:

| | What | Runs |
|---|---|---|
| `setup.py` | builds the server once: roles, channels, permissions, artwork, welcome texts, webhooks | once, again after changes to `server.py` |
| [clyve-bot](https://github.com/EinfachDevYT/clyve-bot) | the Clyve bot (own repo), synced with the website: rules gate, customer role, `/konto`, tickets, staff tools | permanently (Docker/systemd) |

## What the bot does

**For everyone**
- New members only see 🌸 START (willkommen, regeln, infos). Under the rules sits a **„Regeln akzeptieren“** button →
  role **Mitglied** → all community channels unlock. Right after that they pick their ping roles (Devlog/Release/News, later `/pings`).
- `/verknuepfen` → personal one-time link (15 min) → sign in on the website, confirm → Discord and customer account are linked.
  The customer gets the role **Kunde** automatically (only after accepting the rules) and an e-mail „Discord-Konto verbunden“.
- `/konto` – own overview: open tickets, hosted services (with expiry), running orders, unpaid invoices – privately (ephemeral),
  without address or e-mail. `/ticket` – link to create a ticket + own open tickets. `/trennen` – unlink.
- When the team answers a ticket (on the website **or** in Discord), the customer gets a DM with the answer and a button to the ticket.

**For the team** (`/team verknuepfen` once – links Discord with the staff account)
- `/kunde suchen <name | e-mail | K-00012 | #12 | @member>`, `/kunde info @member`, right-click a member → **Apps → Kundeninfo**:
  customer card with status, tickets, services, unpaid invoices and quick actions:
  🔑 **Passwort-Link** (by e-mail to the customer, 24 h) · ✉️ resend confirmation mail · 🚪 sign out everywhere ·
  🛡️ reset 2FA · ☑️ confirm e-mail manually · 🔗 unlink Discord. Shortcut: `/kunde passwort @member`.
- Website tickets appear live in **🎫・tickets** (one message + thread per ticket, status kept up to date). Buttons:
  ↩️ Antworten, ✅ Antworten & schließen, 🔒 Schließen / 🔓 Wieder öffnen, 📜 Verlauf, 👤 Kunde. `/tickets` lists them.
- Every action is logged on the website (audit log, `staff:<id>`) and in **🛡️・mod-log**.

**Sync & safety**
- The website stays the source of truth: tickets live there, the bot only mirrors and calls the website API (`/api/v1/bot/…`).
- Staff rights are checked **on the website**: each click sends the Discord ID; it must belong to an active staff account.
  Admin-only actions (2FA reset, manual e-mail confirmation) stay admin-only. Raw password links are only shown to admins
  and only if the e-mail could not be sent (with an option to DM it to the customer's linked Discord).
- Every 15 minutes all **Kunde** roles are compared with the linked accounts (closed account, unlinked → role removed).
- The bot needs no database access – only the API token.

## 1. Server (once)

1. In Discord: **+ → Create My Own → For a club or community**, name it e.g. `Clyve.dev`.
2. [Developer Portal](https://discord.com/developers/applications) → **New Application** → **Bot** → **Reset Token**, copy the token.
   On the same page switch on **Server Members Intent** (needed for the role sync).
3. **OAuth2 → URL Generator**: scopes `bot` + `applications.commands`, permission `Administrator`, open the URL, add the bot.
4. Server settings → **Roles**: drag the bot's role to the very top.
5. Run the setup (Windows PowerShell: `$env:DISCORD_TOKEN="…"; py discord\setup.py --clean`):

```bash
DISCORD_TOKEN=your-bot-token python3 discord/setup.py --clean
```

- `GUILD_ID=…` – only if the bot is on more than one server · `SITE_URL=…` – website for the buttons (default `https://clyve.dev`)
- `--clean` removes Discord's default channels · `--repost` replaces the welcome/rules/info messages (old ones are deleted)

At the end it prints the webhook URLs and the devlog role ID – enter them on the website under
Verwaltung → Integrationen. Give yourself the roles „Clyve Team“ and „Mitglied“.

The script can be run again any time; roles and channels are matched by name and updated.
**Already ran it before the bot existed?** Run it again: it adds the role „Mitglied“, the channel 🎫・tickets, locks the
community channels behind the rules and turns Discord's own onboarding off (the bot handles ping roles now).
Use `--repost` once so the welcome text and the rules (now with the „Regeln akzeptieren“ button inside) are updated.
Run the setup with the **same bot token** as clyve-bot, then the button belongs to the bot that handles it.
Existing members then need to click „Regeln akzeptieren“ once – or give them „Mitglied“ by hand.
Discord's own join messages are switched off; the bot greets new members in 💬・chat once they accepted the rules.

## 2. Bot

The bot lives in its own repository: **[EinfachDevYT/clyve-bot](https://github.com/EinfachDevYT/clyve-bot)** –
setup, Docker/systemd and the full command list are in its README. Short version:

1. Website: Staff → **Verwaltung → Integrationen → Discord-Bot → „Bot-Token erstellen“** (shown once).
2. In clyve-bot: `.env` with `DISCORD_TOKEN` (same bot as above), `GUILD_ID`, `CLYVE_API_URL=https://clyve.dev`,
   `CLYVE_API_TOKEN`, then start it (`python bot/main.py`, Docker or systemd).
3. Every team member: `/team verknuepfen` once and confirm in the staff area.

The website side (API, linking pages, event queue, settings) is in this repository:
`app/Controllers/Api/BotController.php`, `app/Services/DiscordBot.php`, `app/Controllers/Concerns/DiscordLinking.php`.

## What `setup.py` creates

| Category | Channels |
|---|---|
| 🌸 START | willkommen, regeln (with the bot's accept button), infos – visible to everyone |
| 📣 NEWS | ankündigungen, devlog, releases (announcement channels, followable) – after the rules |
| 💬 COMMUNITY | chat, off-topic, zeig-her, fragen (forum with tags), feedback – after the rules |
| 🛠️ KUNDEN | kunden-chat (role „Kunde“ only) |
| 🎧 VOICE | Lounge, Dev-Talk – after the rules |
| 🔒 TEAM | team-chat, website (webhook), tickets (bot), mod-log, Team voice |

Roles: Clyve Team, Developer, Support, Kunde, Mitglied, Bots and the ping roles Devlog-Ping, Release-Ping, News-Ping.
Layout and texts live in `server.py`, artwork in `assets/`.
