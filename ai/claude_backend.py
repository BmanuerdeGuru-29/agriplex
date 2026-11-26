"""Claude vision backend for Agriplex (optional).

Used when the `anthropic` package is installed and credentials are available
(ANTHROPIC_API_KEY, or a profile from `ant auth login`). Otherwise the server
falls back to the offline analysis in analysis.py.

Each call sends one downscaled JPEG and asks for JSON that matches a schema
(structured outputs), so the PHP app always gets the same fields as the
offline backend.
"""

from __future__ import annotations

import base64
import io
import json
import os

from PIL import Image, ImageOps

from analysis import load_image

MODEL = os.environ.get("AGRIPLEX_AI_MODEL", "claude-opus-5-5")

GRADE_SCHEMA = {
    "type": "object",
    "properties": {
        "is_produce_photo": {"type": "boolean"},
        "produce_seen": {"type": "string"},
        "grade": {"type": "string", "enum": ["A", "B", "C", "unknown"]},
        "score": {"type": "integer"},
        "confidence": {"type": "string", "enum": ["low", "medium", "high"]},
        "summary": {"type": "string"},
        "defects": {"type": "array", "items": {"type": "string"}},
    },
    "required": ["is_produce_photo", "produce_seen", "grade", "score", "confidence", "summary", "defects"],
    "additionalProperties": False,
}

DIAGNOSIS_SCHEMA = {
    "type": "object",
    "properties": {
        "is_plant_photo": {"type": "boolean"},
        "crop_seen": {"type": "string"},
        "healthy": {"type": "boolean"},
        "confidence": {"type": "string", "enum": ["low", "medium", "high"]},
        "summary": {"type": "string"},
        "conditions": {
            "type": "array",
            "items": {
                "type": "object",
                "properties": {
                    "name": {"type": "string"},
                    "likelihood": {"type": "string", "enum": ["possible", "likely", "very likely"]},
                    "evidence": {"type": "string"},
                },
                "required": ["name", "likelihood", "evidence"],
                "additionalProperties": False,
            },
        },
        "actions": {"type": "array", "items": {"type": "string"}},
    },
    "required": ["is_plant_photo", "crop_seen", "healthy", "confidence", "summary", "conditions", "actions"],
    "additionalProperties": False,
}

SYSTEM = (
    "You assess photos for Agriplex, an agricultural marketplace in Zimbabwe used by smallholder farmers, "
    "co-operatives, buyers and transporters. Be practical and specific about what is visible in the photo. "
    "Say when the photo is unclear or not of the expected subject rather than guessing. "
    "Write in plain English a farmer can follow."
)

GRADE_PROMPT = (
    "Grade the produce in this photo for a trade between a farmer and a buyer.\n"
    "Crop stated by the user: {crop}.\n"
    "Agriplex grades: A = uniform size and colour, firm, clean, almost no blemishes; "
    "B = generally sound with some blemishes, minor bruising or mixed sizes; "
    "C = noticeable damage, rot, pests, or very uneven ripeness.\n"
    "Give a 0-100 score consistent with the grade (A 80-100, B 60-79, C below 60). "
    "If the photo does not show produce, set is_produce_photo false and grade 'unknown'. "
    "List each visible defect briefly."
)

DIAGNOSE_PROMPT = (
    "Screen this crop photo for pests, diseases or deficiencies.\n"
    "Crop stated by the user: {crop}.\n"
    "Name the most likely conditions with the visible evidence for each, most likely first. "
    "Give practical next steps suitable for a Zimbabwean smallholder, preferring cultural controls; "
    "when a chemical treatment may be needed, say to confirm a registered product with an Agritex "
    "extension officer or agro-dealer rather than naming doses. "
    "If the photo does not show a plant, set is_plant_photo false."
)


def available() -> bool:
    """True when the SDK is installed and a credential is configured."""
    try:
        import anthropic  # noqa: F401
    except ImportError:
        return False
    return bool(os.environ.get("ANTHROPIC_API_KEY") or os.environ.get("ANTHROPIC_AUTH_TOKEN")
                or os.environ.get("AGRIPLEX_AI_USE_PROFILE"))


def _jpeg_b64(data: bytes) -> str:
    load_image(data)  # validates the image and rejects tiny ones
    img = ImageOps.exif_transpose(Image.open(io.BytesIO(data))).convert("RGB")
    img.thumbnail((1024, 1024))  # enough detail for lesions, keeps tokens modest
    buf = io.BytesIO()
    img.save(buf, format="JPEG", quality=85)
    return base64.standard_b64encode(buf.getvalue()).decode("ascii")


def _ask(data: bytes, prompt: str, schema: dict) -> dict:
    import anthropic

    client = anthropic.Anthropic()
    response = client.beta.messages.create(
        model=MODEL,
        max_tokens=16000,
        system=SYSTEM,
        output_config={"effort": "medium", "format": {"type": "json_schema", "schema": schema}},
        # Server-side fallback: if the model declines, the API retries on a
        # suitable fallback model inside the same call.
        betas=["server-side-fallback-2026-07-01"],
        fallbacks="default",
        messages=[{
            "role": "user",
            "content": [
                {"type": "image", "source": {"type": "base64", "media_type": "image/jpeg", "data": _jpeg_b64(data)}},
                {"type": "text", "text": prompt},
            ],
        }],
    )
    if response.stop_reason == "refusal":
        raise RuntimeError("The AI model declined to assess this image.")
    text = next((b.text for b in response.content if b.type == "text"), None)
    if text is None:
        raise RuntimeError("The AI model returned no assessment.")
    return json.loads(text)


def grade_produce(data: bytes, crop: str = "") -> dict:
    r = _ask(data, GRADE_PROMPT.format(crop=crop or "not stated"), GRADE_SCHEMA)
    grade = r["grade"] if r["grade"] in ("A", "B", "C") and r["is_produce_photo"] else None
    return {
        "method": "claude",
        "model": MODEL,
        "grade": grade,
        "score": max(0, min(100, int(r["score"]))) if grade else None,
        "confidence": r["confidence"],
        "summary": r["summary"],
        "metrics": {"produce_seen": r["produce_seen"]},
        "defects": r["defects"],
    }


def diagnose_leaf(data: bytes, crop: str = "") -> dict:
    r = _ask(data, DIAGNOSE_PROMPT.format(crop=crop or "not stated"), DIAGNOSIS_SCHEMA)
    return {
        "method": "claude",
        "model": MODEL,
        "healthy": r["healthy"] if r["is_plant_photo"] else None,
        "confidence": r["confidence"],
        "summary": r["summary"],
        "metrics": {"crop_seen": r["crop_seen"]},
        "conditions": r["conditions"],
        "actions": r["actions"],
    }
