"""Подготовить ГАР, OSM и версионные архивы карты."""

import argparse
from collections import Counter
from contextlib import ExitStack
import gzip
import hashlib
import json
import math
from pathlib import Path
import sqlite3
import tempfile

import osmium
from osgeo import gdal, ogr, osr
from pmtiles.tile import Compression, TileType, zxy_to_tileid
from pmtiles.writer import Writer
from shapely import from_wkb, make_valid, to_geojson
from shapely.geometry import LineString, MultiPolygon, Point, Polygon, box
from shapely.strtree import STRtree

from gar import files, rows

gdal.UseExceptions()
ogr.UseExceptions()


def dump(value):
    return json.dumps(value, ensure_ascii=False, separators=(",", ":"), allow_nan=False)


def checksum(path, algorithm="sha256"):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, algorithm).hexdigest()


def current(row):
    return row.get("ISACTIVE") == "1" and row.get("ISACTUAL", "1") == "1"


def report(path, value):
    path.write_text(json.dumps(value, indent=2, ensure_ascii=False), encoding="utf-8")


def gar(source, output, regions):
    house_types, additions = (
        {r["ID"]: r["NAME"].lower() for p in files(source, kind) for r in rows(p)}
        for kind in ("AS_HOUSE_TYPES", "AS_ADDHOUSE_TYPES")
    )
    if not house_types or not additions:
        raise ValueError("Нет справочников типов домов и уточнений")
    totals = {}
    with output.open("w", encoding="utf-8") as out:
        for code in regions:
            path = source / code
            groups = {name: files(path, name) for name in ("AS_ADDR_OBJ", "AS_ADM_HIERARCHY", "AS_HOUSES")}
            if not all(groups.values()):
                raise ValueError(f"В снимке ГАР отсутствует субъект {code}")
            names = {r["OBJECTID"]: (r["NAME"], r["TYPENAME"], int(r["LEVEL"]))
                     for p in groups["AS_ADDR_OBJ"] for r in rows(p) if current(r)}
            parents = {r["OBJECTID"]: r.get("PATH", "") for p in groups["AS_ADM_HIERARCHY"] for r in rows(p)
                       if current(r)}
            counts = Counter()
            seen = set()
            for p in groups["AS_HOUSES"]:
                for r in rows(p):
                    if not current(r):
                        counts["inactive"] += 1
                        continue
                    kind = house_types.get(r.get("HOUSETYPE"), "дом")
                    number = r.get("HOUSENUM", "").strip()
                    if not number and not (r.get("ADDNUM1") or r.get("ADDNUM2")):
                        counts["without_number"] += 1
                        continue
                    if kind not in {"дом", "владение", "домовладение"}:
                        number = f"{kind} {number}".strip()
                    for i in ("1", "2"):
                        if r.get(f"ADDNUM{i}"):
                            extra = additions.get(r.get(f"ADDTYPE{i}"), "часть")
                            number = f"{number} {extra} {r[f'ADDNUM{i}']}".strip()
                    chain = [names[k] for k in parents.get(r["OBJECTID"], "").split(".") if k in names]
                    guid = r["OBJECTGUID"]
                    if guid in seen:
                        counts["duplicate"] += 1
                        continue
                    if not chain or chain[0][2] != 1:
                        counts["without_hierarchy"] += 1
                        continue
                    seen.add(guid)
                    locality = next((name for name, _, level in reversed(chain) if level in (5, 6)), "")
                    street = next((f"{kind} {name}" for name, kind, level in reversed(chain) if level in (7, 8)), "")
                    label = [f"{name} {kind}" if level == 1 else f"{kind} {name}" for name, kind, level in chain]
                    out.write(dump({"key": guid, "source": "gar", "parts": {
                        "region_code": code, "path": label, "locality": locality, "street": street, "number": number,
                    }}) + "\n")
                    counts["imported"] += 1
            totals[code] = counts
            print("ГАР", code, dict(counts), flush=True)
    report(output.with_suffix(".json"), totals)


