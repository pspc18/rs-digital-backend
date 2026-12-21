import json
import os
from unittest.mock import MagicMock, patch
from fastapi.testclient import TestClient

from app.core.security import compute_hmac_signature
from app.providers.image_providers import PillowTemplatePosterProvider
from app.providers.text_providers import TemplateTextProvider
from app.providers.voice_providers import LocalWaveVoiceProvider
from main import app


client = TestClient(app)


def test_health_endpoint():
    res = client.get("/health")
    assert res.status_code == 200
    assert res.json()["status"] == "healthy"


def test_internal_job_submission_requires_valid_hmac():
    payload = {
        "job_uuid": "job-123",
        "business_uuid": "biz-123",
        "job_type": "text",
        "idempotency_key": "idem-123",
        "callback_url": "http://api:8000/api/v1/internal/ai/callback",
        "payload": {"business_name": "Acme"},
    }
    res = client.post("/internal/jobs", json=payload)
    assert res.status_code == 401

    raw = json.dumps(payload).encode("utf-8")
    sig = compute_hmac_signature(raw)
    with patch("app.api.routes.process_generation_job.apply_async") as mock_apply:
        mock_apply.return_value = MagicMock(id="job-123")
        res = client.post(
            "/internal/jobs",
            content=raw,
            headers={"Content-Type": "application/json", "X-Internal-Signature": sig},
        )
        assert res.status_code == 200
        assert res.json()["queue"] == "ai-text"


def test_deterministic_text_poster_and_voice_providers(tmp_path):
    text_out = TemplateTextProvider().generate({
        "business_name": "Glow Spa",
        "category": "Wellness",
        "promotion_text": "20% off facials",
        "location": "Austin",
    })
    assert "Glow Spa" in text_out["caption"]
    assert len(text_out["hashtags"]) >= 3

    poster_path = str(tmp_path / "poster.png")
    poster_meta = PillowTemplatePosterProvider().generate_poster({
        "business_name": "Glow Spa",
        "headline": "Summer Glow Package",
        "price": "79.00",
        "currency": "USD",
    }, poster_path)
    assert os.path.exists(poster_path)
    assert poster_meta["width"] == 1080

    voice_path = str(tmp_path / "voice.wav")
    voice_meta = LocalWaveVoiceProvider().synthesize(
        "Welcome to Glow Spa. Book your session today.",
        voice_path,
        {"duration_seconds": 2.0},
    )
    assert os.path.exists(voice_path)
    assert "00:00:00,000 -->" in voice_meta["srt_content"]
