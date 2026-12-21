import shutil
import subprocess
from typing import Any

from app.providers.base import VideoProvider


class FFmpegSlideshowVideoProvider(VideoProvider):
    """Assembles a promotional MP4 video using FFmpeg from an image + optional audio."""

    def assemble(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        image_path = context.get("image_path")
        audio_path = context.get("audio_path")
        duration = int(context.get("duration_seconds", 5))

        if not shutil.which("ffmpeg"):
            raise RuntimeError("FFmpeg binary is not installed in this environment.")

        if not image_path:
            raise ValueError("image_path is required to assemble promotional video.")

        cmd = [
            "ffmpeg",
            "-y",
            "-loop", "1",
            "-i", image_path,
        ]
        if audio_path:
            cmd.extend(["-i", audio_path, "-shortest"])

        cmd.extend([
            "-t", str(duration),
            "-vf", "scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2,format=yuv420p",
            "-c:v", "libx264",
            "-preset", "veryfast",
            "-movflags", "+faststart",
            output_path,
        ])

        subprocess.run(cmd, check=True, capture_output=True, text=True, timeout=180)

        return {
            "provider": "ffmpeg_slideshow",
            "duration_seconds": duration,
            "mime_type": "video/mp4",
            "output_path": output_path,
        }


def get_video_provider(name: str | None = None) -> VideoProvider:
    return FFmpegSlideshowVideoProvider()