class TileLayers:
    def __init__(self, path, layers):
        self.data = ogr.GetDriverByName("GPKG").CreateDataSource(str(path))
        wgs = osr.SpatialReference()
        wgs.ImportFromEPSG(4326)
        wgs.SetAxisMappingStrategy(osr.OAMS_TRADITIONAL_GIS_ORDER)
        self.layers = {}
        self.zooms = {}
        for name, zoom in layers.items():
            layer = self.data.CreateLayer(name, wgs, ogr.wkbUnknown, options=["SPATIAL_INDEX=NO"])
            for field in ("key", "name", "number", "kind", "rank"):
                layer.CreateField(ogr.FieldDefn(field, ogr.OFTInteger if field == "rank" else ogr.OFTString))
            self.layers[name] = layer
            self.zooms[name] = {"minzoom": zoom}
        self.data.StartTransaction()

    def add(self, layer_name, geometry, **props):
        layer = self.layers[layer_name]
        feature = ogr.Feature(layer.GetLayerDefn())
        feature.SetGeometry(ogr.CreateGeometryFromWkb(geometry.wkb))
        for key, value in props.items():
            feature.SetField(key, value)
        layer.CreateFeature(feature)

    def tiles(self, path, minimum, maximum):
        self.data.CommitTransaction()
        size = 1250000
        out = gdal.VectorTranslate(str(path), self.data, format="MBTiles", datasetCreationOptions=[
            f"MINZOOM={minimum}", f"MAXZOOM={maximum}", f"CONF={dump(self.zooms)}",
            "MAX_SIZE=" + str(size), "MAX_FEATURES=50000", "SIMPLIFICATION=1",
        ])
        if out is None:
            raise RuntimeError(f"GDAL не собрал {path}")
        out.Close()
        self.data = None


def overview(source, temp):
    layers = TileLayers(temp / "overview.gpkg", {"land": 0, "region": 3, "water": 2, "place": 2})
    area = box(16, 40, 180, 85).union(box(-180, 52, -165, 85))
    for kind, name in (("land", "admin_0_countries"), ("region", "admin_1_states_provinces"),
                       ("water", "lakes"), ("place", "populated_places")):
        path = source / f"ne_50m_{name}.zip"
        data = gdal.OpenEx(f"/vsizip/{path}", gdal.OF_VECTOR)
        for entry in data.GetLayer():
            geometry = from_wkb(bytes(entry.GetGeometryRef().ExportToWkb()))
            if kind == "region":
                geometry = geometry.boundary
            geometry = geometry.intersection(area)
            if geometry.is_empty:
                continue
            rank = entry.GetField("SCALERANK") if kind == "place" else 0
            title = entry.GetField("NAME_RU") if entry.GetFieldIndex("NAME_RU") >= 0 else None
            title = title or (entry.GetField("NAME") if entry.GetFieldIndex("NAME") >= 0 else "")
            layers.add(kind, geometry, name=title or "", rank=rank or 0)
    target = temp / "overview.mbtiles"
    layers.tiles(target, 0, 9)
    return target


def polygon(geom):
    geom = make_valid(geom) if not geom.is_valid else geom
    if geom.geom_type == "GeometryCollection":
        geom = MultiPolygon([p for p in geom.geoms if p.geom_type == "Polygon"])
    return geom if not geom.is_empty and geom.geom_type in {"Polygon", "MultiPolygon"} else None


def coord(location):
    return (location.lon, location.lat)


class Localities(osmium.SimpleHandler):
    def __init__(self):
        super().__init__()
        self.areas = []
        self.names = []

    def area(self, obj):
        tags = obj.tags
        if not (tags.get("place") in {"city", "town", "village", "hamlet", "suburb"}
                or tags.get("boundary") == "administrative" and tags.get("admin_level") in {"8", "9", "10"}):
            return
        name = tags.get("name")
        if name:
            try:
                shape = polygon(from_wkb(osmium.geom.WKBFactory().create_multipolygon(obj)))
            except (RuntimeError, ValueError):
                return
            if shape is not None:
                self.areas.append(shape)
                self.names.append(name)


