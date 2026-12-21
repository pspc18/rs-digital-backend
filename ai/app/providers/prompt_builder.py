from typing import Any


def build_veo_ad_prompt(context: dict[str, Any]) -> str:
    business_name = str(context.get("business_name") or "Our Brand")
    category = str(context.get("category") or "Business")
    location = str(context.get("location") or "India")
    audience = str(context.get("target_audience") or "young shoppers")
    tone = str(context.get("brand_tone") or "high-energy, modern")
    offer = str(context.get("promotion_text") or context.get("prompt") or "Special Limited Time Offer")
    extra = str(context.get("prompt") or "")
    language = str(context.get("primary_language") or "hi").lower()

    voice_lang = "Energetic Hindi (Hinglish)" if language.startswith("hi") else "Energetic English"
    sample_vo = (
        f'"{business_name} par chal rahi hai zabardast sale — {offer}! Aaj hi visit karein aur apna favourite style chunein!"'
        if language.startswith("hi")
        else f'"Don\'t miss out at {business_name}! {offer}. Visit us today!"'
    )

    return (
        f"Vertical 9:16 {tone} Instagram Reels promotional ad for '{business_name}' ({category}) in {location}. "
        f"Target audience: {audience}. "
        f"Fast-paced, trendy commercial transitions, dynamic camera movement, crisp studio lighting, upbeat background music. "
        f"{extra}. "
        f'Clean bold text overlays positioned in the center safe zone: "{business_name.upper()}" and "{offer.upper()}". '
        f"{voice_lang} voiceover saying: {sample_vo}"
    ).strip()


def build_imagen_banner_prompt(context: dict[str, Any]) -> str:
    business_name = str(context.get("business_name") or "Our Brand")
    category = str(context.get("category") or "Business")
    tone = str(context.get("brand_tone") or "modern, luxury")
    offer = str(context.get("promotion_text") or context.get("prompt") or "Special Offer")
    extra = str(context.get("prompt") or "")

    return (
        f"High-converting commercial social media promotional banner for '{business_name}' ({category}). "
        f"Style: {tone}, vibrant studio photography, clean composition, premium lighting. "
        f"Theme: {offer}. {extra}. "
        f"Leave clean negative space for promotional typography."
    ).strip()
