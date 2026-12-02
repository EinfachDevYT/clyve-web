"""Settings from environment variables (or discord/bot/.env)."""
import os
from dataclasses import dataclass
from pathlib import Path

HERE = Path(__file__).resolve().parent


def load_env(file: Path = HERE / ".env") -> None:
    """Tiny .env reader: KEY=value lines, # comments. Real environment variables win."""
    if not file.is_file():
        return
    for line in file.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        value = value.strip().strip('"').strip("'")
        os.environ.setdefault(key.strip(), value)


def _int(name: str, default: int = 0) -> int:
    raw = os.environ.get(name, "").strip()
    return int(raw) if raw.isdigit() else default


def _bool(name: str, default: bool) -> bool:
    raw = os.environ.get(name, "").strip().lower()
    return default if raw == "" else raw in ("1", "true", "yes", "ja", "on")


@dataclass(frozen=True)
class Config:
    token: str
    guild_id: int
    api_url: str
    api_token: str
    # roles: by ID, otherwise by name (names match discord/server.py)
    member_role_id: int
    member_role: str
    customer_role_id: int
    customer_role: str
    ping_roles: tuple
    # channels: by ID, otherwise by name
    rules_channel_id: int
    rules_channel: str
    ticket_channel_id: int
    ticket_channel: str
    log_channel_id: int
    log_channel: str
    poll_seconds: int
    sync_minutes: int
    remove_unlinked: bool
    state_file: Path

    @classmethod
    def load(cls) -> "Config":
        load_env()
        missing = [k for k in ("DISCORD_TOKEN", "GUILD_ID", "CLYVE_API_URL", "CLYVE_API_TOKEN") if not os.environ.get(k)]
        if missing:
            raise SystemExit("Fehlende Einstellungen: " + ", ".join(missing) + " – siehe discord/bot/.env.example")
        return cls(
            token=os.environ["DISCORD_TOKEN"].strip(),
            guild_id=_int("GUILD_ID"),
            api_url=os.environ["CLYVE_API_URL"].strip().rstrip("/"),
            api_token=os.environ["CLYVE_API_TOKEN"].strip(),
            member_role_id=_int("MEMBER_ROLE_ID"),
            member_role=os.environ.get("MEMBER_ROLE", "Mitglied"),
            customer_role_id=_int("CUSTOMER_ROLE_ID"),
            customer_role=os.environ.get("CUSTOMER_ROLE", "Kunde"),
            ping_roles=tuple(x.strip() for x in os.environ.get("PING_ROLES", "Devlog-Ping,Release-Ping,News-Ping").split(",") if x.strip()),
            rules_channel_id=_int("RULES_CHANNEL_ID"),
            rules_channel=os.environ.get("RULES_CHANNEL", "📜・regeln"),
            ticket_channel_id=_int("TICKET_CHANNEL_ID"),
            ticket_channel=os.environ.get("TICKET_CHANNEL", "🎫・tickets"),
            log_channel_id=_int("LOG_CHANNEL_ID"),
            log_channel=os.environ.get("LOG_CHANNEL", "🛡️・mod-log"),
            poll_seconds=max(3, _int("POLL_SECONDS", 10)),
            sync_minutes=max(5, _int("SYNC_MINUTES", 15)),
            remove_unlinked=_bool("REMOVE_UNLINKED_CUSTOMERS", True),
            state_file=Path(os.environ.get("STATE_FILE", str(HERE / "state.json"))),
        )
