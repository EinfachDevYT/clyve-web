"""Team tools: look up customers, quick actions (password link, …), answer and close website tickets.

Every call sends the Discord ID of the person clicking; the website checks that it belongs to an active
staff account (/team verknuepfen) and applies that account's rights. Admin-only actions stay admin-only.
"""
from __future__ import annotations

import re

import discord
from discord import app_commands
from discord.ext import commands

from api import ApiError
from common import (COLOR, MUTED, OK, SERVICE_ICONS, TICKET_COLORS, TICKET_ICONS, WARN, api_error, bot_of, clip,
                    date_de, embed, link_button, quote, reply, ts)

ACTIONS = {
    "reset_link":     ("Passwort-Link", "🔑", discord.ButtonStyle.primary, None),
    "resend_verify":  ("Bestätigungs-Mail", "✉️", discord.ButtonStyle.secondary, None),
    "logout_all":     ("Überall abmelden", "🚪", discord.ButtonStyle.secondary, "den Kunden auf **allen Geräten abmelden**"),
    "reset_2fa":      ("2FA zurücksetzen", "🛡️", discord.ButtonStyle.danger, "die **Zwei-Faktor-Anmeldung zurücksetzen** (nur nach sicherer Identitätsprüfung!)"),
    "verify_email":   ("E-Mail bestätigen", "☑️", discord.ButtonStyle.secondary, "die E-Mail-Adresse **manuell als bestätigt markieren**"),
    "unlink_discord": ("Discord trennen", "🔗", discord.ButtonStyle.secondary, "die **Discord-Verknüpfung entfernen** (Kunden-Rolle geht weg)"),
}


# ---------- customer ----------

def customer_embed(c: dict) -> discord.Embed:
    e = embed(f"👤 {c['name']} · {c['number']}", color=MUTED if c.get("deleted") else COLOR)
    status = [
        "✅ E-Mail bestätigt" if c["verified"] else "⏳ E-Mail unbestätigt",
        "🛡️ 2FA aktiv" if c["twofa"] else "2FA aus",
    ]
    if c.get("deleted"):
        status.insert(0, "🗑️ **Konto geschlossen**")
    e.description = " · ".join(status)
    e.add_field(name="E-Mail", value=f"`{c['email']}`", inline=True)
    e.add_field(name="Discord", value=f"<@{c['discord_id']}>" if c.get("discord_id") else (c.get("discord") or "–"), inline=True)
    if c.get("company"):
        e.add_field(name="Firma", value=c["company"], inline=True)
    e.add_field(name="Kunde seit", value=date_de(c["since"]), inline=True)
    e.add_field(name="Letzte Anmeldung", value=ts(c.get("last_login")), inline=True)
    n = c["counts"]
    e.add_field(name="Gesamt", value=f"{n['tickets']} Tickets · {n['requests']} Anfragen · {n['invoices']} Belege · {n['services']} Dienste", inline=False)
    tickets = c.get("tickets") or []
    if tickets:
        e.add_field(name="🎫 Offene Tickets", value="\n".join(
            f"{TICKET_ICONS.get(t['status'], '•')} #{t['id']} {clip(t['subject'], 60)} · {t['status_label']} · {ts(t['updated_at'])}" for t in tickets), inline=False)
    services = c.get("services") or []
    if services:
        e.add_field(name="🤖 Dienste", value="\n".join(
            f"{SERVICE_ICONS.get(s['state'], '•')} {clip(s['name'], 50)} · {s['state_label']}" + (f" · bis {date_de(s['expires_on'])}" if s.get("expires_on") else "")
            for s in services), inline=False)
    unpaid = c["unpaid"]
    e.add_field(name="🧾 Offen", value=f"{unpaid['count']} Rechnung(en) · {unpaid['total']}" if unpaid["count"] else "nichts offen", inline=False)
    if not c.get("mail_enabled"):
        e.set_footer(text="Hinweis: E-Mail-Versand ist auf der Website nicht eingerichtet.")
    return e


def customer_view(c: dict) -> discord.ui.View:
    v = discord.ui.View(timeout=None)
    if not c.get("deleted"):
        wanted = ["reset_link"]
        if not c["verified"]:
            wanted += ["resend_verify", "verify_email"]
        wanted.append("logout_all")
        if c["twofa"]:
            wanted.append("reset_2fa")
        if c.get("discord_id"):
            wanted.append("unlink_discord")
        for i, action in enumerate(wanted):
            v.add_item(CustomerAction(action, c["id"], row=0 if i < 4 else 1))
    v.add_item(link_button("Im Staff-Bereich öffnen", c["staff_url"], "🗂️"))
    return v


