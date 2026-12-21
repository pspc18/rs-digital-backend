import json
from typing import Any
import httpx

from app.core.config import settings
from app.providers.base import TextProvider


class TemplateTextProvider(TextProvider):
    """Offline fallback generator when GOOGLE_AI_API_KEY is not configured."""

    def generate(self, context: dict[str, Any]) -> dict[str, Any]:
        business_name = context.get("business_name", "Our Brand")
        category = context.get("category", "Business")
        tone = context.get("brand_tone", "professional")
        prompt = context.get("prompt") or context.get("headline") or ""
        offer = context.get("promotion_text", "")
        audience = context.get("target_audience", "valued customers")
        location = context.get("location", "")

        loc_tag = f" in {location}" if location else ""
        offer_line = f"\n\nSpecial Offer: {offer}" if offer else ""
        subject = prompt or f"{business_name} {category}"

        caption = (
            f"[{tone.title()}] {subject}{loc_tag}! "
            f"Crafted for {audience} by {business_name}.{offer_line}"
        )

        hashtags = [
            f"#{business_name.replace(' ', '')}",
            f"#{category.replace(' ', '').replace('&', '')}",
            "#Promo",
            "#Marketing",
        ]
        if location:
            hashtags.append(f"#{location.replace(' ', '')}")

        scenes = [
            {"headline": business_name.upper(), "subtext": f"Welcome to {business_name}{loc_tag}", "cta": "Watch Now"},
            {"headline": subject[:60], "subtext": f"Built for {audience}", "cta": "Discover More"},
            {"headline": offer or "Premium Quality", "subtext": f"Trusted {category} experts", "cta": "Limited Time"},
            {"headline": "Why Choose Us?", "subtext": "Fast, reliable & customer-first", "cta": "Book Today"},
            {"headline": "Act Now!", "subtext": f"Visit {business_name} today", "cta": "Contact Us"},
        ]

        script = " ".join(f"{s['headline']}. {s['subtext']}." for s in scenes)

        return {
            "provider": "template",
            "caption": caption,
            "hashtags": hashtags,
            "script_text": script,
            "scenes": scenes,
            "content_ideas": [
                f"30s spotlight: {subject}",
                f"Customer story at {business_name}",
                f"Behind the scenes: {category}",
            ],
        }


class GeminiTextProvider(TextProvider):
    """Google Gemini API adapter for marketing copy, banners, and 30s video scripts."""

    def generate(self, context: dict[str, Any]) -> dict[str, Any]:
        api_key = settings.active_gemini_key
        if not api_key:
            return TemplateTextProvider().generate(context)

        system_instruction = (
            "You are an expert social media marketing strategist. "
            "Return ONLY valid JSON with keys: "
            "caption (string), hashtags (array of 5-8 hashtag strings), "
            "script_text (string, ~75 words paced for a 30-second promotional video), "
            "scenes (array of exactly 5 objects, each with keys: headline (max 45 chars), subtext (max 80 chars), cta (max 25 chars)), "
            "content_ideas (array of 3 strings)."
        )

        user_prompt = (
            "Generate social media marketing content tailored to this business and user prompt:\n"
            + json.dumps(context, ensure_ascii=False)
        )

        url = (
            f"https://generativelanguage.googleapis.com/v1beta/models/"
            f"{settings.gemini_text_model}:generateContent?key={api_key}"
        )

        try:
            response = httpx.post(
                url,
                json={
                    "system_instruction": {"parts": [{"text": system_instruction}]},
                    "contents": [{"role": "user", "parts": [{"text": user_prompt}]}],
                    "generationConfig": {
                        "temperature": 0.7,
                        "responseMimeType": "application/json",
                    },
                },
                timeout=30.0,
            )
            response.raise_for_status()
            body = response.json()
            raw_text = body["candidates"][0]["content"]["parts"][0]["text"]
            data = json.loads(raw_text)
            data["provider"] = "gemini"
            return data
        except Exception as exc:
            # Graceful fallback so video/banner generation still succeeds if Gemini key/quota fails
            fallback = TemplateTextProvider().generate(context)
            fallback["gemini_warning"] = f"{type(exc).__name__}: {exc}"
            return fallback


def get_text_provider(name: str | None = None) -> TextProvider:
    if settings.active_gemini_key:
        return GeminiTextProvider()
    return TemplateTextProvider()
