"""Tests for the offline analysis and the HTTP service.

    python -m unittest discover -s ai -v

Uses synthetic images, so results are deterministic and no network is needed.
"""

from __future__ import annotations

import base64
import io
import json
import os
import random
import sys
import threading
import unittest
import urllib.error
import urllib.request

from PIL import Image, ImageDraw

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
os.environ["AGRIPLEX_AI_BACKEND"] = "heuristic"
os.environ.setdefault("AGRIPLEX_AI_PORT", "8097")

import analysis  # noqa: E402
import server  # noqa: E402


def jpeg(img: Image.Image) -> bytes:
    buf = io.BytesIO()
    img.save(buf, format="JPEG", quality=92)
    return buf.getvalue()


def tomatoes(blemishes: int = 0, mixed: bool = False, seed: int = 1) -> bytes:
    """White tray with red tomatoes; optional dark blemishes / green ones mixed in."""
    rnd = random.Random(seed)
    img = Image.new("RGB", (480, 360), (235, 235, 230))
    d = ImageDraw.Draw(img)
    for row in range(3):
        for col in range(4):
            x, y = 30 + col * 110, 25 + row * 110
            colour = (60, 150, 50) if mixed and (row + col) % 2 else (200, 30, 25)
            d.ellipse([x, y, x + 95, y + 95], fill=colour)
    for _ in range(blemishes):
        x, y = rnd.randint(40, 440), rnd.randint(35, 330)
        if img.getpixel((x, y))[0] > 150 or img.getpixel((x, y))[1] > 120:
            d.ellipse([x - 9, y - 9, x + 9, y + 9], fill=(60, 35, 15))
    return jpeg(img)


def leaf(lesions: int = 0, yellow: bool = False, powder: bool = False, seed: int = 2) -> bytes:
    rnd = random.Random(seed)
    img = Image.new("RGB", (400, 400), (240, 240, 240))
    d = ImageDraw.Draw(img)
    d.ellipse([60, 40, 340, 360], fill=(190, 185, 40) if yellow else (40, 140, 45))
    for _ in range(lesions):
        x, y = rnd.randint(110, 290), rnd.randint(90, 310)
        d.ellipse([x - 12, y - 12, x + 12, y + 12], fill=(90, 55, 20))
    if powder:
        for _ in range(30):
            x, y = rnd.randint(110, 290), rnd.randint(90, 310)
            d.ellipse([x - 10, y - 10, x + 10, y + 10], fill=(225, 230, 225))
    return jpeg(img)


class GradeTests(unittest.TestCase):
    def test_clean_uniform_tomatoes_grade_a(self):
        r = analysis.grade_produce(tomatoes(), "Tomato")
        self.assertEqual(r["grade"], "A", r)
        self.assertEqual(r["confidence"], "low")

    def test_blemished_tomatoes_grade_lower(self):
        clean = analysis.grade_produce(tomatoes())["score"]
        bad = analysis.grade_produce(tomatoes(blemishes=120))
        self.assertLess(bad["score"], clean)
        self.assertIn(bad["grade"], ("B", "C"))
        self.assertTrue(any("blemish" in d.lower() for d in bad["defects"]))

    def test_mixed_ripeness_penalised(self):
        r = analysis.grade_produce(tomatoes(mixed=True))
        self.assertTrue(any("uneven colour" in d.lower() for d in r["defects"]), r)
        self.assertNotEqual(r["grade"], "A")

    def test_no_produce_found(self):
        blank = jpeg(Image.new("RGB", (300, 300), (240, 240, 240)))
        r = analysis.grade_produce(blank)
        self.assertIsNone(r["grade"])

    def test_bad_image_rejected(self):
        with self.assertRaises(analysis.ImageError):
            analysis.grade_produce(b"not an image")


class DiagnoseTests(unittest.TestCase):
    def test_healthy_leaf(self):
        r = analysis.diagnose_leaf(leaf(), "Tomato")
        self.assertTrue(r["healthy"], r)

    def test_leaf_spots_suggest_blight_for_tomato(self):
        r = analysis.diagnose_leaf(leaf(lesions=40), "Tomato")
        self.assertFalse(r["healthy"])
        names = " ".join(c["name"] for c in r["conditions"])
        self.assertIn("blight", names.lower())
        self.assertTrue(r["actions"])

    def test_yellow_leaf_suggests_deficiency_for_maize(self):
        r = analysis.diagnose_leaf(leaf(yellow=True), "Maize")
        names = " ".join(c["name"] for c in r["conditions"]).lower()
        self.assertIn("nitrogen", names)

    def test_powdery_patches(self):
        r = analysis.diagnose_leaf(leaf(powder=True), "Beans")
        names = " ".join(c["name"] for c in r["conditions"]).lower()
        self.assertIn("mildew", names)

    def test_no_leaf_found(self):
        r = analysis.diagnose_leaf(jpeg(Image.new("RGB", (300, 300), (120, 80, 200))))
        self.assertIsNone(r["healthy"])


class ServiceTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.httpd = server.ThreadingHTTPServer(("127.0.0.1", 0), server.Handler)
        cls.base = f"http://127.0.0.1:{cls.httpd.server_address[1]}"
        threading.Thread(target=cls.httpd.serve_forever, daemon=True).start()

    @classmethod
    def tearDownClass(cls):
        cls.httpd.shutdown()

    def call(self, path, body=None, token=server.TOKEN):
        data = None if body is None else json.dumps(body).encode()
        req = urllib.request.Request(self.base + path, data=data, headers={"X-Agriplex-AI-Token": token, "Content-Type": "application/json"})
        try:
            with urllib.request.urlopen(req, timeout=10) as resp:
                return resp.status, json.loads(resp.read())
        except urllib.error.HTTPError as e:
            return e.code, json.loads(e.read())

    def test_health(self):
        code, body = self.call("/health")
        self.assertEqual((code, body["backend"]), (200, "heuristic"))

    def test_grade_endpoint(self):
        code, body = self.call("/grade", {"image_base64": base64.b64encode(tomatoes()).decode(), "crop": "Tomato"})
        self.assertEqual(code, 200)
        self.assertEqual(body["grade"], "A")

    def test_diagnose_endpoint(self):
        code, body = self.call("/diagnose", {"image_base64": base64.b64encode(leaf(lesions=40)).decode(), "crop": "Potato"})
        self.assertEqual(code, 200)
        self.assertFalse(body["healthy"])

    def test_requires_token(self):
        code, _ = self.call("/grade", {"image_base64": ""}, token="wrong")
        self.assertEqual(code, 401)

    def test_rejects_non_image(self):
        code, body = self.call("/grade", {"image_base64": base64.b64encode(b"hello").decode()})
        self.assertEqual(code, 422)
        self.assertIn("image", body["error"].lower())

    def test_rejects_bad_json(self):
        code, _ = self.call("/diagnose", {"nope": 1})
        self.assertEqual(code, 400)


if __name__ == "__main__":
    unittest.main()
