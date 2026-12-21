import os
import tempfile
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    app_env: str = "local"
    ai_internal_secret: str = "change_me_hmac_shared_secret_32chars_min"
    celery_broker_url: str = "redis://127.0.0.1:6379/1"
    celery_result_backend: str = "redis://127.0.0.1:6379/2"

    # Google Gemini API (Primary AI Provider)
    google_ai_api_key: str = ""
    gemini_api_key: str = ""
    gemini_text_model: str = "gemini-2.5-flash"
    gemini_image_model: str = "imagen-3.0-generate-002"
    gemini_video_model: str = "veo-2.0-generate-001"

    ai_default_text_provider: str = "gemini"
    ai_default_image_provider: str = "gemini_imagen"
    ai_default_video_provider: str = "gemini_veo"
    ai_default_voice_provider: str = "edge_tts"

    # S3-Compatible Storage
    aws_access_key_id: str = ""
    aws_secret_access_key: str = ""
    aws_default_region: str = "us-east-1"
    aws_bucket: str = "rs-digital-media"
    aws_endpoint: str = ""

    tmp_dir: str = os.path.join(tempfile.gettempdir(), "rs_digital_ai")

    @property
    def active_gemini_key(self) -> str:
        return self.google_ai_api_key or self.gemini_api_key


settings = Settings()
