"""Shared helpers: brand colours, embeds, persisted state, role/channel lookup."""
from __future__ import annotations

import json
import logging
from datetime import datetime, timezone
from pathlib import Path
from typing import TYPE_CHECKING, Optional

import discord

from api import ApiError

if TYPE_CHECKING:
    from main import ClyveBot

log = logging.getLogger("clyve")

COLOR = 0xA855F7
OK = 0x22C55E
WARN = 0xF59E0B
BAD = 0xEF4444
MUTED = 0x5F5578

TICKET_COLORS = {"open": WARN, "answered": COLOR, "closed": MUTED}
TICKET_ICONS = {"open": "🟠", "answered": "🟣", "closed": "⚫"}
SERVICE_ICONS = {"active": "🟢", "grace": "🟠", "overdue": "🟠", "expired": "🔴", "suspended": "🔴", "cancelled": "⚫"}


def embed(title: str | None = None, description: str | None = None, color: int = COLOR) -> discord.Embed:
    e = discord.Embed(title=title, description=description, color=color)
    e.set_footer(text="Clyve.dev")
    return e


def ts(value: str | None, style: str = "R") -> str:
    """'2026-12-02 19:40:55' (UTC, from the website) → Discord timestamp."""
    if not value:
        return "–"
    try:
        dt = datetime.strptime(value[:19], "%Y-%m-%d %H:%M:%S").replace(tzinfo=timezone.utc)
    except ValueError:
        try:
            dt = datetime.strptime(value[:10], "%Y-%m-%d").replace(tzinfo=timezone.utc)
            style = "D" if style == "R" else style
        except ValueError:
            return value
    return f"<t:{int(dt.timestamp())}:{style}>"


def date_de(value: str | None) -> str:
    if not value:
        return "–"
    try:
        return datetime.strptime(value[:10], "%Y-%m-%d").strftime("%d.%m.%Y")
    except ValueError:
        return value


def clip(text: str, limit: int) -> str:
    text = (text or "").strip()
    return text if len(text) <= limit else text[: limit - 1].rstrip() + "…"


def quote(text: str, limit: int = 900) -> str:
    return "\n".join("> " + line for line in clip(discord.utils.escape_mentions(text), limit).splitlines()) or "> …"


def link_button(label: str, url: str, emoji: str | None = None) -> discord.ui.Button:
    return discord.ui.Button(style=discord.ButtonStyle.link, label=label, url=url, emoji=emoji)


async def reply(interaction: discord.Interaction, content: str | None = None, *, embed: discord.Embed | None = None,
                view: discord.ui.View | None = None, ephemeral: bool = True) -> None:
    """Answers or follows up, whichever is possible."""
    kwargs = {"content": content, "ephemeral": ephemeral}
    if embed is not None:
        kwargs["embed"] = embed
    if view is not None:
        kwargs["view"] = view
    if interaction.response.is_done():
        await interaction.followup.send(**kwargs)
    else:
        await interaction.response.send_message(**kwargs)


async def api_error(interaction: discord.Interaction, e: ApiError) -> None:
    icon = "🔒" if e.status in (401, 403) else "⚠️"
    await reply(interaction, f"{icon} {e.message}")


class State:
    """Small JSON file: last processed website event and the Discord message of each ticket."""

    def __init__(self, path: Path):
        self.path = path
        self.data: dict = {"last_event_id": None, "tickets": {}}
        if path.is_file():
            try:
                self.data.update(json.loads(path.read_text(encoding="utf-8")))
            except (OSError, ValueError):
                log.warning("state file unreadable, starting fresh")

    def save(self) -> None:
        tmp = self.path.with_suffix(".tmp")
        tmp.write_text(json.dumps(self.data, indent=1), encoding="utf-8")
        tmp.replace(self.path)

    @property
    def last_event_id(self) -> Optional[int]:
        return self.data.get("last_event_id")

    @last_event_id.setter
    def last_event_id(self, value: int) -> None:
        self.data["last_event_id"] = value
        self.save()

    def ticket_message(self, ticket_id: int) -> Optional[dict]:
        return self.data["tickets"].get(str(ticket_id))

    def set_ticket_message(self, ticket_id: int, channel_id: int, message_id: int, thread_id: int | None) -> None:
        self.data["tickets"][str(ticket_id)] = {"channel": channel_id, "message": message_id, "thread": thread_id}
        # keep the file small: only the newest 500 tickets
        if len(self.data["tickets"]) > 500:
            for key in sorted(self.data["tickets"], key=int)[:-500]:
                del self.data["tickets"][key]
        self.save()


def find_role(guild: discord.Guild, role_id: int, name: str) -> Optional[discord.Role]:
    return (guild.get_role(role_id) if role_id else None) or discord.utils.get(guild.roles, name=name)


def find_channel(guild: discord.Guild, channel_id: int, name: str) -> Optional[discord.TextChannel]:
    ch = guild.get_channel(channel_id) if channel_id else None
    ch = ch or discord.utils.get(guild.text_channels, name=name)
    return ch if isinstance(ch, discord.TextChannel) else None


def bot_of(interaction: discord.Interaction) -> "ClyveBot":
    return interaction.client  # type: ignore[return-value]
