import textwrap
from typing import Any
from PIL import Image, ImageDraw, ImageFont

from app.providers.base import ImageProvider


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
    Deterministic poster composition using Pillow.
    Renders brand colors, headlines, product prices, and promotional badges accurately
    without relying on diffusion models for text rendering.
    """

    def generate_poster(self, context: dict[str, Any], output_path: str) -> dict[str, Any]:
        width = int(context.get("width", 1080))
        height = int(context.get("height", 1080))

        brand_colors = context.get("brand_colors") or {}
        bg_color = brand_colors.get("primary", "#0F172A")
        accent_color = brand_colors.get("accent", "#38BDF8")
        text_color = brand_colors.get("text", "#F8FAFC")

        img = Image.new("RGB", (width, height), color=bg_color)
        draw = ImageDraw.Draw(img)

        # Header accent bar
        draw.rectangle([(0, 0), (width, 24)], fill=accent_color)

        # Card container
        margin = 72
        draw.rounded_rectangle(
            [(margin, margin + 40), (width - margin, height - margin)],
            radius=32,
            outline=accent_color,
            width=4,
        )

        font_large = _load_font(54)
        font_medium = _load_font(36)
        font_small = _load_font(28)

        business_name = str(context.get("business_name", "RS Digital Brand")).upper()
        headline = str(context.get("headline") or context.get("product_name") or "Special Promotion")
        offer = str(context.get("promotion_text") or "")
        price = context.get("price")
        currency = str(context.get("currency") or "USD")
        cta = str(context.get("cta") or "Learn More Today")

        # Business badge
        draw.text((margin + 48, margin + 96), business_name, fill=accent_color, font=font_small)

        # Wrapped headline
        y_cursor = margin + 180
        for line in textwrap.wrap(headline, width=24)[:4]:
            draw.text((margin + 48, y_cursor), line, fill=text_color, font=font_large)
            y_cursor += 72

        # Price / Offer pill
        if price is not None:
            price_label = f"{currency} {price}"
            draw.rounded_rectangle(
                [(margin + 48, y_cursor + 32), (margin + 360, y_cursor + 112)],
                radius=20,
                fill=accent_color,
            )
            draw.text((margin + 76, y_cursor + 52), price_label, fill="#0F172A", font=font_medium)
            y_cursor += 140

        if offer:
            for line in textwrap.wrap(offer, width=36)[:3]:
                draw.text((margin + 48, y_cursor + 20), line, fill=text_color, font=font_medium)
                y_cursor += 48

        # Footer CTA
        draw.rounded_rectangle(
            [(margin + 48, height - margin - 130), (width - margin - 48, height - margin - 48)],
            radius=16,
            fill=accent_color,
        )
        draw.text((margin + 80, height - margin - 108), cta, fill="#0F172A", font=font_medium)

        img.save(output_path, format="PNG", optimize=True)

        return {
            "provider": "pillow_template",
            "width": width,
            "height": height,
            "mime_type": "image/png",
            "output_path": output_path,
        }


def get_image_provider(name: str | None = None) -> ImageProvider:
    return PillowTemplatePosterProvider()
