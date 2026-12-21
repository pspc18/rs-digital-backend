from abc import ABC, abstractmethod
from typing import Any


class TextProvider(ABC):
    @abstractmethod
    def generate(self, context: dict[str, Any]) -> dict[str, Any]:
        """Generate caption, hashtags, content ideas, or video script."""


class ImageProvider(ABC):
    @abstractmethod
    def generate_poster(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        """Render a deterministic marketing poster with text, price, and branding."""


class VoiceProvider(ABC):
    @abstractmethod
    def synthesize(self, text: str, output_path: str, context: dict[str, Any]) -> dict[str, Any]:
        """Generate voiceover audio file and timing metadata."""


class VideoProvider(ABC):
    @abstractmethod
    def assemble(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        """Assemble promotional video with FFmpeg (images, audio, subtitles)."""