async def show_customer(interaction: discord.Interaction, *, customer_id: int | None = None, discord_id: int | None = None) -> None:
    bot = bot_of(interaction)
    if not interaction.response.is_done():
        await interaction.response.defer(ephemeral=True, thinking=True)
    try:
        c = await bot.api.customer(interaction.user.id, customer_id=customer_id, discord_id=discord_id)
    except ApiError as e:
        return await api_error(interaction, e)
    await reply(interaction, embed=customer_embed(c), view=customer_view(c))


class CustomerAction(discord.ui.DynamicItem[discord.ui.Button], template=r"clyve:c:(?P<action>[a-z_0-9]+):(?P<id>\d+)"):
    def __init__(self, action: str, customer_id: int, row: int | None = None):
        label, emoji, style, _ = ACTIONS.get(action, (action, None, discord.ButtonStyle.secondary, None))
        super().__init__(discord.ui.Button(label=label, emoji=emoji, style=style, custom_id=f"clyve:c:{action}:{customer_id}", row=row))
        self.action = action
        self.customer_id = customer_id

    @classmethod
    async def from_custom_id(cls, interaction, item, match: re.Match[str]):
        return cls(match["action"], int(match["id"]))

    async def callback(self, interaction: discord.Interaction) -> None:
        if self.action not in ACTIONS:
            return await reply(interaction, "Unbekannte Aktion.")
        confirm = ACTIONS[self.action][3]
        if confirm:
            return await reply(interaction, f"Wirklich {confirm}?", view=ConfirmAction(self.action, self.customer_id))
        await interaction.response.defer(ephemeral=True, thinking=True)
        await run_action(interaction, self.action, self.customer_id)


class ConfirmAction(discord.ui.View):
    def __init__(self, action: str, customer_id: int):
        super().__init__(timeout=60)
        self.action = action
        self.customer_id = customer_id

    @discord.ui.button(label="Ja, ausführen", style=discord.ButtonStyle.danger)
    async def yes(self, interaction: discord.Interaction, _: discord.ui.Button) -> None:
        await interaction.response.edit_message(content="⏳ …", view=None)
        await run_action(interaction, self.action, self.customer_id)

    @discord.ui.button(label="Abbrechen", style=discord.ButtonStyle.secondary)
    async def no(self, interaction: discord.Interaction, _: discord.ui.Button) -> None:
        await interaction.response.edit_message(content="Abgebrochen.", view=None)


async def run_action(interaction: discord.Interaction, action: str, customer_id: int) -> None:
    bot = bot_of(interaction)
    try:
        res = await bot.api.customer_action(interaction.user.id, customer_id, action)
    except ApiError as e:
        return await api_error(interaction, e)
    label = ACTIONS[action][0]
    await bot.audit(f"{ACTIONS[action][1]} {interaction.user.mention} → **{label}** für Kunde #{customer_id}")
    if action == "unlink_discord":
        pass  # the website emits unlink.customer, the sync loop removes the role
    url = res.get("url")
    if url:
        v = discord.ui.View(timeout=600)
        v.add_item(DmLinkButton(customer_id, url))
        return await reply(interaction, f"⚠️ {res['message']}\n\nNur sicher weitergeben (24 h gültig, einmalig):\n||{url}||", view=v)
    await reply(interaction, f"{'✅' if res.get('ok', True) else '⚠️'} {res['message']}")


class DmLinkButton(discord.ui.Button):
    """Admins only get the raw link when the mail failed; they can send it to the customer's linked Discord."""

    def __init__(self, customer_id: int, url: str):
        super().__init__(label="Dem Kunden per DM schicken", emoji="📨", style=discord.ButtonStyle.primary)
        self.customer_id = customer_id
        self.url = url

    async def callback(self, interaction: discord.Interaction) -> None:
        bot = bot_of(interaction)
        try:
            c = await bot.api.customer(interaction.user.id, customer_id=self.customer_id)
        except ApiError as e:
            return await api_error(interaction, e)
        if not c.get("discord_id"):
            return await reply(interaction, "Der Kunde hat kein Discord verknüpft – bitte anders weitergeben.")
        user = await bot.fetch_user(int(c["discord_id"]))
        e = embed("🔑 Neues Passwort festlegen")
        e.description = ("Wie besprochen: Über den Button kannst du ein neues Passwort für dein Kundenkonto festlegen. "
                         "Der Link ist 24 Stunden gültig und funktioniert nur einmal.\n\n"
                         "Nicht angefordert? Dann ignorier diese Nachricht und melde dich beim Team.")
        v = discord.ui.View()
        v.add_item(link_button("Neues Passwort festlegen", self.url, "🔑"))
        try:
            await user.send(embed=e, view=v)
        except discord.HTTPException:
            return await reply(interaction, "⚠️ Der Kunde hat DMs deaktiviert.")
        self.disabled = True
        await bot.audit(f"📨 {interaction.user.mention} hat einen Passwort-Link per DM an <@{c['discord_id']}> geschickt")
        await interaction.response.edit_message(content="✅ Link per DM an den Kunden geschickt.", view=None)