class OsmFeatures(osmium.SimpleHandler):
    def __init__(self, layers, features=None, addresses=None, seen=None, localities=None, code=None, name=None):
        super().__init__()
        self.layers = layers
        self.features, self.addresses = features, addresses
        if localities is not None:
            self.areas, self.names = localities.areas, localities.names
            self.locality_tree = STRtree(self.areas)
        self.seen = seen
        self.code, self.name = code, name
        self.counts = Counter()

    def node(self, obj):
        tags = obj.tags
        place = tags.get("place")
        if tags.get("name") and place in {"city", "town", "village", "hamlet", "suburb"}:
            self.layers.add("settlement", Point(coord(obj.location)), name=tags["name"],
                            rank={"city": 1, "town": 2, "village": 3, "hamlet": 4, "suburb": 5}[place])
        if self.features is not None and tags.get("addr:housenumber"):
            self.house("n" + str(obj.id), Point(coord(obj.location)), tags)

    def way(self, obj):
        tags = obj.tags
        highway = tags.get("highway")
        waterway = tags.get("waterway")
        if obj.is_closed() and tags.get("building"):
            return
        if not (highway and highway not in {"steps", "footway", "path", "track", "cycleway", "construction"}
                or waterway in {"river", "canal"}):
            return
        kind = highway.removesuffix("_link") if highway else ""
        if highway:
            layer = "main_road" if kind in {"motorway", "trunk", "primary", "secondary"} else "street"
        else:
            layer = "river"
        if layer not in self.layers.layers:
            return
        try:
            line = LineString([coord(node.location) for node in obj.nodes])
        except (osmium.InvalidLocationError, ValueError):
            self.counts["invalid_line"] += 1
            return
        props = {"kind": kind} if layer != "river" else {}
        self.layers.add(layer, line, name=tags.get("name", ""), **props)

    def area(self, obj):
        tags = obj.tags
        building = self.features is not None and tags.get("building") not in (None, "no", "ruins", "construction")
        water = tags.get("natural") == "water" or tags.get("waterway") == "riverbank"
        if not (building or water):
            return
        try:
            shape = polygon(from_wkb(osmium.geom.WKBFactory().create_multipolygon(obj)))
        except (RuntimeError, ValueError):
            shape = None
        if shape is None:
            self.counts["invalid_polygon"] += 1
            return
        if water:
            self.layers.add("local_water", shape)
        if building:
            key = ("w" if obj.from_way() else "r") + str(obj.orig_id())
            self.house(key, shape, tags)

    def house(self, key, shape, tags):
        if key in self.seen:
            self.counts["duplicate_objects"] += 1
            return
        self.seen.add(key)
        point = shape.representative_point()
        number = tags.get("addr:housenumber", "")
        is_point = shape.geom_type == "Point"
        if not is_point:
            self.layers.add("building", shape, key=key)
        self.features.write(dump({"key": key, "geometry": json.loads(to_geojson(shape)),
                                  "point": list(point.coords[0]), "bounds": shape.bounds}) + "\n")
        self.counts["points" if is_point else "buildings"] += 1
        if not number:
            return
        raw_locality = tags.get("addr:city") or tags.get("addr:town") or tags.get("addr:village")
        locality = raw_locality or self.locality(point)
        street = tags.get("addr:street") or tags.get("addr:place") or ""
        if street == locality:
            street = ""
        # Несколько явно указанных номеров сохраняются как разные варианты одного объекта.
        for i, value in enumerate(number.split(";")):
            value = value.strip()
            if not value:
                continue
            self.addresses.write(dump({"key": f"osm-{key}-{i}", "source": "osm", "feature": key,
                "parts": {"region_code": self.code, "path": [s for s in (self.name, locality, street) if s],
                          "locality": locality or "", "street": street, "number": value}}) + "\n")
            self.counts["address_records"] += 1
        self.layers.add("house_number", point, key=key, number=number)

    def locality(self, point):
        matches = self.locality_tree.query(point, predicate="within")
        if len(matches) == 0:
            return ""
        selected = min(matches, key=lambda i: self.areas[i].area)
        return self.names[selected]


