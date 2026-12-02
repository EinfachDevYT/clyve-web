"""Commands for members and customers: /konto, /verknuepfen, /trennen, /ticket, /team verknuepfen."""
from __future__ import annotations

import discord
from discord import app_commands
from discord.ext import commands

from api import ApiError
from common import (BAD, COLOR, OK, SERVICE_ICONS, TICKET_ICONS, api_error, bot_of, clip, date_de, embed, link_button,
                    reply, ts)


# ---------- embeds ----------

def overview_embed(c: dict) -> discord.Embed:
    e = embed(f"🌸 Dein Konto – {c['first_name'] or c['name']}", color=COLOR)
    e.description = f"Kundennummer **{c['number']}** · Kunde seit {date_de(c['since'])}"

    tickets = c.get("tickets") or []
    e.add_field(
        name=f"🎫 Offene Tickets ({len(tickets)})",
        value="\n".join(f"{TICKET_ICONS.get(t['status'], '•')} [#{t['id']} {clip(t['subject'], 60)}]({t['url']}) · {t['status_label']} · {ts(t['updated_at'])}"
                        for t in tickets) or "Keine offenen Tickets.",
        inline=False,
    )
    services = c.get("services") or []
    if services:
        lines = []
        for s in services:
            tail = f"bis {date_de(s['expires_on'])}" if s.get("expires_on") else "unbefristet"
            if s.get("days_left") is not None and 0 <= s["days_left"] <= 14 and s["state"] == "active":
                tail += f" · ⏳ noch {s['days_left']} Tag(e)"
            lines.append(f"{SERVICE_ICONS.get(s['state'], '•')} [{clip(s['name'], 50)}]({s['url']}) · {s['state_label']} · {tail}")
        e.add_field(name="🤖 Dienste", value="\n".join(lines), inline=False)
    requests = c.get("requests") or []
    if requests:
        e.add_field(name="🧩 Laufende Aufträge", value="\n".join(
            f"• [{clip(r['title'], 60)}]({r['url']}) · {r['status_label']}" + (f" · {r['progress']} %" if r.get("progress") else "")
            for r in requests), inline=False)
    unpaid = c.get("unpaid") or {"count": 0}
    e.add_field(name="🧾 Rechnungen",
                value=f"**{unpaid['count']}** offen · {unpaid['total']}" if unpaid["count"] else "Alles bezahlt ✅", inline=False)
    return e


def overview_view(c: dict) -> discord.ui.View:
    v = discord.ui.View()
    links = c["links"]
    if c.get("tickets_enabled", True):
        v.add_item(link_button("Ticket erstellen", links["new_ticket"], "🎫"))
    v.add_item(link_button("Kundenbereich", links["account"], "🔐"))
    v.add_item(link_button("Rechnungen", links["invoices"], "🧾"))
    return v


def not_linked_embed(site: str) -> discord.Embed:
    e = embed("🔗 Noch nicht verknüpft", color=COLOR)
    e.description = ("Dein Discord-Konto ist noch mit keinem Kundenkonto verbunden.\n\n"
                     "Mit **Konto verknüpfen** bekommst du einen persönlichen Link – melde dich damit auf der Website an "
                     "und bestätige. Danach bekommst du automatisch die Rolle **Kunde**, siehst hier deine Tickets, Dienste "
                     "und Rechnungen und wir benachrichtigen dich, wenn wir auf dein Ticket antworten.\n\n"
                     f"Noch kein Konto? [Hier registrieren]({site}/registrieren)")
    return e


# ---------- shared actions ----------