class CustomerPick(discord.ui.Select):
    def __init__(self, results: list[dict]):
        super().__init__(placeholder="Kunden auswählen …", options=[
            discord.SelectOption(label=clip(f"{r['name']} · {r['number']}", 100), value=str(r["id"]),
                                 description=clip(r["email"] + (f" · {r['discord']}" if r.get("discord") else ""), 100),
                                 emoji="🗑️" if r.get("deleted") else "👤")
            for r in results[:25]])

    async def callback(self, interaction: discord.Interaction) -> None:
        await show_customer(interaction, customer_id=int(self.values[0]))


# ---------- tickets ----------

def ticket_embed(t: dict, categories: dict | None = None, note: str | None = None) -> discord.Embed:
    status = t["status"]
    e = embed(f"{TICKET_ICONS.get(status, '🎫')} Ticket #{t['ticket_id'] if 'ticket_id' in t else t['id']} · {clip(t['subject'], 200)}",
              color=TICKET_COLORS.get(status, COLOR))
    customer = t.get("customer_name") or "–"
    if t.get("discord_id"):
        customer += f" · <@{t['discord_id']}>"
    e.add_field(name="Kunde", value=customer, inline=True)
    cat = t.get("category", "")
    e.add_field(name="Kategorie", value=(categories or {}).get(cat, cat) or "–", inline=True)
    e.add_field(name="Status", value={"open": "🟠 Offen – wartet auf uns", "answered": "🟣 Beantwortet", "closed": "⚫ Geschlossen"}.get(status, status), inline=True)
    if note:
        e.description = note
    return e


def ticket_view(ticket_id: int, status: str, staff_url: str | None) -> discord.ui.View:
    v = discord.ui.View(timeout=None)
    if status != "closed":
        v.add_item(TicketAction("reply", ticket_id))
        v.add_item(TicketAction("replyclose", ticket_id))
        v.add_item(TicketAction("close", ticket_id))
    else:
        v.add_item(TicketAction("reopen", ticket_id))
    v.add_item(TicketAction("history", ticket_id))
    v.add_item(TicketAction("customer", ticket_id, row=1))
    if staff_url:
        v.add_item(discord.ui.Button(style=discord.ButtonStyle.link, label="Staff-Bereich", url=staff_url, emoji="🗂️", row=1))
    return v


TICKET_BUTTONS = {
    "reply":      ("Antworten", "↩️", discord.ButtonStyle.primary),
    "replyclose": ("Antworten & schließen", "✅", discord.ButtonStyle.success),
    "close":      ("Schließen", "🔒", discord.ButtonStyle.secondary),
    "reopen":     ("Wieder öffnen", "🔓", discord.ButtonStyle.secondary),
    "history":    ("Verlauf", "📜", discord.ButtonStyle.secondary),
    "customer":   ("Kunde", "👤", discord.ButtonStyle.secondary),
}


class TicketAction(discord.ui.DynamicItem[discord.ui.Button], template=r"clyve:t:(?P<action>[a-z]+):(?P<id>\d+)"):
    def __init__(self, action: str, ticket_id: int, row: int | None = None):
        label, emoji, style = TICKET_BUTTONS.get(action, (action, None, discord.ButtonStyle.secondary))
        super().__init__(discord.ui.Button(label=label, emoji=emoji, style=style, custom_id=f"clyve:t:{action}:{ticket_id}", row=row))
        self.action = action
        self.ticket_id = ticket_id

    @classmethod
    async def from_custom_id(cls, interaction, item, match: re.Match[str]):
        return cls(match["action"], int(match["id"]))

    async def callback(self, interaction: discord.Interaction) -> None:
        bot = bot_of(interaction)
        if self.action in ("reply", "replyclose"):
            return await interaction.response.send_modal(ReplyModal(self.ticket_id, self.action == "replyclose"))
        await interaction.response.defer(ephemeral=True, thinking=True)
        try:
            if self.action in ("close", "reopen"):
                status = "closed" if self.action == "close" else "open"
                await bot.api.ticket_status(interaction.user.id, self.ticket_id, status)
                return await reply(interaction, f"✅ Ticket #{self.ticket_id} {'geschlossen' if status == 'closed' else 'wieder geöffnet'}.")
            t = await bot.api.ticket(interaction.user.id, self.ticket_id)
        except ApiError as e:
            return await api_error(interaction, e)
        if self.action == "customer":
            return await show_customer(interaction, customer_id=t["customer_id"])
        await reply(interaction, embed=history_embed(t), view=ticket_view(t["id"], t["status"], t["staff_url"]))


