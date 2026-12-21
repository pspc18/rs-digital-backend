import os
import shutil
import subprocess
from typing import Any

from app.providers.base import VideoProvider


class FFmpegSlideshowVideoProvider(VideoProvider):
    """Assembles a 30-second multi-scene promotional MP4 video using FFmpeg."""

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

        per_scene = max(1.0, duration / len(image_paths))
        concat_file = os.path.join(os.path.dirname(output_path), "scenes.txt")
        with open(concat_file, "w", encoding="utf-8") as f:
            for img in image_paths:
                safe_img = img.replace("'", "'\\''")
                f.write(f"file '{safe_img}'\n")
                f.write(f"duration {per_scene:.2f}\n")
            safe_last = image_paths[-1].replace("'", "'\\''")
            f.write(f"file '{safe_last}'\n")

        cmd = [
            "ffmpeg",
            "-y",
            "-f", "concat",
            "-safe", "0",
            "-i", concat_file,
        ]
        if audio_path:
            cmd.extend(["-i", audio_path, "-shortest"])

        cmd.extend([
            "-t", str(duration),
            "-vf", "scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2,format=yuv420p",
            "-c:v", "libx264",
            "-preset", "ultrafast",
            "-r", "24",
            "-movflags", "+faststart",
            output_path,
        ])

        subprocess.run(cmd, check=True, capture_output=True, text=True, timeout=180)

        return {
            "provider": "ffmpeg_slideshow",
            "duration_seconds": duration,
            "scenes_count": len(image_paths),
            "mime_type": "video/mp4",
            "output_path": output_path,
        }


def get_video_provider(name: str | None = None) -> VideoProvider:
    return FFmpegSlideshowVideoProvider()
