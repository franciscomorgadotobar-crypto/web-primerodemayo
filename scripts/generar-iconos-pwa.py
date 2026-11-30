"""Genera iconos PNG de la PWA a partir del logo institucional existente."""
from pathlib import Path
from PIL import Image, ImageOps

root = Path(__file__).resolve().parents[1]
src = Image.open(root / "img" / "logo.webp").convert("RGBA")
for filename, size, ratio in [
    ("pwa-192.png", 192, 0.86),
    ("pwa-512.png", 512, 0.86),
    ("pwa-maskable.png", 512, 0.56),
]:
    side = round(size * ratio)
    logo = ImageOps.contain(src, (side, side), Image.Resampling.LANCZOS)
    canvas = Image.new("RGBA", (size, size), "white")
    canvas.alpha_composite(logo, ((size - logo.width)//2, (size - logo.height)//2))
    path = root / "img" / filename
    canvas.convert("RGB").save(path, optimize=True)
    with Image.open(path) as check:
        assert check.size == (size, size) and check.format == "PNG"
