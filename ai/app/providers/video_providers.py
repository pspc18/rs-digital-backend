import os
import shutil
import subprocess
import time
from typing import Any
import httpx

from app.core.config import settings
from app.providers.base import VideoProvider


class GeminiVeoVideoProvider(VideoProvider):
    """
    Generates true AI video using the official Google GenAI SDK (Veo).
    Requires a paid Google AI Studio API key (`AIza...` with Tier 1+ billing).
    Falls back to FFmpegSlideshowVideoProvider if key is missing or Veo returns an error.
    """

    def assemble(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        api_key = settings.active_gemini_key
        if not api_key:
            return FFmpegSlideshowVideoProvider().assemble(context, output_path)

        business_name = str(context.get("business_name") or "Brand")
        category = str(context.get("category") or "Business")
        user_prompt = str(context.get("prompt") or context.get("headline") or "")
        offer = str(context.get("promotion_text") or "")
        script = str(context.get("script_text") or "")

        veo_prompt = (
            f"Vertical 9:16 high-energy Instagram Reels promotional ad for '{business_name}' ({category}). "
            f"{user_prompt}. "
            + (f"Offer/Headline: {offer}. " if offer else "")
            + (f"Voiceover/Script: {script}. " if script else "")
            + "Dynamic camera movement, crisp commercial lighting, upbeat background music, clean bold text overlays in center safe zone."
        ).strip()

        try:
            from google import genai
            from google.genai import types

            client = genai.Client(api_key=api_key)
            operation = client.models.generate_videos(
                model=settings.gemini_video_model,
                prompt=veo_prompt,
                config=types.GenerateVideosConfig(
                    aspect_ratio="9:16",
                    person_generation="allow_adult",
                ),
            )

            for _ in range(36):
                if operation.done:
                    break
                time.sleep(10)
                operation = client.operations.get(operation)

            if not operation.done or not operation.response or not operation.response.generated_videos:
                raise RuntimeError("Veo operation did not return a generated video.")

            generated_video = operation.response.generated_videos[0]
            client.files.download(file=generated_video.video)
            generated_video.video.save(output_path)

            return {
                "provider": "gemini_veo",
                "model": settings.gemini_video_model,
                "duration_seconds": 8,
                "mime_type": "video/mp4",
                "output_path": output_path,
            }
        except Exception as exc:
            fallback = FFmpegSlideshowVideoProvider().assemble(context, output_path)
            fallback["veo_warning"] = f"{type(exc).__name__}: {exc}"
            return fallback


class FFmpegSlideshowVideoProvider(VideoProvider):
    """
    Assembles a dynamic 30-second promotional MP4 ad video using FFmpeg:
    - Ken Burns smooth zoom motion per scene
    - Natural spoken voiceover audio track (AAC)
    - 1080x1920 vertical Reels/Shorts format
    """

    def assemble(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        image_paths: list[str] = context.get("image_paths") or []
        if not image_paths and context.get("image_path"):
            image_paths = [context["image_path"]]

        audio_path = context.get("audio_path")
        duration = int(context.get("duration_seconds", 30))

        if not shutil.which("ffmpeg"):
            raise RuntimeError("FFmpeg binary is not installed in this environment.")

        if not image_paths:
            raise ValueError("At least one image_path is required to assemble promotional video.")

        per_scene = max(2.0, duration / len(image_paths))
        fps = 24
        frames_per_scene = int(per_scene * fps)
        work_dir = os.path.dirname(output_path)

        clip_paths: list[str] = []
        for idx, img in enumerate(image_paths):
            clip_path = os.path.join(work_dir, f"clip_{idx}.mp4")
            zoom_expr = "min(zoom+0.0012,1.12)" if idx % 2 == 0 else "if(eq(on,1),1.12,max(1.0,zoom-0.0012))"
            vf = (
                f"scale=1280:2276:force_original_aspect_ratio=increase,"
                f"crop=1280:2276,"
                f"zoompan=z='{zoom_expr}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':"
                f"d={frames_per_scene}:s=1080x1920:fps={fps},format=yuv420p"
            )
            subprocess.run(
                [
                    "ffmpeg", "-y",
                    "-loop", "1",
                    "-i", img,
                    "-vf", vf,
                    "-t", f"{per_scene:.2f}",
                    "-c:v", "libx264",
                    "-preset", "ultrafast",
                    "-an",
                    clip_path,
                ],
                check=True,
                capture_output=True,
                text=True,
                timeout=120,
            )
            clip_paths.append(clip_path)

        concat_file = os.path.join(work_dir, "clips.txt")
        with open(concat_file, "w", encoding="utf-8") as f:
            for cp in clip_paths:
                safe_cp = cp.replace("'", "'\\''")
                f.write(f"file '{safe_cp}'\n")

        cmd = ["ffmpeg", "-y", "-f", "concat", "-safe", "0", "-i", concat_file]
        if audio_path and os.path.isfile(audio_path):
            cmd.extend(["-i", audio_path, "-c:a", "aac", "-b:a", "128k"])

        cmd.extend([
            "-t", str(duration),
            "-c:v", "copy",
            "-movflags", "+faststart",
            output_path,
        ])

        subprocess.run(cmd, check=True, capture_output=True, text=True, timeout=180)

        return {
            "provider": "ffmpeg_dynamic_ad",
            "duration_seconds": duration,
            "scenes_count": len(image_paths),
            "mime_type": "video/mp4",
            "output_path": output_path,
        }


def get_video_provider(name: str | None = None) -> VideoProvider:
    if (name or settings.ai_default_video_provider) == "gemini_veo" and settings.active_gemini_key:
        return GeminiVeoVideoProvider()
    return FFmpegSlideshowVideoProvider()