async def show_overview(interaction: discord.Interaction) -> None:
    bot = bot_of(interaction)
    await interaction.response.defer(ephemeral=True, thinking=True)
    try:
        data = await bot.api.member(interaction.user.id)
    except ApiError as e:
        return await api_error(interaction, e)
    c = data.get("customer")
    if not c:
        v = discord.ui.View()
        v.add_item(LinkAccountButton())
        return await reply(interaction, embed=not_linked_embed(bot.site_url), view=v)
    # self-heal: linked customer without the role
    if isinstance(interaction.user, discord.Member):
        await bot.set_customer_role(interaction.user, True)
    await reply(interaction, embed=overview_embed(c), view=overview_view(c))


async def send_link(interaction: discord.Interaction, kind: str = "customer") -> None:
    bot = bot_of(interaction)
    await interaction.response.defer(ephemeral=True, thinking=True)
    try:
        if kind == "customer":
            current = await bot.api.member(interaction.user.id)
            if current.get("customer"):
                return await reply(interaction, f"✅ Du bist schon mit dem Kundenkonto **{current['customer']['number']}** verknüpft. "
                                                "Mit `/trennen` kannst du die Verbindung lösen.")
        data = await bot.api.link(interaction.user.id, interaction.user.name, kind)
    except ApiError as e:
        return await api_error(interaction, e)

    e = embed("🔗 Konto verknüpfen" if kind == "customer" else "🔗 Team-Konto verknüpfen")
    e.description = (f"Öffne den Link, melde dich {'auf der Website' if kind == 'customer' else 'im Staff-Bereich'} an und bestätige die Verbindung.\n\n"
                     f"⏱️ Der Link ist **{data['expires_minutes']} Minuten** gültig und funktioniert nur einmal.\n"
                     "🔒 **Gib ihn niemandem weiter** – wer ihn benutzt, verbindet sein Konto mit deinem Discord.")
    v = discord.ui.View()
    v.add_item(link_button("Jetzt verbinden", data["url"], "🔗"))
    await reply(interaction, embed=e, view=v)


class LinkAccountButton(discord.ui.Button):
    """Persistent – used in the rules welcome, the customer panel and /konto."""

    def __init__(self):
        super().__init__(style=discord.ButtonStyle.primary, label="Konto verknüpfen", emoji="🔗", custom_id="clyve:account:link")

    async def callback(self, interaction: discord.Interaction) -> None:
        await send_link(interaction)


class OverviewButton(discord.ui.Button):
    def __init__(self):
        super().__init__(style=discord.ButtonStyle.secondary, label="Mein Konto", emoji="🌸", custom_id="clyve:account:overview")

    async def callback(self, interaction: discord.Interaction) -> None:
        await show_overview(interaction)


class PanelView(discord.ui.View):
    """Customer panel (/setup panel). Persistent buttons + links."""

    def __init__(self, site: str):
        super().__init__(timeout=None)
        self.add_item(OverviewButton())
        self.add_item(LinkAccountButton())
        if site:
            self.add_item(link_button("Ticket erstellen", site + "/konto/tickets/neu", "🎫"))
            self.add_item(link_button("Website", site, "🌐"))


class UnlinkConfirm(discord.ui.View):
    def __init__(self, kind: str):
        super().__init__(timeout=60)
        self.kind = kind

    @discord.ui.button(label="Ja, trennen", style=discord.ButtonStyle.danger)
    async def yes(self, interaction: discord.Interaction, _: discord.ui.Button) -> None:
        bot = bot_of(interaction)
        try:
            await bot.api.unlink(interaction.user.id, self.kind)
        except ApiError as e:
            return await interaction.response.edit_message(content=f"⚠️ {e.message}", embed=None, view=None)
        if self.kind == "customer" and isinstance(interaction.user, discord.Member):
            await bot.set_customer_role(interaction.user, False)
        await interaction.response.edit_message(content="✅ Verbindung getrennt.", embed=None, view=None)

    @discord.ui.button(label="Abbrechen", style=discord.ButtonStyle.secondary)
    async def no(self, interaction: discord.Interaction, _: discord.ui.Button) -> None:
        await interaction.response.edit_message(content="Abgebrochen.", embed=None, view=None)


