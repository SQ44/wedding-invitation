#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v cwebp >/dev/null
for image in couple hall luncheon orchard; do
  cwebp -quiet -q 76 -resize 800 0 "img/$image.jpg" -o "img/$image.webp"
done
du -h img/*.webp
