import os
import textwrap
from typing import Any
from PIL import Image, ImageDraw, ImageFont, ImageOps

from app.core.config import settings
from app.providers.base import ImageProvider
from app.providers.prompt_builder import build_imagen_banner_prompt


def _load_font(size: int) -> ImageFont.FreeTypeFont | ImageFont.ImageFont:
    for path in (
        "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
        "/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf",
    ):
        try:
            return ImageFont.truetype(path, size=size)
        except Exception:
            pass
    try:
        return ImageFont.load_default(size=size)
    except TypeError:
        return ImageFont.load_default()


class PillowTemplatePosterProvider(ImageProvider):
    """
    Deterministic ad & poster composition using Pillow.
    Composites user-uploaded product/ad photos with gradient overlays, headlines, prices, and CTAs.
    """

    def generate_poster(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        width = int(context.get("width", 1080))
        height = int(context.get("height", 1080))

        brand_colors = context.get("brand_colors") or {}
        bg_color = brand_colors.get("primary", "#0F172A")
        accent_color = brand_colors.get("accent", "#38BDF8")
        text_color = brand_colors.get("text", "#F8FAFC")

        bg_image_path = context.get("background_image_path")
        if bg_image_path and os.path.isfile(bg_image_path):
            with Image.open(bg_image_path) as src:
                base = ImageOps.fit(src.convert("RGB"), (width, height), method=Image.Resampling.LANCZOS)
            overlay = Image.new("RGBA", (width, height), (0, 0, 0, 0))
            ov_draw = ImageDraw.Draw(overlay)
            # Top & bottom dark gradient scrims for crisp ad typography
            for y in range(height):
                if y < int(height * 0.28):
                    alpha = int(190 * (1 - y / (height * 0.28)))
                elif y > int(height * 0.45):
                    alpha = int(225 * ((y - height * 0.45) / (height * 0.55)))
                else:
                    alpha = 35
                ov_draw.line([(0, y), (width, y)], fill=(10, 15, 30, alpha))
            img = Image.alpha_composite(base.convert("RGBA"), overlay).convert("RGB")
        else:
            img = Image.new("RGB", (width, height), color=bg_color)

        draw = ImageDraw.Draw(img)

        # Top accent bar
        draw.rectangle([(0, 0), (width, 18)], fill=accent_color)

        margin = 64
        font_large = _load_font(56)
        font_medium = _load_font(36)
        font_small = _load_font(28)

        business_name = str(context.get("business_name", "RS Digital Brand")).upper()
        headline = str(context.get("headline") or context.get("product_name") or "Special Promotion")
        offer = str(context.get("promotion_text") or "")
        price = context.get("price")
        currency = str(context.get("currency") or "USD")
        cta = str(context.get("cta") or "Shop Now")

        # Top brand pill
        draw.rounded_rectangle(
            [(margin, margin), (min(width - margin, margin + 520), margin + 58)],
            radius=28,
            fill=(15, 23, 42),
            outline=accent_color,
            width=3,
        )
        draw.text((margin + 24, margin + 14), business_name[:28], fill=accent_color, font=font_small)

        # Lower-third ad headline & CTA block
        y_cursor = int(height * 0.54) if (bg_image_path and os.path.isfile(bg_image_path)) else (margin + 140)
        for line in textwrap.wrap(headline, width=22)[:3]:
            draw.text((margin, y_cursor), line, fill=text_color, font=font_large)
            y_cursor += 68

        if price is not None:
            price_label = f"{currency} {price}"
            draw.rounded_rectangle(
                [(margin, y_cursor + 16), (margin + 320, y_cursor + 88)],
                radius=18,
                fill=accent_color,
            )
            draw.text((margin + 28, y_cursor + 32), price_label, fill="#0F172A", font=font_medium)
            y_cursor += 108

        if offer:
            for line in textwrap.wrap(offer, width=36)[:3]:
                draw.text((margin, y_cursor + 10), line, fill=text_color, font=font_medium)
                y_cursor += 46

        # Footer CTA button
        draw.rounded_rectangle(
            [(margin, height - margin - 96), (width - margin, height - margin - 14)],
            radius=20,
            fill=accent_color,
        )
        draw.text((margin + 36, height - margin - 76), cta, fill="#0F172A", font=font_medium)

        img.save(output_path, format="PNG", optimize=True)

        return {
            "provider": "pillow_template",
            "width": width,
            "height": height,
            "mime_type": "image/png",
            "output_path": output_path,
        }


class GoogleImagenPosterProvider(ImageProvider):
    """Generates commercial ad banners via Google Imagen API (`google-genai` SDK) with Pillow fallback."""

    def generate_poster(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        api_key = settings.active_gemini_key
        if not api_key:
            return PillowTemplatePosterProvider().generate_poster(context, output_path)

        try:
            from google import genai
            from google.genai import types

            client = genai.Client(api_key=api_key)
            prompt = build_imagen_banner_prompt(context)
            result = client.models.generate_images(
                model=settings.gemini_image_model,
                prompt=prompt,
                config=types.GenerateImagesConfig(
                    number_of_images=1,
                    aspect_ratio="1:1",
                    person_generation="allow_adult",
                ),
            )
            generated_image = result.generated_images[0]
            generated_image.image.save(output_path)

            return {
                "provider": "gemini_imagen",
                "model": settings.gemini_image_model,
                "width": 1024,
                "height": 1024,
                "mime_type": "image/png",
                "output_path": output_path,
            }
        except Exception as exc:
            fallback = PillowTemplatePosterProvider().generate_poster(context, output_path)
            fallback["imagen_warning"] = f"{type(exc).__name__}: {exc}"
            return fallback


def get_image_provider(name: str | None = None) -> ImageProvider:
    if (name or settings.ai_default_image_provider) == "gemini_imagen" and settings.active_gemini_key:
        return GoogleImagenPosterProvider()
    return PillowTemplatePosterProvider()
