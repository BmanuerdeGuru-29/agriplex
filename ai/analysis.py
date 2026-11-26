"""Offline image analysis for Agriplex (no network, no model downloads).

Two checks, both based on colour statistics computed with Pillow + NumPy:

* grade_produce(): separates the produce from the background and measures
  colour uniformity and the share of dark / brown blemish pixels, then maps
  that to an Agriplex grade (A, B, C).
* diagnose_leaf(): separates leaf tissue and measures healthy green,
  yellowing (chlorosis), brown/black lesions (necrosis) and pale powdery
  patches, then suggests the most likely problem types for the crop.

These are screening aids, not lab diagnoses. Results always carry
confidence "low" and say so; the Claude backend (claude_backend.py) gives
a much better assessment when it is configured.
"""

from __future__ import annotations

import io
from dataclasses import dataclass

import numpy as np
from PIL import Image, ImageDraw, ImageOps

MAX_SIDE = 512  # analysis resolution; plenty for colour statistics


class ImageError(ValueError):
    """The bytes are not a usable image."""


def load_image(data: bytes) -> Image.Image:
    try:
        img = Image.open(io.BytesIO(data))
        img = ImageOps.exif_transpose(img)  # respect phone camera orientation
        img = img.convert("RGB")
    except Exception as exc:  # Pillow raises several types for bad input
        raise ImageError("Could not read the image. Upload a JPEG, PNG or WebP photo.") from exc
    if min(img.size) < 64:
        raise ImageError("The image is too small to analyse. Use a photo at least 64 pixels across.")
    img.thumbnail((MAX_SIDE, MAX_SIDE))
    return img


@dataclass
class Channels:
    h: np.ndarray  # hue 0-360
    s: np.ndarray  # saturation 0-1
    v: np.ndarray  # value 0-1


def hsv(img: Image.Image) -> Channels:
    arr = np.asarray(img.convert("HSV"), dtype=np.float32)
    return Channels(h=arr[..., 0] * (360.0 / 255.0), s=arr[..., 1] / 255.0, v=arr[..., 2] / 255.0)


def _pct(mask: np.ndarray, within: np.ndarray) -> float:
    total = int(within.sum())
    return 0.0 if total == 0 else round(100.0 * float((mask & within).sum()) / total, 1)


def _circular_std(hue_deg: np.ndarray) -> float:
    """Spread of hue values in degrees, treating hue as an angle."""
    if hue_deg.size == 0:
        return 0.0
    rad = np.deg2rad(hue_deg)
    r = float(np.hypot(np.cos(rad).mean(), np.sin(rad).mean()))
    r = min(max(r, 1e-9), 1.0)
    return float(np.rad2deg(np.sqrt(-2.0 * np.log(r))))


# ---------------------------------------------------------------------------
# Produce grading
# ---------------------------------------------------------------------------

def grade_produce(data: bytes, crop: str = "") -> dict:
    img = load_image(data)
    c = hsv(img)

    # Foreground: reasonably saturated, not blown-out white, not black shadow.
    produce = (c.s > 0.22) & (c.v > 0.12)
    coverage = 100.0 * float(produce.mean())
    if coverage < 8:
        return {
            "method": "heuristic",
            "grade": None,
            "score": None,
            "confidence": "low",
            "summary": "Couldn't find the produce in this photo. Photograph it close up, in daylight, filling most of the frame.",
            "metrics": {"produce_coverage_pct": round(coverage, 1)},
            "defects": [],
        }

    # Blemishes: dark patches, or dull brown tissue, inside the produce area.
    dark = c.v < 0.30
    brown = (c.h >= 15) & (c.h <= 45) & (c.s > 0.25) & (c.v < 0.50)
    blemish_pct = _pct(dark | brown, produce)

    # Colour uniformity: spread of hue across the produce (ripeness / mixing).
    hue_spread = _circular_std(c.h[produce])

    # Pale or washed-out patches (bruising, sunscald, immature areas).
    pale_pct = _pct((c.s < 0.30) & (c.v > 0.75), produce)

    score = 100.0
    score -= min(blemish_pct * 2.2, 55)          # blemishes weigh most
    score -= min(max(hue_spread - 12, 0) * 0.9, 25)  # uneven colour
    score -= min(pale_pct * 0.8, 15)
    score = int(round(max(0.0, min(100.0, score))))
    grade = "A" if score >= 80 else ("B" if score >= 60 else "C")

    defects = []
    if blemish_pct >= 4:
        defects.append(f"Dark or brown blemishes on about {blemish_pct:.0f}% of the visible produce")
    if hue_spread >= 25:
        defects.append("Uneven colour: mixed ripeness or mixed varieties")
    if pale_pct >= 8:
        defects.append(f"Pale or washed-out patches on about {pale_pct:.0f}% of the surface")

    summary = {
        "A": "Looks uniform with few visible blemishes.",
        "B": "Generally sound, with some blemishes or uneven colour.",
        "C": "Noticeable blemishes or very uneven colour.",
    }[grade]

    return {
        "method": "heuristic",
        "grade": grade,
        "score": score,
        "confidence": "low",
        "summary": summary + " Automatic colour check only; confirm by inspection.",
        "metrics": {
            "produce_coverage_pct": round(coverage, 1),
            "blemish_pct": blemish_pct,
            "hue_spread_deg": round(hue_spread, 1),
            "pale_pct": pale_pct,
        },
        "defects": defects,
    }


