"""Rules gate: new members only see the start channels until they accept the rules.
Accepting gives the member role (and the customer role if their website account is linked) plus ping roles."""
from __future__ import annotations

import discord
from discord import app_commands
from discord.ext import commands

from account import LinkAccountButton, PanelView
from api import ApiError
from common import COLOR, OK, bot_of, embed, find_channel, link_button, log, reply

ACCEPT_ID = "clyve:rules:accept"


def rules_prompt() -> discord.Embed:
    e = embed("✅ Regeln akzeptieren", color=COLOR)
    e.description = ("Bitte lies dir die Regeln oben kurz durch. Mit einem Klick auf **Regeln akzeptieren** bestätigst du sie "
                     "und schaltest alle Kanäle frei.\n\n"
                     "🛠️ **Du bist Kunde?** Danach kannst du dein Website-Konto verknüpfen und bekommst automatisch die Rolle **Kunde** "
                     "mit Zugang zum Kunden-Chat.")
    return e


class RulesView(discord.ui.View):
    def __init__(self):
        super().__init__(timeout=None)

    @discord.ui.button(label="Regeln akzeptieren", emoji="✅", style=discord.ButtonStyle.success, custom_id=ACCEPT_ID)
    async def accept(self, interaction: discord.Interaction, _: discord.ui.Button) -> None:
        await accept_rules(interaction)


class PingSelect(discord.ui.Select):
    def __init__(self, roles: list[discord.Role], current: set[int] | None = None):
        options = [discord.SelectOption(label=r.name, value=str(r.id), default=bool(current and r.id in current),
                                        emoji={"Devlog-Ping": "📰", "Release-Ping": "🚀", "News-Ping": "📣"}.get(r.name, "🔔"))
                   for r in roles] or [discord.SelectOption(label="(keine Ping-Rollen eingerichtet)", value="0")]
        super().__init__(custom_id="clyve:pings", placeholder="🔔 Worüber möchtest du benachrichtigt werden?",
                         min_values=0, max_values=len(options), options=options)

    async def callback(self, interaction: discord.Interaction) -> None:
        bot = bot_of(interaction)
        member = interaction.user
        if not isinstance(member, discord.Member):
            return await reply(interaction, "Das geht nur auf dem Server.")
        chosen = {int(v) for v in self.values if v.isdigit()}
        roles = ping_roles(bot)
        add = [r for r in roles if r.id in chosen and r not in member.roles]
        remove = [r for r in roles if r.id not in chosen and r in member.roles]
        try:
            if add:
                await member.add_roles(*add, reason="Ping-Rollen gewählt")
            if remove:
                await member.remove_roles(*remove, reason="Ping-Rollen gewählt")
        except discord.Forbidden:
            return await reply(interaction, "⚠️ Ich darf diese Rollen gerade nicht vergeben.")
        names = ", ".join(r.name for r in roles if r.id in chosen) or "keine"
        await reply(interaction, f"🔔 Gespeichert – Benachrichtigungen: **{names}**")


class PingView(discord.ui.View):
    def __init__(self, roles: list[discord.Role], current: set[int] | None = None, persistent: bool = False):
        super().__init__(timeout=None if persistent else 600)
        self.add_item(PingSelect(roles, current))


def ping_roles(bot) -> list[discord.Role]:
    guild = bot.guild
    if not guild:
        return []
    return [r for r in (discord.utils.get(guild.roles, name=n) for n in bot.cfg.ping_roles) if r]


async def accept_rules(interaction: discord.Interaction) -> None:
    bot = bot_of(interaction)
    member = interaction.user
    if not isinstance(member, discord.Member):
        return await reply(interaction, "Das geht nur auf dem Server.")
    role = bot.member_role()
    if not role:
        log.error("Mitglieder-Rolle „%s“ fehlt – discord/setup.py ausführen oder MEMBER_ROLE setzen.", bot.cfg.member_role)
        return await reply(interaction, "⚠️ Hier fehlt noch etwas in der Einrichtung – das Team ist informiert.")

    await interaction.response.defer(ephemeral=True, thinking=True)
    already = role in member.roles
    if not already:
        try:
            await member.add_roles(role, reason="Regeln akzeptiert")
        except discord.Forbidden:
            log.error("Keine Rechte für Rolle „%s“ – Bot-Rolle darüber ziehen.", role.name)
            return await reply(interaction, "⚠️ Ich kann dir die Rolle gerade nicht geben – das Team ist informiert.")
        await bot.audit(f"✅ {member.mention} (`{member.id}`) hat die Regeln akzeptiert.")

    customer = None
    try:
        customer = (await bot.api.member(member.id)).get("customer")
    except ApiError as e:
        log.warning("member lookup after rules: %s", e.message)
    if customer:
        await bot.set_customer_role(member, True)

    e = embed("Willkommen bei Clyve.dev 🌸" if not already else "Du hast die Regeln schon akzeptiert ✅", color=OK)
    lines = ["Du hast jetzt Zugriff auf alle Community-Kanäle."]
    if customer:
        lines.append(f"🛠️ Wir haben dein Kundenkonto **{customer['number']}** erkannt – du hast die Rolle **Kunde**. "
                     "Mit `/konto` siehst du jederzeit deine Tickets, Dienste und Rechnungen.")
    else:
        lines.append("🛠️ **Du bist Kunde?** Verknüpfe jetzt dein Website-Konto, dann bekommst du die Rolle **Kunde** "
                     "und Benachrichtigungen zu deinen Tickets.")
    lines.append("🔔 Wähle unten, worüber wir dich anpingen dürfen (jederzeit änderbar mit `/pings`).")
    e.description = "\n\n".join(lines)

    roles = ping_roles(bot)
    view = PingView(roles, {r.id for r in member.roles})
    if not customer:
        view.add_item(LinkAccountButton())
    view.add_item(link_button("Website", bot.site_url, "🌐"))
    await reply(interaction, embed=e, view=view)