def history_embed(t: dict) -> discord.Embed:
    e = embed(f"📜 Ticket #{t['id']} · {clip(t['subject'], 200)}", color=TICKET_COLORS.get(t["status"], COLOR))
    e.description = f"{t['customer_name']} · {t['category']} · {t['status_label']} · erstellt {ts(t['created_at'])}"
    for m in t["messages"][-6:]:
        who = ("🛠️ " if m["author_type"] == "staff" else "👤 ") + (m["author_name"] or "?")
        via = " · via Discord" if m.get("via") == "discord" else ""
        e.add_field(name=clip(f"{who}{via}", 200), value=clip(quote(m["body"], 700) + f"\n{ts(m['created_at'])}", 1024), inline=False)
    if not t["messages"]:
        e.add_field(name="Noch keine Nachrichten", value="–")
    return e


class ReplyModal(discord.ui.Modal):
    body = discord.ui.TextInput(label="Antwort an den Kunden", style=discord.TextStyle.paragraph, min_length=2, max_length=4000,
                                placeholder="Hi! Ich hab dir gerade einen Link geschickt …")

    def __init__(self, ticket_id: int, close: bool):
        super().__init__(title=clip(f"Ticket #{ticket_id} {'beantworten & schließen' if close else 'beantworten'}", 45))
        self.ticket_id = ticket_id
        self.close = close

    async def on_submit(self, interaction: discord.Interaction) -> None:
        bot = bot_of(interaction)
        await interaction.response.defer(ephemeral=True, thinking=True)
        try:
            await bot.api.ticket_reply(interaction.user.id, self.ticket_id, str(self.body.value), self.close)
        except ApiError as e:
            return await api_error(interaction, e)
        await reply(interaction, f"✅ Antwort auf Ticket #{self.ticket_id} gespeichert{' und Ticket geschlossen' if self.close else ''}. "
                                 "Der Kunde sieht sie im Kundenbereich" + (" und bekommt eine Discord-Nachricht." if bot.site.get("dm_customers") else "."))


class TicketPick(discord.ui.Select):
    def __init__(self, tickets: list[dict]):
        super().__init__(placeholder="Ticket öffnen …", options=[
            discord.SelectOption(label=clip(f"#{t['id']} {t['subject']}", 100), value=str(t["id"]),
                                 description=clip(f"{t['customer_name']} · {t['status_label']} · {t['category']}", 100),
                                 emoji=TICKET_ICONS.get(t["status"], "🎫"))
            for t in tickets[:25]])

    async def callback(self, interaction: discord.Interaction) -> None:
        bot = bot_of(interaction)
        await interaction.response.defer(ephemeral=True, thinking=True)
        try:
            t = await bot.api.ticket(interaction.user.id, int(self.values[0]))
        except ApiError as e:
            return await api_error(interaction, e)
        await reply(interaction, embed=history_embed(t), view=ticket_view(t["id"], t["status"], t["staff_url"]))


# ---------- commands ----------

