import os
from typing import Any
from PIL import Image

from app.core.config import settings
from app.providers.image_providers import get_image_provider
from app.providers.text_providers import get_text_provider
from app.providers.video_providers import get_video_provider
from app.providers.voice_providers import get_voice_provider
from app.services.callback_service import send_laravel_callback
from app.services.storage_service import StorageService
from app.workers.celery_app import celery_app


def _job_dir(job_uuid: str) -> str:
    path = os.path.join(settings.tmp_dir, job_uuid)
    os.makedirs(path, exist_ok=True)
    return path


def _complete_and_callback(
    callback_url: str,
    job_uuid: str,
    status: str,
    output: dict[str, Any] | None = None,
    error: str | None = None,
) -> dict[str, Any]:
    payload = {
        "job_uuid": job_uuid,
        "status": status,
        "progress": 100 if status == "completed" else 0,
        "output": output or {},
        "error_message": error,
    }
    if callback_url:
        try:
            send_laravel_callback(callback_url, payload)
        except Exception:
            pass
    return payload


@celery_app.task(bind=True, max_retries=3, default_retry_delay=15)
def process_generation_job(self, job_data: dict[str, Any]) -> dict[str, Any]:
    job_uuid = job_data["job_uuid"]
    business_uuid = job_data["business_uuid"]
    job_type = job_data["job_type"]
    callback_url = job_data.get("callback_url", "")
    provider_name = job_data.get("provider")
    payload = job_data.get("payload", {})

    storage = StorageService()
    work_dir = _job_dir(job_uuid)

    try:
        if job_type == "text":
            result = get_text_provider(provider_name).generate(payload)
            return _complete_and_callback(callback_url, job_uuid, "completed", result)

        if job_type == "poster":
            text_out = get_text_provider(provider_name).generate(payload)
            scenes = text_out.get("scenes") or []
            poster_payload = {
                **payload,
                "headline": (scenes[0].get("headline") if scenes else None) or payload.get("headline"),
                "promotion_text": (scenes[0].get("subtext") if scenes else None) or payload.get("promotion_text"),
                "cta": (scenes[0].get("cta") if scenes else None) or "Learn More",
            }
            out_file = os.path.join(work_dir, "poster.png")
            meta = get_image_provider(provider_name).generate_poster(poster_payload, out_file)
            uploaded = storage.upload_file(
                out_file,
                f"businesses/{business_uuid}/generated/{job_uuid}/poster.png",
                "image/png",
            )
            meta["asset"] = uploaded
            meta["caption"] = text_out.get("caption")
            meta["hashtags"] = text_out.get("hashtags")
            return _complete_and_callback(callback_url, job_uuid, "completed", meta)

        if job_type == "voiceover":
            out_file = os.path.join(work_dir, "voiceover.wav")
            script = str(payload.get("script_text") or payload.get("prompt") or "Promotional message.")
            meta = get_voice_provider(provider_name).synthesize(script, out_file, payload)
            uploaded = storage.upload_file(
                out_file,
                f"businesses/{business_uuid}/generated/{job_uuid}/voiceover.wav",
                "audio/wav",
            )
            meta["asset"] = uploaded
            return _complete_and_callback(callback_url, job_uuid, "completed", meta)

        if job_type == "video":
            duration = int(payload.get("duration_seconds", 30))
            text_out = get_text_provider(provider_name).generate(payload)
            scenes = text_out.get("scenes") or [
                {"headline": payload.get("headline", "Special Offer"), "subtext": payload.get("promotion_text", ""), "cta": "Learn More"}
            ]

            image_paths: list[str] = []
            img_provider = get_image_provider()
            for idx, scene in enumerate(scenes):
                frame_file = os.path.join(work_dir, f"frame_{idx}.png")
                img_provider.generate_poster(
                    {
                        **payload,
                        "width": 1080,
                        "height": 1920,
                        "headline": scene.get("headline") or payload.get("headline"),
                        "promotion_text": scene.get("subtext") or payload.get("promotion_text"),
                        "cta": scene.get("cta") or "Learn More",
                    },
                    frame_file,
                )
                image_paths.append(frame_file)

            audio_file = os.path.join(work_dir, "voiceover.wav")
            script = str(text_out.get("script_text") or payload.get("prompt") or "Promotional video.")
            get_voice_provider().synthesize(script, audio_file, {"duration_seconds": duration})

            video_file = os.path.join(work_dir, "promo.mp4")
            meta = get_video_provider(provider_name).assemble(
                {**payload, "image_paths": image_paths, "audio_path": audio_file, "duration_seconds": duration},
                video_file,
            )
            uploaded = storage.upload_file(
                video_file,
                f"businesses/{business_uuid}/generated/{job_uuid}/promo.mp4",
                "video/mp4",
            )
            meta["asset"] = uploaded
            meta["caption"] = text_out.get("caption")
            meta["hashtags"] = text_out.get("hashtags")
            meta["script_text"] = script
            return _complete_and_callback(callback_url, job_uuid, "completed", meta)

        if job_type == "resize":
            src = payload["source_path"]
            w = int(payload.get("width", 1080))
            h = int(payload.get("height", 1350))
            out_file = os.path.join(work_dir, f"resized_{w}x{h}.png")
            with Image.open(src) as im:
                im.resize((w, h)).save(out_file, format="PNG")
            uploaded = storage.upload_file(
                out_file,
                f"businesses/{business_uuid}/generated/{job_uuid}/resized_{w}x{h}.png",
                "image/png",
            )
            return _complete_and_callback(callback_url, job_uuid, "completed", {"asset": uploaded, "width": w, "height": h})

        raise ValueError(f"Unsupported job_type: {job_type}")

    except Exception as exc:
        if self.request.retries < self.max_retries:
            raise self.retry(exc=exc)
        return _complete_and_callback(callback_url, job_uuid, "failed", error=str(exc))
