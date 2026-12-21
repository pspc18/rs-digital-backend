import asyncio
import math
import os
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


class EdgeTTSVoiceProvider(VoiceProvider):
    """Natural neural TTS voiceover using Microsoft Edge-TTS (no GPU required)."""

    def synthesize(self, text: str, output_path: str, context: dict[str, Any]) -> dict[str, Any]:
        import edge_tts

        lang = str(context.get("primary_language", "en")).lower()
        is_hindi = lang.startswith("hi") or any(
            w in text.lower() for w in ("hai", "mein", "sardi", "garmi", "aaj hi", "chal rahi", "chunein")
        )
        voice = "hi-IN-SwaraNeural" if is_hindi else "en-US-AriaNeural"
        voice = str(context.get("voice_name") or voice)

        mp3_path = output_path if output_path.endswith(".mp3") else os.path.splitext(output_path)[0] + ".mp3"

        async def _run() -> None:
            communicate = edge_tts.Communicate(text, voice)
            await communicate.save(mp3_path)

        asyncio.run(_run())

        duration = float(context.get("duration_seconds", 30.0))
        srt_content = build_srt_from_text(text, duration)
        return {
            "provider": "edge_tts",
            "voice": voice,
            "duration_seconds": duration,
            "mime_type": "audio/mpeg",
            "output_path": mp3_path,
            "srt_content": srt_content,
        }


class LocalWaveVoiceProvider(VoiceProvider):
    """Offline fallback WAV audio track + SRT subtitles."""

    def synthesize(self, text: str, output_path: str, context: dict[str, Any]) -> dict[str, Any]:
        duration = float(context.get("duration_seconds", 5.0))
        sample_rate = 22050
        num_samples = int(duration * sample_rate)

        with wave.open(output_path, "w") as wav_file:
            wav_file.setnchannels(1)
            wav_file.setsampwidth(2)
            wav_file.setframerate(sample_rate)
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


class SafeNeuralVoiceProvider(VoiceProvider):
    """Tries Edge-TTS for natural speech and falls back to local WAV if network/TTS fails."""

    def synthesize(self, text: str, output_path: str, context: dict[str, Any]) -> dict[str, Any]:
        try:
            return EdgeTTSVoiceProvider().synthesize(text, output_path, context)
        except Exception as exc:
            res = LocalWaveVoiceProvider().synthesize(text, output_path, context)
            res["tts_warning"] = f"{type(exc).__name__}: {exc}"
            return res


def get_voice_provider(name: str | None = None) -> VoiceProvider:
    if name == "local_tts":
        return LocalWaveVoiceProvider()
    return SafeNeuralVoiceProvider()
