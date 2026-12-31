"""Собрать промежуточный обзор областей для панели «Карта»."""

import argparse
from pathlib import Path
from shutil import copyfile
from tempfile import TemporaryDirectory

from build import OsmFeatures, TileLayers, checksum, pack


def build_regional(output, extracts):
    output.parent.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory() as directory:
        work = Path(directory)
        layers = TileLayers(work / "regional.gpkg", {
            "main_road": 6, "river": 6, "local_water": 6, "settlement": 6,
        })
        for extract in extracts:
            md5 = extract.with_suffix(".pbf.md5").read_text().split()[0]
            if checksum(extract, "md5") != md5:
                raise ValueError(f"Контрольная сумма OSM не совпала: {extract}")
            OsmFeatures(layers).apply_file(str(extract), locations=True)
        tiles = work / "regional.mbtiles"
        layers.tiles(tiles, 6, 9)
        _, counts = pack(tiles, work, 6, 9, attribution="© OpenStreetMap contributors")
        with TemporaryDirectory(dir=output.parent, prefix=".regional-") as stage:
            staged = Path(stage) / output.name
            copyfile(work / "overview.pmtiles", staged)
            staged.replace(output)
        print(f"Готово: {counts['all']} тайлов в {output}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    parser.add_argument("extracts", nargs="+", type=Path)
    args = parser.parse_args()
    if args.output.exists():
        parser.error("Файл выпуска уже существует")
    build_regional(args.output, args.extracts)
