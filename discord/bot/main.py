#!/usr/bin/env python3
"""Clyve.dev Discord bot – rules gate, customer role, account overview, tickets and staff tools,
kept in sync with the website through its bot API.

    cp discord/bot/.env.example discord/bot/.env   # fill in
    pip install -r discord/bot/requirements.txt
    python3 discord/bot/main.py
"""
from __future__ import annotations

import logging
import sys
from pathlib import Path
from typing import Optional

sys.path.insert(0, str(Path(__file__).resolve().parent))

import discord  # noqa: E402
from discord.ext import commands  # noqa: E402

from api import ApiError, ClyveAPI  # noqa: E402
from common import State, find_channel, find_role, log  # noqa: E402
from config import Config  # noqa: E402


class ClyveBot(commands.Bot):
    def __init__(self, cfg: Config):
        intents = discord.Intents.default()
        intents.members = True  # role sync – enable "Server Members Intent" in the Developer Portal
        super().__init__(command_prefix=commands.when_mentioned, intents=intents, help_command=None,
                         allowed_mentions=discord.AllowedMentions.none())
        self.cfg = cfg
        self.api = ClyveAPI(cfg.api_url, cfg.api_token)
        self.state = State(cfg.state_file)
        self.site: dict = {}

    # ---------- lifecycle ----------
    async def setup_hook(self) -> None:
        await self.api.start()
        try:
            self.site = await self.api.ping()
            log.info("Website verbunden: %s (%s)", self.site.get("name"), self.site.get("site_url"))
        except ApiError as e:
            log.error("Website-API nicht erreichbar: %s – läuft trotzdem weiter und versucht es erneut.", e.message)

        from account import AccountCog
        from gate import GateCog
        from staff import StaffCog
        from sync import SyncCog

        for cog in (GateCog(self), AccountCog(self), StaffCog(self), SyncCog(self)):
            await self.add_cog(cog)

        guild = discord.Object(id=self.cfg.guild_id)
        self.tree.copy_global_to(guild=guild)
        self.tree.clear_commands(guild=None)
        await self.tree.sync(guild=guild)
        await self.tree.sync()  # removes stale global commands
        log.info("Slash-Befehle synchronisiert.")

    async def close(self) -> None:
        await self.api.close()
        await super().close()

    async def on_ready(self) -> None:
        log.info("Eingeloggt als %s (%s)", self.user, self.user.id if self.user else "?")
        if not self.guild:
            log.error("Server %s nicht gefunden – ist der Bot eingeladen und GUILD_ID richtig?", self.cfg.guild_id)

    # ---------- lookups ----------
    @property
    def guild(self) -> Optional[discord.Guild]:
        return self.get_guild(self.cfg.guild_id)

    @property
    def site_url(self) -> str:
        return str(self.site.get("site_url") or self.cfg.api_url)

    def member_role(self) -> Optional[discord.Role]:
        return find_role(self.guild, self.cfg.member_role_id, self.cfg.member_role) if self.guild else None

    def customer_role(self) -> Optional[discord.Role]:
        return find_role(self.guild, self.cfg.customer_role_id, self.cfg.customer_role) if self.guild else None

    def ticket_channel(self) -> Optional[discord.TextChannel]:
        return find_channel(self.guild, self.cfg.ticket_channel_id, self.cfg.ticket_channel) if self.guild else None

    def log_channel(self) -> Optional[discord.TextChannel]:
        return find_channel(self.guild, self.cfg.log_channel_id, self.cfg.log_channel) if self.guild else None

    async def get_member(self, user_id: int) -> Optional[discord.Member]:
        guild = self.guild
        if not guild:
            return None
        member = guild.get_member(user_id)
        if member:
            return member
        try:
            return await guild.fetch_member(user_id)
        except (discord.NotFound, discord.HTTPException):
            return None

    def accepted_rules(self, member: discord.Member) -> bool:
        role = self.member_role()
        return role is None or role in member.roles

    async def set_customer_role(self, member: discord.Member, linked: bool, force: bool = False) -> bool:
        """Gives/removes the customer role. Customers only get it after accepting the rules. Returns True if changed."""
        role = self.customer_role()
        if not role:
            log.warning("Kunden-Rolle „%s“ nicht gefunden", self.cfg.customer_role)
            return False
        try:
            if linked and self.accepted_rules(member) and role not in member.roles:
                await member.add_roles(role, reason="Kundenkonto auf der Website verknüpft")
                return True
            if not linked and (force or self.cfg.remove_unlinked) and role in member.roles:
                await member.remove_roles(role, reason="Kein verknüpftes Kundenkonto auf der Website")
                return True
        except discord.Forbidden:
            log.error("Keine Rechte für Rolle „%s“ – Bot-Rolle über die Kunden-Rolle ziehen.", role.name)
        except discord.HTTPException as e:
            log.warning("Rolle %s für %s: %s", role.name, member, e)
        return False

    async def audit(self, text: str) -> None:
        """Short note in the mod log channel (who did what via the bot)."""
        channel = self.log_channel()
        if channel:
            try:
                await channel.send(text, allowed_mentions=discord.AllowedMentions.none())
            except discord.HTTPException:
                pass


def main() -> None:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)-7s %(name)s: %(message)s")
    logging.getLogger("discord.gateway").setLevel(logging.WARNING)
    cfg = Config.load()
    ClyveBot(cfg).run(cfg.token, log_handler=None)


if __name__ == "__main__":
    main()
