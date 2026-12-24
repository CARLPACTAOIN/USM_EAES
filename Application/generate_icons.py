"""Draws the Eventia scanner launcher icons into assets/icon/.

The icon is the live scanner's gold frame around the Eventia diamond and its
attendee. Run this, then `dart run flutter_launcher_icons`.
"""
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw

OUT = Path(__file__).parent / "assets" / "icon"
SIZE = 1024
SS = 4  # supersampling, for clean diagonal edges
N = SIZE * SS

# Tokens from lib/config/app_colors.dart
CANOPY = (10, 61, 37, 255)
GOLD = (243, 178, 41, 255)
LEAF = (243, 248, 239, 255)


def frame_mask(side):
    """Four corner brackets of a square `side` wide (share of the canvas)."""
    mask = Image.new("L", (N, N), 0)
    draw = ImageDraw.Draw(mask)
    lo, hi = N * (1 - side) / 2, N * (1 + side) / 2
    arm, stroke = N * side * 0.27, N * side * 0.088
    for x, dx in ((lo, 1), (hi, -1)):
        for y, dy in ((lo, 1), (hi, -1)):
            for w, h in ((arm, stroke), (stroke, arm)):
                xs, ys = sorted((x, x + dx * w)), sorted((y, y + dy * h))
                draw.rectangle([xs[0], ys[0], xs[1] - 1, ys[1] - 1], fill=255)
    return mask


def diamond_mask(radius):
    mask = Image.new("L", (N, N), 0)
    c, r = N / 2, N * radius
    ImageDraw.Draw(mask).polygon(
        [(c, c - r), (c + r, c), (c, c + r), (c - r, c)], fill=255
    )
    return mask


def attendee_mask(side):
    """Head and shoulders, with the shoulders cut to the diamond as in the mark."""
    mask = Image.new("L", (N, N), 0)
    draw = ImageDraw.Draw(mask)
    c, u = N / 2, N * side
    head, body = u * 0.092, u * 0.155
    draw.ellipse([c - head, c - u * 0.185, c + head, c - u * 0.185 + 2 * head], fill=255)
    top = c + u * 0.022
    draw.ellipse([c - body, top, c + body, top + 2 * body], fill=255)
    return ImageChops.multiply(mask, diamond_mask(side * 0.265))


def draw_icon(side, background=None, corner=0.0, mono=False):
    image = Image.new("RGBA", (N, N), (0, 0, 0, 0))
    if background:
        ground = Image.new("L", (N, N), 0)
        ImageDraw.Draw(ground).rounded_rectangle(
            [0, 0, N - 1, N - 1], radius=N * corner, fill=255
        )
        image.paste(background, (0, 0), ground)
    diamond, person = diamond_mask(side * 0.345), attendee_mask(side)
    white = (255, 255, 255, 255)
    image.paste(white if mono else GOLD, (0, 0), frame_mask(side))
    if mono:  # Android tints this one, so the attendee is a cut-out
        diamond = ImageChops.subtract(diamond, person)
    image.paste(white if mono else LEAF, (0, 0), diamond)
    if not mono:
        image.paste(CANOPY, (0, 0), person)
    return image.resize((SIZE, SIZE), Image.LANCZOS)


if __name__ == "__main__":
    # Full bleed for iOS, which rounds the corners itself.
    draw_icon(0.66, CANOPY).save(OUT / "app_icon.png", optimize=True)
    # Rounded for Windows and Android 7 and older.
    draw_icon(0.66, CANOPY, corner=0.2).save(OUT / "app_icon_rounded.png", optimize=True)
    # Adaptive layers. 0.62 keeps the frame inside Android's circular safe zone
    # after the 16% inset that flutter_launcher_icons adds.
    draw_icon(0.62).save(OUT / "app_icon_foreground.png", optimize=True)
    draw_icon(0.62, mono=True).save(OUT / "app_icon_monochrome.png", optimize=True)
