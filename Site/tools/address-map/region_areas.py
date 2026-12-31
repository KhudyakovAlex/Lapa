"""Подготовить полигоны субъектов для наведения и перехода на карте."""

import argparse
import json
from pathlib import Path
from tempfile import TemporaryDirectory

from osgeo import gdal
from shapely import from_wkb, get_coordinates, set_precision
from shapely.geometry import mapping

from build import polygon


def build_region_areas(source, output):
    if output.exists():
        raise FileExistsError(output)
    dataset = gdal.OpenEx(f"/vsizip/{source.resolve()}", gdal.OF_VECTOR)
    layer = dataset.GetLayer()
    layer.SetAttributeFilter("ADM0_A3 = 'RUS'")
    features = []
    for row in layer:
        name = row.GetField("NAME_RU") or row.GetField("NAME")
        if not name:
            continue
        shape = polygon(from_wkb(bytes(row.GetGeometryRef().ExportToWkb())))
        if shape is None:
            raise ValueError(f"Геометрия недоступна для {name}")
        shape = set_precision(shape.simplify(0.015), 0.0001)
        # У Чукотки есть части по обе стороны от меридиана 180°.
        longitudes = get_coordinates(shape)[:, 0] % 360
        _, south, _, north = shape.bounds
        bounds = [round(value, 4) for value in (longitudes.min(), south, longitudes.max(), north)]
        features.append({
            "type": "Feature", "id": len(features),
            "properties": {"name": name, "bounds": json.dumps(bounds, separators=(",", ":"))},
            "geometry": mapping(shape),
        })
    if not features:
        raise ValueError("Архив не содержит именованных субъектов")
    output.parent.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=output.parent, prefix=".region-areas-") as directory:
        staged = Path(directory) / output.name
        with staged.open("w", encoding="utf-8") as file:
            json.dump({"type": "FeatureCollection", "features": features}, file,
                      ensure_ascii=False, separators=(",", ":"))
        staged.rename(output)
    print(f"Готово: {len(features)} полигонов в {output}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    build_region_areas(args.source, args.output)