class GateCog(commands.Cog):
    def __init__(self, bot):
        self.bot = bot
        self._ensured = False
        bot.add_view(RulesView())
        bot.add_view(PanelView(""))  # routes the persistent account buttons
        bot.add_view(PingView([], persistent=True))

    async def ensure_rules_message(self, force: bool = False) -> str:
        guild = self.bot.guild
        channel = find_channel(guild, self.bot.cfg.rules_channel_id, self.bot.cfg.rules_channel) if guild else None
        if not channel:
            return f"Regel-Kanal „{self.bot.cfg.rules_channel}“ nicht gefunden (RULES_CHANNEL_ID setzen)."
        async for msg in channel.history(limit=50):
            if msg.author.id == self.bot.user.id and any(
                    getattr(c, "custom_id", None) == ACCEPT_ID for row in msg.components for c in getattr(row, "children", [])):
                if not force:
                    return f"Regel-Button ist schon in {channel.mention}."
                await msg.delete()
        await channel.send(embed=rules_prompt(), view=RulesView())
        return f"Regel-Button in {channel.mention} gepostet."

    @commands.Cog.listener()
    async def on_ready(self) -> None:
        if self._ensured:
            return
        self._ensured = True
        try:
            log.info(await self.ensure_rules_message())
        except discord.HTTPException as e:
            log.warning("Regel-Nachricht: %s", e)

    @app_commands.command(name="pings", description="Wähle, bei welchen Neuigkeiten du angepingt wirst")
    @app_commands.guild_only()
    async def pings(self, interaction: discord.Interaction) -> None:
        member = interaction.user
        if isinstance(member, discord.Member) and not self.bot.accepted_rules(member):
            return await reply(interaction, "Bitte akzeptiere zuerst die Regeln. 📜")
        current = {r.id for r in member.roles} if isinstance(member, discord.Member) else set()
        await reply(interaction, view=PingView(ping_roles(self.bot), current))

    setup = app_commands.Group(name="setup", description="Bot-Nachrichten einrichten", guild_only=True,
                               default_permissions=discord.Permissions(administrator=True))

    @setup.command(name="regeln", description="Postet den „Regeln akzeptieren“-Button (neu) im Regel-Kanal")
    async def setup_rules(self, interaction: discord.Interaction) -> None:
        await interaction.response.defer(ephemeral=True)
        await reply(interaction, "✅ " + await self.ensure_rules_message(force=True))

    @setup.command(name="panel", description="Postet das Kunden-Panel (Mein Konto, Verknüpfen, Ticket) in diesen Kanal")
    async def setup_panel(self, interaction: discord.Interaction) -> None:
        e = embed("🔐 Kundenbereich")
        e.description = ("**Mein Konto** – deine Tickets, Dienste und offenen Rechnungen auf einen Blick\n"
                         "**Konto verknüpfen** – Discord mit deinem Website-Konto verbinden, dafür gibt's die Rolle **Kunde**\n"
                         "**Ticket erstellen** – Support läuft über die Website, wir melden uns hier per Nachricht\n\n"
                         "Nur du siehst die Antworten des Bots. 🌸")
        await interaction.channel.send(embed=e, view=PanelView(self.bot.site_url))
        await reply(interaction, "✅ Panel gepostet.")

    @setup.command(name="sync", description="Gleicht die Kunden-Rollen sofort mit der Website ab")
    async def setup_sync(self, interaction: discord.Interaction) -> None:
        await interaction.response.defer(ephemeral=True, thinking=True)
        sync = self.bot.get_cog("SyncCog")
        added, removed = await sync.full_role_sync()
        await reply(interaction, f"✅ Abgleich fertig: {added} Rolle(n) vergeben, {removed} entfernt.")
