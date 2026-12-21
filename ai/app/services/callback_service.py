import json
from typing import Any
import httpx

from app.core.security import compute_hmac_signature


def send_laravel_callback(callback_url: str, payload: dict[str, Any]) -> None:
    raw = json.dumps(payload, separators=(",", ":")).encode("utf-8")
    signature = compute_hmac_signature(raw)

    with httpx.Client(timeout=15.0) as client:
        response = client.post(
            callback_url,
            content=raw,
            headers={
                "Content-Type": "application/json",
                "X-Internal-Signature": signature,
            },
        )
        response.raise_for_status()