# ---------------------------------------------------------------------------
# Leaf disease screening
# ---------------------------------------------------------------------------

# Likely causes by symptom for crops common in Zimbabwe. Kept short and general.
CROP_HINTS = {
    "tomato": {
        "necrosis": ["Early blight (Alternaria)", "Late blight (Phytophthora)", "Bacterial spot"],
        "chlorosis": ["Nitrogen or magnesium deficiency", "Tomato yellow leaf curl virus", "Red spider mite damage"],
        "powdery": ["Powdery mildew"],
    },
    "potato": {
        "necrosis": ["Late blight (Phytophthora)", "Early blight (Alternaria)"],
        "chlorosis": ["Nitrogen deficiency", "Potato virus (leafroll / PVY)"],
        "powdery": ["Powdery mildew"],
    },
    "maize": {
        "necrosis": ["Northern corn leaf blight", "Grey leaf spot", "Fall armyworm feeding damage"],
        "chlorosis": ["Nitrogen deficiency", "Maize streak virus", "Waterlogging stress"],
        "powdery": ["Downy mildew"],
    },
    "beans": {
        "necrosis": ["Angular leaf spot", "Anthracnose", "Bean rust"],
        "chlorosis": ["Bean common mosaic virus", "Nitrogen deficiency"],
        "powdery": ["Powdery mildew"],
    },
    "cabbage": {
        "necrosis": ["Black rot (Xanthomonas)", "Alternaria leaf spot"],
        "chlorosis": ["Nutrient deficiency", "Aphid infestation"],
        "powdery": ["Downy mildew"],
    },
}
CROP_ALIASES = {"sugar beans": "beans", "rape (covo)": "cabbage", "covo": "cabbage", "green mealies": "maize"}
GENERIC_HINTS = {
    "necrosis": ["Fungal or bacterial leaf spot / blight"],
    "chlorosis": ["Nutrient deficiency (often nitrogen)", "Virus infection", "Water stress or root damage"],
    "powdery": ["Powdery or downy mildew"],
}
ACTIONS = {
    "necrosis": [
        "Remove and destroy badly affected leaves; don't compost them.",
        "Avoid overhead watering and water early in the day so leaves dry quickly.",
        "Improve spacing and airflow; rotate away from the same crop family next season.",
        "If spots are spreading quickly, ask your Agritex officer or agro-dealer about a registered fungicide or copper spray for this crop.",
    ],
    "chlorosis": [
        "Check soil moisture and drainage first; both drought and waterlogging cause yellowing.",
        "If older, lower leaves yellow first, a nitrogen top-dressing often helps.",
        "Check the undersides of leaves for aphids, whiteflies or mites, which spread viruses.",
        "Pull out plants with mottled, curled or stunted leaves early to limit virus spread.",
    ],
    "powdery": [
        "Remove the worst-affected leaves and improve airflow.",
        "Avoid excess nitrogen fertiliser, which encourages soft growth.",
        "Ask your Agritex officer or agro-dealer about a registered sulphur-based or other approved spray.",
    ],
}


