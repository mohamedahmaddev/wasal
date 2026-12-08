#!/usr/bin/env python3
"""Redraws public/og/wasal-og.png, the card WhatsApp and the rest preview.

Deliberately carries no host line: an address printed into the artwork goes
stale the moment the site moves again. Run it after changing the artwork:

    python3 tools/make-og.py

Needs Pillow and the Noto Sans Arabic fonts (Debian: fonts-noto-core).
"""
import os

from PIL import Image, ImageDraw, ImageFont

W, H = 1200, 630
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'public/og/wasal-og.png')
TILE = 206
GAP = 64

# The same four-corner gradient as the card this replaces, sampled from it.
corners = [(71, 52, 147), (112, 82, 199), (144, 78, 159), (10, 7, 26)]  # TL TR BL BR
seed = Image.new('RGB', (2, 2))
seed.putdata(corners)
img = seed.resize((W, H), Image.BICUBIC).convert('RGBA')
d = ImageDraw.Draw(img)

# --- logo tile: violet to sky, white speech bubble with three dots ---
tile = Image.new('RGB', (TILE, TILE))
td = ImageDraw.Draw(tile)
for y in range(TILE):
    t = y / (TILE - 1)
    td.line([(0, y), (TILE, y)], fill=(
        int(139 + (56 - 139) * t),
        int(92 + (189 - 92) * t),
        int(246 + (248 - 246) * t),
    ))
tile_mask = Image.new('L', (TILE, TILE), 0)
ImageDraw.Draw(tile_mask).rounded_rectangle((0, 0, TILE - 1, TILE - 1), radius=46, fill=255)

bubble = Image.new('RGBA', (TILE, TILE), (0, 0, 0, 0))
bd = ImageDraw.Draw(bubble)
bw, bh = 114, 88
bx, by = (TILE - bw) // 2, (TILE - bh) // 2 - 6
bd.rounded_rectangle((bx, by, bx + bw, by + bh), radius=25, fill=(255, 255, 255, 255))
bd.polygon([(bx + 24, by + bh - 4), (bx + 24, by + bh + 24), (bx + 58, by + bh - 4)], fill=(255, 255, 255, 255))
for i in range(3):
    cx = bx + 33 + i * 24
    bd.ellipse((cx - 6, by + bh // 2 - 6, cx + 6, by + bh // 2 + 6), fill=(124, 58, 237, 255))

# --- text ---
word = ImageFont.truetype('/usr/share/fonts/truetype/noto/NotoSansArabic-Bold.ttf', 244)
word_line = 'وصال'

word_box = d.textbbox((0, 0), word_line, font=word, direction='rtl', language='ar')
word_w, word_h = word_box[2] - word_box[0], word_box[3] - word_box[1]

# Centre the tile and the two lines as one group, with the tile on the right
# in reading order (Arabic runs right to left, so the tile sits on the left).
group_w = TILE + GAP + word_w
left = (W - group_w) // 2
tile_x, tile_y = left, (H - TILE) // 2

img.paste(tile, (tile_x, tile_y), tile_mask)
img.alpha_composite(bubble, (tile_x, tile_y))

text_x = tile_x + TILE + GAP
top = (H - word_h) // 2

d.text((text_x - word_box[0], top - word_box[1]), word_line, font=word,
       fill=(255, 255, 255, 255), direction='rtl', language='ar')

img.convert('RGB').save(OUT, optimize=True)
img.resize((400, 210), Image.LANCZOS).save('/tmp/og_thumb.png')
print('written')