def extract_geometry(source, inputs, temp, output):
    layers = TileLayers(temp / "detail.gpkg", {
        "main_road": 10, "river": 10, "local_water": 10, "settlement": 10, "street": 12,
        "building": 13, "house_number": 14,
    })
    seen = set()
    summaries = {}
    boundaries = {}
    with (output / "features.ndjson").open("w", encoding="utf-8") as shapes, \
            (output / "osm.ndjson").open("w", encoding="utf-8") as addresses:
        for code, slug, name in inputs:
            pbf = source / (slug + ".osm.pbf")
            md5 = (source / (slug + ".osm.pbf.md5")).read_text().split()[0]
            if checksum(pbf, "md5") != md5:
                raise ValueError(f"Контрольная сумма OSM не совпала: {pbf}")
            localities = Localities()
            localities.apply_file(str(pbf), locations=True)
            handler = OsmFeatures(layers, shapes, addresses, seen, localities, code, name)
            handler.apply_file(str(pbf), locations=True)
            bounds = source / (slug + ".poly")
            boundaries[code] = read_poly(bounds)
            state = (source / (slug + ".state.txt")).read_text().strip()
            summaries[code] = {"name": name, "extract": slug, "state": state,
                               "bytes": pbf.stat().st_size, "sha256": checksum(pbf),
                               "boundary_sha256": checksum(bounds), "counts": dict(handler.counts)}
            print("OSM", code, dict(handler.counts), flush=True)
    target = temp / "detail.mbtiles"
    layers.tiles(target, 10, 14)
    return target, summaries, boundaries


def read_poly(path):
    shapes, exterior, holes = [], None, []
    with path.open(encoding="utf-8") as source:
        next(source)
        while (label := next(source).strip()) != "END":
            ring = []
            while (line := next(source).strip()) != "END":
                ring.append(tuple(map(float, line.split())))
            if label.startswith("!"):
                holes.append(ring)
            else:
                if exterior is not None:
                    shapes.append(Polygon(exterior, holes))
                exterior, holes = ring, []
    if exterior is not None:
        shapes.append(Polygon(exterior, holes))
    shape = polygon(MultiPolygon(shapes))
    if shape is None:
        raise ValueError(f"Повреждён полигон {path}")
    return shape


def tile_bounds(x, y, z):
    n = 2 ** z
    lat = lambda row: math.degrees(math.atan(math.sinh(math.pi * (1 - 2 * row / n))))
    return box(x * 360 / n - 180, lat(y + 1), (x + 1) * 360 / n - 180, lat(y))


def archive_header(low, high):
    return {"tile_type": TileType.MVT, "tile_compression": Compression.GZIP,
            "min_zoom": low, "max_zoom": high, "min_lon_e7": -1800000000, "max_lon_e7": 1800000000,
            "min_lat_e7": -850000000, "max_lat_e7": 850000000,
            "center_lon_e7": 900000000, "center_lat_e7": 620000000, "center_zoom": low}