def diagnose_leaf(data: bytes, crop: str = "") -> dict:
    img = load_image(data)
    c = hsv(img)

    green = (c.h >= 60) & (c.h <= 170) & (c.s > 0.20) & (c.v > 0.15)
    yellow = (c.h >= 40) & (c.h < 60) & (c.s > 0.30) & (c.v > 0.35)
    brown = (((c.h >= 5) & (c.h < 40) & (c.s > 0.25)) | (c.v < 0.22)) & (c.v < 0.55)
    powdery = (c.s < 0.18) & (c.v > 0.70)

    leaf_core = green | yellow
    if 100.0 * float(leaf_core.mean()) < 10:
        return {
            "method": "heuristic",
            "healthy": None,
            "confidence": "low",
            "summary": "Couldn't find a leaf in this photo. Photograph a single affected leaf close up, in daylight, against a plain background.",
            "metrics": {},
            "conditions": [],
            "actions": [],
        }

    # Count lesions and powder only inside the leaf outline (green/yellow
    # tissue with its holes filled), so background along the leaf edge
    # (soil, a white wall) doesn't count as disease. A light smoothing first
    # closes small gaps in the outline caused by JPEG noise.
    near_leaf = _fill_holes(_box_mean(leaf_core, 2) >= 0.5)
    leaf_area = leaf_core | ((brown | powdery) & near_leaf)

    pct = {
        "healthy_green_pct": _pct(green, leaf_area),
        "yellowing_pct": _pct(yellow, leaf_area),
        "lesion_pct": _pct(brown & near_leaf, leaf_area),
        "powdery_pct": _pct(powdery & near_leaf, leaf_area),
    }

    symptoms = []
    if pct["lesion_pct"] >= 6:
        symptoms.append(("necrosis", pct["lesion_pct"], f"Brown or dark lesions cover about {pct['lesion_pct']:.0f}% of the leaf"))
    if pct["yellowing_pct"] >= 12:
        symptoms.append(("chlorosis", pct["yellowing_pct"], f"Yellowing on about {pct['yellowing_pct']:.0f}% of the leaf"))
    if pct["powdery_pct"] >= 8:
        symptoms.append(("powdery", pct["powdery_pct"], f"Pale, powdery-looking patches on about {pct['powdery_pct']:.0f}% of the leaf"))
    symptoms.sort(key=lambda s: s[1], reverse=True)

    key = CROP_ALIASES.get(crop.strip().lower(), crop.strip().lower())
    hints = CROP_HINTS.get(key, GENERIC_HINTS)

    conditions, actions = [], []
    for kind, share, evidence in symptoms:
        likelihood = "possible" if share < 15 else "likely"
        for name in hints.get(kind, GENERIC_HINTS[kind]):
            conditions.append({"name": name, "likelihood": likelihood, "evidence": evidence})
        for a in ACTIONS[kind]:
            if a not in actions:
                actions.append(a)

    healthy = not symptoms
    summary = (
        "No obvious lesions, yellowing or powdery patches were found."
        if healthy
        else "Found " + "; ".join(s[2].lower() for s in symptoms) + "."
    )
    return {
        "method": "heuristic",
        "healthy": healthy,
        "confidence": "low",
        "summary": summary + " This is an automatic colour check, not a lab diagnosis.",
        "metrics": pct,
        "conditions": conditions[:6],
        "actions": actions or ["Keep monitoring; check new leaves and the undersides of leaves every few days."],
    }


def _fill_holes(mask: np.ndarray) -> np.ndarray:
    """Mask plus every region it fully encloses (flood-fills the outside from the border)."""
    h, w = mask.shape
    canvas = Image.fromarray(np.where(mask, 255, 0).astype(np.uint8)).convert("L").copy()
    step = 4
    border = [(x, 0) for x in range(0, w, step)] + [(x, h - 1) for x in range(0, w, step)] \
        + [(0, y) for y in range(0, h, step)] + [(w - 1, y) for y in range(0, h, step)]
    for xy in border:
        if canvas.getpixel(xy) == 0:
            ImageDraw.floodfill(canvas, xy, 128)
    return np.asarray(canvas) != 128


def _box_mean(mask: np.ndarray, radius: int) -> np.ndarray:
    """Share of True pixels in a square window around each pixel (NumPy only)."""
    m = mask.astype(np.int32)
    pad = np.pad(m, radius)
    cs = np.pad(pad.cumsum(0).cumsum(1), ((1, 0), (1, 0)))
    k = 2 * radius + 1
    window = cs[k:, k:] - cs[:-k, k:] - cs[k:, :-k] + cs[:-k, :-k]
    return window / float(k * k)