# ---------- cog ----------

@app_commands.guild_only()
@app_commands.default_permissions(manage_messages=True)
class TeamGroup(app_commands.Group, name="team", description="Team-Konto mit dem Staff-Bereich verbinden"):
    @app_commands.command(name="verknuepfen", description="Verbindet dein Discord mit deinem Team-Konto im Staff-Bereich")
    async def link(self, interaction: discord.Interaction) -> None:
        await send_link(interaction, "staff")

    @app_commands.command(name="trennen", description="Trennt dein Discord von deinem Team-Konto")
    async def unlink(self, interaction: discord.Interaction) -> None:
        await reply(interaction, "Team-Konto wirklich von Discord trennen?", view=UnlinkConfirm("staff"))

    @app_commands.command(name="status", description="Zeigt, mit welchem Team-Konto du verbunden bist")
    async def status(self, interaction: discord.Interaction) -> None:
        bot = bot_of(interaction)
        try:
            data = await bot.api.member(interaction.user.id)
        except ApiError as e:
            return await api_error(interaction, e)
        s = data.get("staff")
        await reply(interaction, f"✅ Verbunden mit **{s['name']}** ({'Admin' if s['role'] == 'admin' else 'Mitarbeiter'})." if s
                    else "❌ Nicht verbunden – nutze `/team verknuepfen`.")


class AccountCog(commands.Cog):
    def __init__(self, bot):
        self.bot = bot
        bot.tree.add_command(TeamGroup())

    @app_commands.command(name="konto", description="Übersicht deines Kundenkontos: Tickets, Dienste, Rechnungen")
    async def konto(self, interaction: discord.Interaction) -> None:
        await show_overview(interaction)

    @app_commands.command(name="verknuepfen", description="Verbindet dein Discord mit deinem Kundenkonto auf der Website")
    async def verknuepfen(self, interaction: discord.Interaction) -> None:
        await send_link(interaction)

    @app_commands.command(name="trennen", description="Trennt dein Discord von deinem Kundenkonto")
    async def trennen(self, interaction: discord.Interaction) -> None:
        await reply(interaction, "Kundenkonto wirklich von Discord trennen? Du verlierst die Rolle **Kunde**.", view=UnlinkConfirm("customer"))

    @app_commands.command(name="ticket", description="Support-Ticket erstellen oder deine offenen Tickets sehen")
    async def ticket(self, interaction: discord.Interaction) -> None:
        bot = self.bot
        site = bot.site_url
        try:
            data = await bot.api.member(interaction.user.id)
        except ApiError as e:
            return await api_error(interaction, e)
        c = data.get("customer")
        e = embed("🎫 Support")
        v = discord.ui.View()
        if not bot.site.get("tickets_enabled", True):
            e.description = "Support-Tickets sind gerade deaktiviert. Schreib uns bitte im Kunden-Chat."
            e.color = BAD
            return await reply(interaction, embed=e)
        e.description = ("Tickets laufen über die Website – so geht nichts verloren und du hast den ganzen Verlauf im Kundenbereich. "
                         "Wenn dein Discord verknüpft ist, schicken wir dir hier eine Nachricht, sobald wir antworten.")
        v.add_item(link_button("Neues Ticket", site + "/konto/tickets/neu", "✍️"))
        if c:
            tickets = c.get("tickets") or []
            e.add_field(name=f"Deine offenen Tickets ({len(tickets)})", value="\n".join(
                f"{TICKET_ICONS.get(t['status'], '•')} [#{t['id']} {clip(t['subject'], 60)}]({t['url']}) · {t['status_label']}" for t in tickets
            ) or "Keine offenen Tickets.", inline=False)
            e.color = OK if not tickets else COLOR
            v.add_item(link_button("Alle Tickets", c["links"]["tickets"], "📂"))
        else:
            v.add_item(LinkAccountButton())
        await reply(interaction, embed=e, view=v)
