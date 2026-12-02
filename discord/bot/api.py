"""Client for the website's bot API (/api/v1/bot/…, see app/Controllers/Api/BotController.php)."""
from __future__ import annotations

import asyncio
import logging
from typing import Any, Optional

import aiohttp

log = logging.getLogger("clyve.api")


class ApiError(Exception):
    """The website refused or failed. `message` is German and safe to show to the user."""

    def __init__(self, status: int, code: str, message: str):
        super().__init__(message)
        self.status = status
        self.code = code
        self.message = message


class ClyveAPI:
    def __init__(self, base_url: str, token: str):
        self.base = base_url.rstrip("/") + "/api/v1/bot"
        self.token = token
        self.session: Optional[aiohttp.ClientSession] = None

    async def start(self) -> None:
        self.session = aiohttp.ClientSession(
            timeout=aiohttp.ClientTimeout(total=15),
            headers={"Authorization": f"Bearer {self.token}", "User-Agent": "clyve-discord-bot/1.0", "Accept": "application/json"},
        )

    async def close(self) -> None:
        if self.session:
            await self.session.close()

    async def _call(self, method: str, path: str, *, params: dict | None = None, json: dict | None = None,
                    actor: int | None = None) -> dict[str, Any]:
        assert self.session, "API not started"
        headers = {"X-Discord-User": str(actor)} if actor else {}
        params = {k: str(v) for k, v in (params or {}).items() if v is not None}
        for attempt in range(3):
            try:
                async with self.session.request(method, self.base + path, params=params, json=json, headers=headers) as res:
                    try:
                        data = await res.json(content_type=None)
                    except ValueError:
                        data = None
                    if not isinstance(data, dict):
                        raise ApiError(res.status, "bad_response", "Die Website hat unerwartet geantwortet.")
                    if res.status >= 400:
                        raise ApiError(res.status, str(data.get("code", "error")), str(data.get("message", "Fehler auf der Website.")))
                    return data
            except (aiohttp.ClientError, asyncio.TimeoutError) as e:
                if attempt == 2 or method != "GET":
                    log.warning("%s %s failed: %s", method, path, e)
                    raise ApiError(0, "unreachable", "Die Website ist gerade nicht erreichbar. Bitte versuch es gleich nochmal.") from e
                await asyncio.sleep(1.5 * (attempt + 1))
        raise ApiError(0, "unreachable", "Die Website ist gerade nicht erreichbar.")

    # ---- general ----
    async def ping(self) -> dict:
        return await self._call("GET", "/ping")

    async def events(self, after: int | None) -> dict:
        return await self._call("GET", "/events", params={"after": after})

    async def members(self) -> dict:
        return await self._call("GET", "/members")

    # ---- the member's own account ----
    async def member(self, discord_id: int) -> dict:
        return await self._call("GET", "/member", params={"discord_id": discord_id})

    async def link(self, discord_id: int, name: str, kind: str = "customer") -> dict:
        return await self._call("POST", "/link", json={"discord_id": str(discord_id), "discord_name": name, "type": kind})

    async def unlink(self, discord_id: int, kind: str = "customer") -> dict:
        return await self._call("POST", "/unlink", json={"discord_id": str(discord_id), "type": kind})

    # ---- staff (actor = Discord ID of the staff member clicking) ----
    async def search_customers(self, actor: int, q: str) -> list[dict]:
        return (await self._call("GET", "/staff/customers", params={"q": q}, actor=actor))["results"]

    async def customer(self, actor: int, *, customer_id: int | None = None, discord_id: int | None = None) -> dict:
        return (await self._call("GET", "/staff/customer", params={"id": customer_id, "discord_id": discord_id}, actor=actor))["customer"]

    async def customer_action(self, actor: int, customer_id: int, action: str) -> dict:
        return await self._call("POST", "/staff/customer/action", json={"customer_id": customer_id, "action": action}, actor=actor)

    async def tickets(self, actor: int, status: str = "active") -> list[dict]:
        return (await self._call("GET", "/staff/tickets", params={"status": status}, actor=actor))["tickets"]

    async def ticket(self, actor: int, ticket_id: int) -> dict:
        return (await self._call("GET", "/staff/ticket", params={"id": ticket_id}, actor=actor))["ticket"]

    async def ticket_reply(self, actor: int, ticket_id: int, body: str, close: bool = False) -> dict:
        return await self._call("POST", "/staff/ticket/reply", json={"id": ticket_id, "body": body, "close": close}, actor=actor)

    async def ticket_status(self, actor: int, ticket_id: int, status: str) -> dict:
        return await self._call("POST", "/staff/ticket/status", json={"id": ticket_id, "status": status}, actor=actor)