def pack(mbtiles, output, low, high, boundaries=None, *, attribution=None):
    owners = {}
    counts = Counter()
    with sqlite3.connect(mbtiles) as db, ExitStack() as stack:
        codes = sorted(boundaries) if boundaries else []
        paths = {code: output / f"detail-{code}.pmtiles" for code in codes}
        paths["all"] = output / ("detail-reference.pmtiles" if boundaries else "overview.pmtiles")
        writers = {code: Writer(stack.enter_context(path.open("wb"))) for code, path in paths.items()}
        meta = {key: value for key, value in db.execute("SELECT name, value FROM metadata")}
        metadata = json.loads(meta["json"])
        metadata["attribution"] = attribution or ("© OpenStreetMap contributors" if boundaries else "Natural Earth")
        db.create_function("tile_id", 3, lambda z, x, row: zxy_to_tileid(z, x, (1 << z) - 1 - row))
        for z, x, row, tile_id, data in db.execute(
                "SELECT zoom_level, tile_column, tile_row, tile_id(zoom_level,tile_column,tile_row), tile_data "
                "FROM tiles ORDER BY 4"):
            if not data.startswith(b"\x1f\x8b"):
                data = gzip.compress(data, mtime=0)
            writers["all"].write_tile(tile_id, data)
            if boundaries:
                root = (x >> (z - 10), ((1 << z) - 1 - row) >> (z - 10))
                if root not in owners:
                    bounds = tile_bounds(*root, 10)
                    # При равенстве сохраняется первый код. Буфер у побережий назначается ближайшему архиву.
                    areas = {code: boundaries[code].intersection(bounds).area for code in codes}
                    owner = max(codes, key=areas.get)
                    if not areas[owner]:
                        owner = min(codes, key=lambda code: boundaries[code].distance(bounds))
                    owners[root] = owner
                owner = owners[root]
                writers[owner].write_tile(tile_id, data)
                counts[owner] += 1
            counts["all"] += 1
        for code, writer in writers.items():
            if not counts[code]:
                raise ValueError(f"Архив не содержит тайлов: {code}")
            writer.finalize(archive_header(low, high), metadata)
    return {f"{x}/{y}": code for (x, y), code in sorted(owners.items())}, dict(counts)


def build(source, gar_source, work, publish, version, inputs):
    work.mkdir(parents=True, exist_ok=True)
    gar_file = work / "gar.ndjson"
    gar(gar_source, gar_file, [entry[0] for entry in inputs])
    with tempfile.TemporaryDirectory() as tmp:
        temp = Path(tmp)
        basic = overview(source, temp)
        pack(basic, publish, 0, 9)
        detail, regions, boundaries = extract_geometry(source, inputs, temp, work)
        owners, counts = pack(detail, publish, 10, 14, boundaries)
    with (work / "addresses.ndjson").open("wb") as target:
        for path in (gar_file, work / "osm.ndjson"):
            with path.open("rb") as stream:
                while chunk := stream.read(1024 * 1024):
                    target.write(chunk)
    reference = publish / "detail-reference.pmtiles"
    reference.replace(work / reference.name)
    report(publish / "index.json", owners)
    report(work / "report.json", {"regions": regions, "tiles": counts,
                                  "gar": json.loads(gar_file.with_suffix(".json").read_text())})
    archive_names = {code: f"detail-{code}.pmtiles" for code in regions}
    checksums = {}
    for file in publish.iterdir():
        digest = checksum(file)
        checksums[file.name] = digest
    report(publish / "manifest.json", {
        "version": version, "regions": regions, "overview": "overview.pmtiles", "index": "index.json",
        "archives": archive_names, "files": checksums,
        "address_digest": checksum(work / "addresses.ndjson"),
        "feature_digest": checksum(work / "features.ndjson"),
        "scope": "pilot",
    })


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path)
    parser.add_argument("gar", type=Path)
    parser.add_argument("work", type=Path)
    parser.add_argument("publish", type=Path)
    parser.add_argument("version")
    parser.add_argument("--region", action="append", nargs=3, metavar=("CODE", "PBF", "NAME"), required=True)
    args = parser.parse_args()
    if args.publish.exists():
        parser.error("Каталог выпуска уже существует")
    args.publish.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=args.publish.parent, prefix=".build-") as stage:
        content = Path(stage) / "files"
        content.mkdir()
        build(args.source, args.gar, args.work, content, args.version, args.region)
        content.rename(args.publish)