@app_commands.guild_only()
@app_commands.default_permissions(manage_messages=True)
class CustomerGroup(app_commands.Group, name="kunde", description="Kunden abfragen und Schnellaktionen (Team)"):
    @app_commands.command(name="suchen", description="Kunde nach Name, E-Mail, Kundennummer, Discord-Name oder @Erwähnung")
    @app_commands.describe(suche="z. B. Max, max@example.com, K-00012, #12 oder @Max")
    async def search(self, interaction: discord.Interaction, suche: app_commands.Range[str, 1, 80]) -> None:
        bot = bot_of(interaction)
        await interaction.response.defer(ephemeral=True, thinking=True)
        try:
            results = await bot.api.search_customers(interaction.user.id, suche)
        except ApiError as e:
            return await api_error(interaction, e)
        if not results:
            return await reply(interaction, f"🔍 Kein Kunde gefunden für „{discord.utils.escape_markdown(suche)}“.")
        if len(results) == 1:
            return await show_customer(interaction, customer_id=results[0]["id"])
        v = discord.ui.View(timeout=300)
        v.add_item(CustomerPick(results))
        await reply(interaction, f"🔍 {len(results)} Treffer:", view=v)

    @app_commands.command(name="info", description="Kundeninfo zu einem Discord-Mitglied")
    @app_commands.describe(mitglied="Das Discord-Mitglied")
    async def info(self, interaction: discord.Interaction, mitglied: discord.Member) -> None:
        await show_customer(interaction, discord_id=mitglied.id)

    @app_commands.command(name="passwort", description="Schickt dem Kunden einen Link zum Zurücksetzen des Passworts (per E-Mail)")
    @app_commands.describe(mitglied="Verknüpftes Discord-Mitglied", suche="…oder Kundennummer / E-Mail")
    async def password(self, interaction: discord.Interaction, mitglied: discord.Member | None = None, suche: str | None = None) -> None:
        bot = bot_of(interaction)
        await interaction.response.defer(ephemeral=True, thinking=True)
        try:
            if mitglied:
                c = await bot.api.customer(interaction.user.id, discord_id=mitglied.id)
            elif suche:
                results = await bot.api.search_customers(interaction.user.id, suche)
                if len(results) != 1:
                    return await reply(interaction, "🔍 " + ("Kein Kunde gefunden." if not results else f"{len(results)} Treffer – bitte genauer suchen (z. B. Kundennummer oder E-Mail)."))
                c = {"id": results[0]["id"], "name": results[0]["name"], "number": results[0]["number"]}
            else:
                return await reply(interaction, "Bitte ein Mitglied oder einen Suchbegriff angeben.")
        except ApiError as e:
            return await api_error(interaction, e)
        await run_action(interaction, "reset_link", c["id"])


class StaffCog(commands.Cog):
    def __init__(self, bot):
        self.bot = bot
        bot.add_dynamic_items(CustomerAction, TicketAction)
        bot.tree.add_command(CustomerGroup())
        self.ctx_menu = app_commands.ContextMenu(name="Kundeninfo", callback=self.context_info)
        self.ctx_menu.default_permissions = discord.Permissions(manage_messages=True)
        self.ctx_menu.guild_only = True
        bot.tree.add_command(self.ctx_menu)

    async def context_info(self, interaction: discord.Interaction, member: discord.Member) -> None:
        await show_customer(interaction, discord_id=member.id)

    @app_commands.command(name="tickets", description="Website-Tickets anzeigen und beantworten (Team)")
    @app_commands.describe(status="Welche Tickets", nummer="Direkt ein Ticket öffnen")
    @app_commands.choices(status=[
        app_commands.Choice(name="Offen + beantwortet", value="active"),
        app_commands.Choice(name="Offen (wartet auf uns)", value="open"),
        app_commands.Choice(name="Beantwortet", value="answered"),
        app_commands.Choice(name="Geschlossen", value="closed"),
    ])
    @app_commands.guild_only()
    @app_commands.default_permissions(manage_messages=True)
    async def tickets(self, interaction: discord.Interaction, status: str = "active", nummer: int | None = None) -> None:
        await interaction.response.defer(ephemeral=True, thinking=True)
        try:
            if nummer:
                t = await self.bot.api.ticket(interaction.user.id, nummer)
                return await reply(interaction, embed=history_embed(t), view=ticket_view(t["id"], t["status"], t["staff_url"]))
            tickets = await self.bot.api.tickets(interaction.user.id, status)
        except ApiError as e:
            return await api_error(interaction, e)
        e = embed(f"🎫 Tickets · {dict(active='offen + beantwortet', open='offen', answered='beantwortet', closed='geschlossen')[status]}",
                  color=WARN if any(t["status"] == "open" for t in tickets) else OK)
        e.description = "\n".join(
            f"{TICKET_ICONS.get(t['status'], '•')} **#{t['id']}** {clip(t['subject'], 60)} · {t['customer_name']} · {ts(t['updated_at'])}"
            for t in tickets[:20]) or "Keine Tickets. 🎉"
        v = None
        if tickets:
            v = discord.ui.View(timeout=600)
            v.add_item(TicketPick(tickets))
        await reply(interaction, embed=e, view=v)



