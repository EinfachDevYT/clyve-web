"""Keeps Discord in sync with the website: polls its event queue (links, tickets, closed accounts)
and regularly re-checks every customer role against the linked accounts."""
from __future__ import annotations

import discord
from discord.ext import commands, tasks

from api import ApiError
from common import COLOR, OK, clip, embed, link_button, log, quote
from staff import ticket_embed, ticket_view

TICKET_EVENTS = {"ticket.created", "ticket.customer_reply", "ticket.staff_reply", "ticket.status"}


class SyncCog(commands.Cog):
    def __init__(self, bot):
        self.bot = bot
        self.poll.change_interval(seconds=bot.cfg.poll_seconds)
        self.role_sync.change_interval(minutes=bot.cfg.sync_minutes)

    async def cog_load(self) -> None:
        self.poll.start()
        self.role_sync.start()

    def cog_unload(self) -> None:
        self.poll.cancel()
        self.role_sync.cancel()

    # ---------- event queue ----------

    @tasks.loop(seconds=10)
    async def poll(self) -> None:
        state = self.bot.state
        try:
            if state.last_event_id is None:
                # first start: begin with what happens from now on, don't replay history
                state.last_event_id = int((await self.bot.api.events(None))["last_id"])
                log.info("Ereignisse ab #%s", state.last_event_id)
                return
            data = await self.bot.api.events(state.last_event_id)
        except ApiError as e:
            log.warning("Ereignisse abrufen: %s", e.message)
            return
        for event in data["events"]:
            try:
                await self.handle(event["type"], event["data"])
            except Exception:  # one broken event must not block the queue
                log.exception("Ereignis #%s (%s) fehlgeschlagen", event["id"], event["type"])
            state.last_event_id = int(event["id"])

    @poll.before_loop
    async def _wait(self) -> None:
        await self.bot.wait_until_ready()

    async def handle(self, kind: str, d: dict) -> None:
        log.info("Ereignis %s %s", kind, {k: d.get(k) for k in ("ticket_id", "account_id", "status") if k in d})
        if kind == "link.customer":
            member = await self.bot.get_member(int(d["discord_id"]))
            if member:
                await self.bot.set_customer_role(member, True)
                rules_hint = "" if self.bot.accepted_rules(member) else \
                    "\n\n📜 Akzeptiere noch kurz die Regeln auf dem Server – dann bekommst du die Rolle **Kunde**."
                await self.dm(member, embed("✅ Konto verknüpft", f"Hey {d.get('name') or member.display_name}! Dein Discord ist jetzt mit deinem "
                                                                 f"Kundenkonto verbunden. Mit `/konto` siehst du deine Tickets, Dienste und Rechnungen."
                                                                 + rules_hint, OK))
        elif kind == "unlink.customer":
            member = await self.bot.get_member(int(d["discord_id"]))
            if member:
                await self.bot.set_customer_role(member, False, force=True)
        elif kind == "link.staff":
            member = await self.bot.get_member(int(d["discord_id"]))
            if member:
                await self.dm(member, embed("✅ Team-Konto verknüpft", "Du kannst jetzt `/kunde`, `/tickets` und die Ticket-Buttons nutzen – "
                                                                      "mit den Rechten deines Team-Kontos.", OK))
                await self.bot.audit(f"🔗 {member.mention} hat sein Team-Konto verknüpft ({d.get('role')}).")
        elif kind in TICKET_EVENTS:
            await self.ticket_post(kind, d)
            await self.notify_customer(kind, d)

    async def dm(self, user: discord.abc.User, e: discord.Embed, view: discord.ui.View | None = None) -> bool:
        try:
            await user.send(embed=e, view=view) if view else await user.send(embed=e)
            return True
        except discord.HTTPException:
            return False  # DMs closed

    # ---------- tickets in the team channel ----------

    async def ticket_post(self, kind: str, d: dict) -> None:
        channel = self.bot.ticket_channel()
        if not channel:
            return
        tid = int(d["ticket_id"])
        note = {
            "ticket.created": f"**Neues Ticket von {d['customer_name']}**\n{quote(d.get('excerpt') or '')}",
            "ticket.customer_reply": f"**💬 {d['customer_name']} hat geantwortet**\n{quote(d.get('excerpt') or '')}",
            "ticket.staff_reply": f"**↩️ {d.get('staff_name', 'Team')} hat geantwortet{' (via Discord)' if d.get('via') == 'discord' else ''}**\n{quote(d.get('excerpt') or '')}",
            "ticket.status": ("**🔒 Vom Kunden geschlossen**" if d.get("by_customer") else
                              f"**Status: {dict(open='🟠 offen', answered='🟣 beantwortet', closed='⚫ geschlossen').get(d['status'], d['status'])}** · {d.get('staff_name', '')}"),
        }[kind]
        categories = self.bot.site.get("categories") or {}
        main = ticket_embed(d, categories, note if kind != "ticket.staff_reply" else None)
        if kind == "ticket.staff_reply":
            main.description = f"Zuletzt beantwortet von **{d.get('staff_name', 'Team')}**"
        view = ticket_view(tid, d["status"], d.get("staff_url"))

        saved = self.bot.state.ticket_message(tid)
        message = thread = None
        if saved:
            try:
                message = await channel.fetch_message(saved["message"])
                thread = channel.guild.get_thread(saved["thread"]) if saved.get("thread") else None
                if saved.get("thread") and not thread:
                    thread = await channel.guild.fetch_channel(saved["thread"])
            except (discord.NotFound, discord.Forbidden):
                message = None
            except discord.HTTPException:
                pass

        if message is None:
            message = await channel.send(embed=main, view=view)
            try:
                thread = await message.create_thread(name=clip(f"#{tid} {d['subject']}", 95), auto_archive_duration=10080)
                if kind != "ticket.created":
                    await thread.send("_Ticket existierte schon vor dem Bot – ab hier wird der Verlauf gespiegelt._")
                await thread.send(note, allowed_mentions=discord.AllowedMentions.none())
            except discord.HTTPException as e:
                log.warning("Ticket-Thread #%s: %s", tid, e)
                thread = None
            self.bot.state.set_ticket_message(tid, channel.id, message.id, thread.id if thread else None)
            return

        await message.edit(embed=main, view=view)
        target = thread if isinstance(thread, discord.Thread) else None
        try:
            if target:
                if target.archived and d["status"] != "closed":
                    await target.edit(archived=False)
                await target.send(note, allowed_mentions=discord.AllowedMentions.none())
                if d["status"] == "closed":
                    await target.edit(archived=True)
            else:
                await message.reply(note, allowed_mentions=discord.AllowedMentions.none())
        except discord.HTTPException as e:
            log.warning("Ticket-Notiz #%s: %s", tid, e)

    # ---------- DMs to customers ----------

    async def notify_customer(self, kind: str, d: dict) -> None:
        if not d.get("discord_id") or not self.bot.site.get("dm_customers", True):
            return
        if kind == "ticket.staff_reply":
            e = embed(f"💬 Neue Antwort auf dein Ticket #{d['ticket_id']}", color=COLOR)
            e.description = f"**{clip(d['subject'], 200)}**\n\n{d.get('staff_name', 'Das Team')} schreibt:\n{quote(d.get('excerpt') or '', 1500)}"
            if d["status"] == "closed":
                e.description += "\n\n✅ Das Ticket wurde damit geschlossen. Antworte einfach auf der Website, falls noch etwas offen ist."
        elif kind == "ticket.status" and d["status"] == "closed" and not d.get("by_customer"):
            e = embed(f"✅ Ticket #{d['ticket_id']} geschlossen", f"**{clip(d['subject'], 200)}**\n\nFalls noch etwas offen ist, "
                                                                 "antworte einfach im Ticket – dann öffnen wir es wieder.", OK)
        else:
            return
        user = await self.bot.get_member(int(d["discord_id"])) or await self._user(int(d["discord_id"]))
        if user:
            v = discord.ui.View()
            v.add_item(link_button("Ticket öffnen", d["customer_url"], "🎫"))
            await self.dm(user, e, v)

    async def _user(self, uid: int):
        try:
            return await self.bot.fetch_user(uid)
        except discord.HTTPException:
            return None

    # ---------- periodic role sync ----------

    @tasks.loop(minutes=15)
    async def role_sync(self) -> None:
        try:
            self.bot.site = await self.bot.api.ping() or self.bot.site
        except ApiError:
            pass
        try:
            added, removed = await self.full_role_sync()
            if added or removed:
                log.info("Rollen-Abgleich: +%s / -%s", added, removed)
        except ApiError as e:
            log.warning("Rollen-Abgleich: %s", e.message)

    @role_sync.before_loop
    async def _wait_roles(self) -> None:
        await self.bot.wait_until_ready()

    async def full_role_sync(self) -> tuple[int, int]:
        guild = self.bot.guild
        role = self.bot.customer_role()
        if not guild or not role:
            return 0, 0
        if not guild.chunked:
            await guild.chunk()
        linked = {int(c["discord_id"]) for c in (await self.bot.api.members())["customers"]}
        added = removed = 0
        for member in guild.members:
            if member.bot:
                continue
            if member.id in linked and role not in member.roles:
                added += await self.bot.set_customer_role(member, True)
            elif member.id not in linked and role in member.roles:
                removed += await self.bot.set_customer_role(member, False)
        return added, removed
