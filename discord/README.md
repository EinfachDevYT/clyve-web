# Discord: server setup + bot

Two parts:

| | What | Runs |
|---|---|---|
| `setup.py` | builds the server once: roles, channels, permissions, artwork, welcome texts, webhooks | once, again after changes to `server.py` |
| `bot/` | the Clyve bot, synced with the website: rules gate, customer role, `/konto`, tickets, staff tools | permanently (systemd) |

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
- `--clean` removes Discord's default channels · `--repost` posts the welcome/rules/info messages again

At the end it prints the webhook URLs and the devlog role ID – enter them on the website under
Verwaltung → Integrationen. Give yourself the roles „Clyve Team“ and „Mitglied“.

The script can be run again any time; roles and channels are matched by name and updated.
**Already ran it before the bot existed?** Run it again: it adds the role „Mitglied“, the channel 🎫・tickets, locks the
community channels behind the rules and turns Discord's own onboarding off (the bot handles ping roles now).
Existing members then need to click „Regeln akzeptieren“ once – or give them „Mitglied“ by hand.

## 2. Bot

1. Website: Staff → **Verwaltung → Integrationen → Discord-Bot → „Bot-Token erstellen“** (shown once).
2. Configure:

```bash
cp discord/bot/.env.example discord/bot/.env
```

   Fill in `DISCORD_TOKEN` (same bot as above), `GUILD_ID`, `CLYVE_API_URL` (`https://clyve.dev`) and `CLYVE_API_TOKEN`.
   Roles/channels are found by the names from `server.py`; IDs can be set in `.env` if you renamed them.
3. Start (Python 3.10+):

```bash
python3 -m venv .venv && .venv/bin/pip install -r discord/bot/requirements.txt
```
```bash
.venv/bin/python discord/bot/main.py
```

On start the bot registers its slash commands on the server and posts the „Regeln akzeptieren“ button in 📜・regeln
if it isn't there yet. The integration page on the website then shows the bot as **online**.

4. In Discord (as admin): `/setup panel` in e.g. 💡・infos posts a customer panel (Mein Konto · Konto verknüpfen · Ticket erstellen).
   `/setup regeln` re-posts the rules button, `/setup sync` compares all customer roles now.
5. Every team member: `/team verknuepfen` once and confirm in the staff area.

### Permanently (systemd)

```bash
sudo useradd --system --home /var/lib/clyve-bot clyve-bot
```
```bash
sudo python3 -m venv /opt/clyve-bot-venv && sudo /opt/clyve-bot-venv/bin/pip install -r /opt/clyve-web/discord/bot/requirements.txt
```
```bash
sudo cp /opt/clyve-web/deploy/systemd/clyve-bot.service /etc/systemd/system/ && sudo systemctl enable --now clyve-bot
```

Paths in the unit assume the repository in `/opt/clyve-web` – adjust if needed. `.env` must be readable for `clyve-bot`
(`sudo chown root:clyve-bot discord/bot/.env && sudo chmod 640 discord/bot/.env`). Logs: `journalctl -u clyve-bot -f`.

### Commands

| Command | Who | |
|---|---|---|
| `/konto` | everyone | own customer overview |
| `/verknuepfen` · `/trennen` | everyone | link / unlink the customer account |
| `/ticket` | everyone | create a ticket (website) + own open tickets |
| `/pings` | members | ping roles |
| `/team verknuepfen` · `/team trennen` · `/team status` | team | link the staff account |
| `/kunde suchen` · `/kunde info` · `/kunde passwort` · right-click → Kundeninfo | team | customer lookup + quick actions |
| `/tickets [status] [nummer]` | team | list / open tickets |
| `/setup regeln` · `/setup panel` · `/setup sync` | admins | bot messages, role sync |

Team commands are hidden for members without „Nachrichten verwalten“ (Clyve Team, Developer, Support have it);
the website decides what each person may actually do.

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
