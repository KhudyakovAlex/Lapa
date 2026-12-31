"""Сравнить каждый тайл разбиения с единым архивом и проверить HTTP Range."""

import argparse
from contextlib import ExitStack
import json
from pathlib import Path
import urllib.request

from pmtiles.reader import MmapSource, Reader, all_tiles


def validate(release, reference, url):
    manifest = json.loads((release / "manifest.json").read_text(encoding="utf-8"))
    owners = json.loads((release / manifest["index"]).read_text(encoding="utf-8"))
    counts = dict.fromkeys(manifest["archives"], 0)
    with ExitStack() as stack:
        def source(path):
            return MmapSource(stack.enter_context(path.open("rb")))

        regional = {code: source(release / name) for code, name in manifest["archives"].items()}
        readers = {code: Reader(buffer) for code, buffer in regional.items()}
        covered = set()
        for (z, x, y), tile in all_tiles(source(reference)):
            shift = z - 10
            parent = f"{x >> shift}/{y >> shift}"
            code = owners[parent]
            covered.add(parent)
            if tile != readers[code].get(z, x, y):
                raise ValueError(f"Различается тайл {z}/{x}/{y} из {code}")
            counts[code] += 1
        if covered != set(owners):
            raise ValueError("Указатель содержит невыпущенные квадраты")
        for code, buffer in regional.items():
            if counts[code] != sum(1 for _ in all_tiles(buffer)):
                raise ValueError(f"В архиве {code} лишние тайлы")
    print("Тайлов", sum(counts.values()), "по пакетам", counts, "квадратов z10", len(owners))
    if not url:
        return
    for name in [manifest["overview"], *manifest["archives"].values()]:
        path = release / name
        size = path.stat().st_size
        with path.open("rb") as local:
            for start in [0, size // 2, size - 64]:
                end = start + 63
                req = urllib.request.Request(f"{url.rstrip('/')}/{name}", headers={"Range": f"bytes={start}-{end}"})
                local.seek(start)
                expected = local.read(64)
                with urllib.request.urlopen(req, timeout=10) as response:
                    if (response.status != 206 or response.headers["Content-Range"] != f"bytes {start}-{end}/{size}"
                            or response.headers["Content-Encoding"] or response.read(65) != expected):
                        raise ValueError(f"Неправильный HTTP Range: {name} {start}-{end}")
    print("HTTP 206 и содержимое диапазона подтверждены для каждого архива.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("release", type=Path)
    parser.add_argument("reference", type=Path)
    parser.add_argument("--url")
    args = parser.parse_args()
    validate(args.release, args.reference, args.url)
