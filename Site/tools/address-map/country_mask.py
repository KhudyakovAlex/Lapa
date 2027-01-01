"""Подготовить единую маску и контур России из полигонов субъектов."""

import argparse
import json
import math
from pathlib import Path

from osgeo import gdal
from shapely import from_wkb, orient_polygons, prepare, set_precision, union_all
from shapely.geometry import box, mapping

gdal.UseExceptions()


def label_position(country, point, name, rank):
    # Приблизительный размер подписи Noto Sans 12 с запасом на ореол.
    width = 7 * len(name) + 4
    height = 20
    min_zoom = 2 if rank <= 2 else 4 if rank <= 5 else 6
    for zoom in range(min_zoom, 10):
        dx = 360 / (512 * 2 ** zoom)
        dy = dx * math.cos(math.radians(point.y))
        for anchor, x, y in (("center", .5, .5), ("left", 0, .5), ("right", 1, .5),
                             ("top", .5, 1), ("bottom", .5, 0),
                             ("top-left", 0, 1), ("top-right", 1, 1),
                             ("bottom-left", 0, 0), ("bottom-right", 1, 0)):
            west = point.x - width * x * dx
            south = point.y - height * y * dy
            if country.contains(box(west, south, west + width * dx, south + height * dy)):
                return {"anchor": anchor, "from": zoom}


def places(source, country):
    dataset = gdal.OpenEx(f"/vsizip/{source.resolve()}", gdal.OF_VECTOR)
    layer = dataset.GetLayer()
    layer.SetAttributeFilter("ADM0_A3 = 'RUS'")
    prepare(country)
    for row in layer:
        point = from_wkb(bytes(row.GetGeometryRef().ExportToWkb()))
        name = row.GetField("NAME_RU") or row.GetField("NAME")
        rank = row.GetField("SCALERANK") or 0
        position = label_position(country, point, name, rank)
        if position:
            yield {"type": "Feature", "geometry": mapping(point),
                   "properties": {"kind": "place", "name": name, "rank": rank, **position}}


def country_mask(source):
    regions_path = source.resolve() / "ne_10m_admin_1_states_provinces.zip"
    dataset = gdal.OpenEx(f"/vsizip/{regions_path}", gdal.OF_VECTOR)
    layer = dataset.GetLayer()
    layer.SetAttributeFilter("ADM0_A3 = 'RUS'")
    regions = [from_wkb(bytes(row.GetGeometryRef().ExportToWkb())) for row in layer]
    if not regions:
        raise ValueError("В архиве отсутствуют субъекты России")
    # Объединяем до упрощения, иначе между субъектами появятся щели.
    country = set_precision(union_all(regions).simplify(0.002), 0.00001)
    world = box(-180, -86, 180, 86)
    mask = orient_polygons(world.difference(country))
    if mask.geom_type != "Polygon":
        raise ValueError("Для маски нужен единый полигон с вырезами")
    # Линии разреза Чукотки и острова Врангеля не входят в границу страны.
    outline = country.boundary.difference(world.boundary)
    features = [
        {"type": "Feature", "properties": {"kind": kind}, "geometry": mapping(shape)}
        # Подложку обрезает сама маска. Береговая линия обзорных тайлов грубее.
        for kind, shape in (("land", country.envelope), ("mask", mask), ("outline", outline))
    ]
    features.extend(places(source / "ne_50m_populated_places.zip", country))
    return {"type": "FeatureCollection", "features": features}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    data = country_mask(args.source)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with args.output.open("x", encoding="utf-8") as file:
        json.dump(data, file, ensure_ascii=False, separators=(",", ":"))
