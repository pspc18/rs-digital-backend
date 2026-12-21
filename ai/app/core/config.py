import os
import tempfile
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    app_env: str = "local"
    ai_internal_secret: str = "change_me_hmac_shared_secret_32chars_min"
    celery_broker_url: str = "redis://127.0.0.1:6379/1"
    celery_result_backend: str = "redis://127.0.0.1:6379/2"

    # External AI Providers (optional; fallback to deterministic local providers)
    openai_api_key: str = ""
    anthropic_api_key: str = ""
    elevenlabs_api_key: str = ""
    ai_default_text_provider: str = "template"
    ai_default_image_provider: str = "pillow_template"
    ai_default_video_provider: str = "ffmpeg_slideshow"
    ai_default_voice_provider: str = "local_tts"

    # S3-Compatible Storage
    aws_access_key_id: str = ""
    aws_secret_access_key: str = ""
    aws_default_region: str = "us-east-1"
    aws_bucket: str = "rs-digital-media"
    aws_endpoint: str = ""

    tmp_dir: str = os.path.join(tempfile.gettempdir(), "rs_digital_ai")


settings = Settings()
