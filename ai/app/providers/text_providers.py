import json
from typing import Any
import httpx

from app.core.config import settings
from app.providers.base import TextProvider


class TemplateTextProvider(TextProvider):
    """Deterministic business-context text generator (used when no external LLM key is configured)."""

    def generate(self, context: dict[str, Any]) -> dict[str, Any]:
        business_name = context.get("business_name", "Our Brand")
        category = context.get("category", "Business")
        tone = context.get("brand_tone", "professional")
        objective = context.get("objective", "brand awareness")
        offer = context.get("promotion_text", "")
        audience = context.get("target_audience", "valued customers")
        location = context.get("location", "")
        product_name = context.get("product_name", "")

        subject = product_name or business_name
        loc_tag = f" in {location}" if location else ""
        offer_line = f"\n\nSpecial Offer: {offer}" if offer else ""

        caption = (
            f"[{tone.title()} | {objective.title()}] Discover {subject}{loc_tag}! "
            f"Tailored for {audience} looking for quality {category.lower()} solutions.{offer_line}"
        )

        hashtags = [
            f"#{business_name.replace(' ', '')}",
            f"#{category.replace(' ', '').replace('&', '')}",
            "#Marketing",
            "#SmallBusiness",
        ]
        if location:
            hashtags.append(f"#{location.replace(' ', '')}")

        script = (
            f"Hook: Looking for the best {category.lower()} experience{loc_tag}?\n"
            f"Body: At {business_name}, we help {audience} with {subject}.\n"
            f"CTA: Visit us today! {offer}"
        ).strip()

        return {
            "provider": "template",
            "caption": caption,
            "hashtags": hashtags,
            "script_text": script,
            "content_ideas": [
                f"Behind the scenes at {business_name}",
                f"Customer spotlight: Why {audience} choose {subject}",
                f"3 tips for getting the most out of {category.lower()}",
            ],
        }


class OpenAITextProvider(TextProvider):
    """External OpenAI Chat Completions adapter."""

    def generate(self, context: dict[str, Any]) -> dict[str, Any]:
        if not settings.openai_api_key:
            return TemplateTextProvider().generate(context)

        prompt = (
            "Generate a JSON object with keys: caption (string), hashtags (array of strings), "
            "script_text (string), content_ideas (array of 3 strings) for this business context:\n"
            + json.dumps(context)
        )

        response = httpx.post(
            "https://api.openai.com/v1/chat/completions",
            headers={"Authorization": f"Bearer {settings.openai_api_key}"},
            json={
                "model": "gpt-4o-mini",
                "response_format": {"type": "json_object"},
                "messages": [
                    {"role": "system", "content": "You are a social media marketing strategist."},
                    {"role": "user", "content": prompt},
                ],
                "temperature": 0.7,
            },
            timeout=30.0,
        )
        response.raise_for_status()
        data = json.loads(response.json()["choices"][0]["message"]["content"])
        data["provider"] = "openai"
        return data


def get_text_provider(name: str | None = None) -> TextProvider:
    selected = name or settings.ai_default_text_provider
    if selected == "openai" and settings.openai_api_key:
        return OpenAITextProvider()
    return TemplateTextProvider()
