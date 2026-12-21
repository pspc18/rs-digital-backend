import hashlib
import hmac
from fastapi import Header, HTTPException, Request, status

from app.core.config import settings


def compute_hmac_signature(raw_body: bytes, secret: str | None = None) -> str:
    key = (secret or settings.ai_internal_secret).encode("utf-8")
    return hmac.new(key, raw_body, hashlib.sha256).hexdigest()


async def verify_internal_signature(
    request: Request,
    x_internal_signature: str | None = Header(default=None),
) -> None:
    if not x_internal_signature:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Missing X-Internal-Signature header",
        )

    body = await request.body()
    expected = compute_hmac_signature(body)
    if not hmac.compare_digest(expected, x_internal_signature):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Invalid X-Internal-Signature",
        )
