import math
import struct
import wave
from typing import Any

from app.providers.base import VoiceProvider


def build_srt_from_text(script_text: str, duration_seconds: float = 10.0) -> str:
    sentences = [s.strip() for s in script_text.replace("\n", ". ").split(".") if s.strip()]
    if not sentences:
        sentences = [script_text.strip() or "Promotional voiceover."]

    step = duration_seconds / len(sentences)
    lines: list[str] = []
    for idx, sentence in enumerate(sentences, start=1):
        start = (idx - 1) * step
        end = idx * step
        lines.append(f"{idx}")
        lines.append(f"{_fmt_ts(start)} --> {_fmt_ts(end)}")
        lines.append(sentence)
        lines.append("")
    return "\n".join(lines)


def _fmt_ts(seconds: float) -> str:
    ms = int((seconds % 1) * 1000)
    total_s = int(seconds)
    s = total_s % 60
    m = (total_s // 60) % 60
    h = total_s // 3600
    return f"{h:02d}:{m:02d}:{s:02d},{ms:03d}"


class LocalWaveVoiceProvider(VoiceProvider):
    """Generates a valid PCM WAV audio track + SRT subtitles without requiring GPU."""

    def synthesize(self, text: str, output_path: str, context: dict[str, Any]) -> dict[str, Any]:
        duration = float(context.get("duration_seconds", 5.0))
        sample_rate = 22050
        num_samples = int(duration * sample_rate)

        with wave.open(output_path, "w") as wav_file:
            wav_file.setnchannels(1)
            wav_file.setsampwidth(2)
            wav_file.setframerate(sample_rate)
            # Soft ambient tone (low volume) so FFmpeg muxing always has a valid audio stream
            frames = bytearray()
            for i in range(num_samples):
                val = int(400 * math.sin(2.0 * math.pi * 220.0 * i / sample_rate))
                frames.extend(struct.pack("<h", val))
            wav_file.writeframes(bytes(frames))

        srt_content = build_srt_from_text(text, duration)
        return {
            "provider": "local_tts",
            "duration_seconds": duration,
            "mime_type": "audio/wav",
            "output_path": output_path,
            "srt_content": srt_content,
        }


def get_voice_provider(name: str | None = None) -> VoiceProvider:
    return LocalWaveVoiceProvider()
