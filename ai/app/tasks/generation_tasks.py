import os
from typing import Any
import httpx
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


def _download_reference_images(urls: list[str], work_dir: str) -> list[str]:
    local_paths: list[str] = []
    for idx, url in enumerate(urls[:6]):
        try:
            dest = os.path.join(work_dir, f"ref_{idx}.jpg")
            with httpx.Client(timeout=20.0, follow_redirects=True) as client:
                r = client.get(url)
                r.raise_for_status()
                with open(dest, "wb") as f:
                    f.write(r.content)
            local_paths.append(dest)
        except Exception:
            pass
    return local_paths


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
    ref_images = _download_reference_images(payload.get("media_urls") or [], work_dir)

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
                "cta": (scenes[0].get("cta") if scenes else None) or "Shop Now",
                "background_image_path": ref_images[0] if ref_images else None,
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
            out_file = os.path.join(work_dir, "voiceover.mp3")
            script = str(payload.get("script_text") or payload.get("prompt") or "Promotional message.")
            meta = get_voice_provider(provider_name).synthesize(script, out_file, payload)
            actual_path = meta.get("output_path", out_file)
            mime = meta.get("mime_type", "audio/mpeg")
            ext = "mp3" if mime == "audio/mpeg" else "wav"
            uploaded = storage.upload_file(
                actual_path,
                f"businesses/{business_uuid}/generated/{job_uuid}/voiceover.{ext}",
                mime,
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
                bg_path = ref_images[idx % len(ref_images)] if ref_images else None
                img_provider.generate_poster(
                    {
                        **payload,
                        "width": 1080,
                        "height": 1920,
                        "headline": scene.get("headline") or payload.get("headline"),
                        "promotion_text": scene.get("subtext") or payload.get("promotion_text"),
                        "cta": scene.get("cta") or "Learn More",
                        "background_image_path": bg_path,
                    },
                    frame_file,
                )
                image_paths.append(frame_file)

            audio_file = os.path.join(work_dir, "voiceover.mp3")
            script = str(text_out.get("script_text") or payload.get("prompt") or "Promotional video.")
            voice_meta = get_voice_provider().synthesize(
                script,
                audio_file,
                {**payload, "duration_seconds": duration},
            )
            actual_audio = voice_meta.get("output_path", audio_file)

            video_file = os.path.join(work_dir, "promo.mp4")
            meta = get_video_provider(provider_name).assemble(
                {**payload, "image_paths": image_paths, "audio_path": actual_audio, "duration_seconds": duration},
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
            meta["voice_provider"] = voice_meta.get("provider")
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
