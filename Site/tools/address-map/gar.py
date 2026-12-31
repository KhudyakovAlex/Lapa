"""Выборочное чтение ZIP64 ФНС без скачивания полной выгрузки."""

import argparse
import hashlib
import io
import json
import re
import time
import urllib.request
import xml.etree.ElementTree as ET
import zipfile
import zlib
from pathlib import Path


class RemoteZip(io.RawIOBase):
    def __init__(self, url):
        self.url = url
        self.position = 0
        self.start = -1
        self.buffer = b""
        with urllib.request.urlopen(urllib.request.Request(url, headers={"Range": "bytes=0-0"}), timeout=30) as r:
            if r.status != 206:
                raise ValueError("ФНС не вернула частичный ответ для ZIP")
            self.size = int(r.headers["Content-Range"].split("/")[1])
            self.etag = r.headers["ETag"]
            if not self.etag or self.etag.startswith("W/"):
                raise ValueError("Для выборочного чтения нужен стабильный ETag")

    def seekable(self):
        return True

    def tell(self):
        return self.position

    def seek(self, offset, whence=0):
        base = (0, self.position, self.size)[whence]
        self.position = base + offset
        if self.position < 0:
            raise ValueError("Отрицательное смещение ZIP")
        return self.position

    def read(self, size=-1):
        remaining = max(self.size - self.position, 0)
        size = remaining if size < 0 else min(size, remaining)
        if not size:
            return b""
        start = self.position
        if not self.start <= start or start + size > self.start + len(self.buffer):
            end = min(start + max(size, 4 * 1024 * 1024) - 1, self.size - 1)
            request = urllib.request.Request(self.url, headers={
                "Range": f"bytes={start}-{end}", "If-Match": self.etag,
                "Accept-Encoding": "identity",
            })
            for attempt in range(3):
                try:
                    with urllib.request.urlopen(request, timeout=60) as response:
                        expected = f"bytes {start}-{end}/{self.size}"
                        if response.status != 206 or response.headers["Content-Range"] != expected:
                            raise ValueError(f"ФНС не вернула ожидаемый диапазон {expected}")
                        if response.headers["ETag"] != self.etag:
                            raise ValueError("ZIP ФНС изменился во время чтения")
                        buffer = response.read(end - start + 2)
                        if len(buffer) != end - start + 1:
                            raise OSError("Неполный ответ ФНС")
                    break
                except OSError:
                    if attempt == 2:
                        raise
                    time.sleep(2 ** attempt)
            self.start, self.buffer = start, buffer
        self.position += size
        offset = start - self.start
        return self.buffer[offset:offset + size]


def unpack(source, out, regions):
    remote = source.startswith("https://")
    archive = RemoteZip(source) if remote else Path(source)
    prefixes = {
        "AS_ADDR_OBJ", "AS_HOUSES", "AS_ADM_HIERARCHY",
        "AS_HOUSE_TYPES", "AS_ADDHOUSE_TYPES", "AS_ADDR_OBJ_TYPES",
    }
    found = {region: set() for region in regions}
    out.mkdir(parents=True, exist_ok=True)
    report = {"url": source, "bytes": archive.size if remote else archive.stat().st_size,
              "etag": archive.etag if remote else None, "files": {}}
    with zipfile.ZipFile(archive) as z:
        for item in sorted(z.infolist(), key=lambda entry: entry.header_offset):
            match = re.fullmatch(r"(?:(\d{2})/)?(AS_[A-Z_]+)_\d{8}_[\w-]+\.XML", item.filename, re.I)
            if not match:
                continue
            region, kind = match.groups()
            kind = kind.upper()
            regional = kind in {"AS_ADDR_OBJ", "AS_HOUSES", "AS_ADM_HIERARCHY"}
            if kind not in prefixes or (region not in found if regional else region is not None):
                continue
            if regional:
                found[region].add(kind)
            folder = out / (region or "")
            folder.mkdir(exist_ok=True)
            target = folder / (Path(item.filename).name)
            checksum = cached_checksum(target, item)
            if checksum is None:
                digest = hashlib.sha256()
                temporary = target.with_suffix(".part")
                with z.open(item) as src, temporary.open("wb") as dst:
                    while block := src.read(1024 * 1024):
                        digest.update(block)
                        dst.write(block)
                temporary.replace(target)
                checksum = digest.hexdigest()
            report["files"][item.filename] = {"bytes": item.file_size, "sha256": checksum}
            print(item.filename, item.file_size, flush=True)
    missing = {r: sorted({"AS_ADDR_OBJ", "AS_HOUSES", "AS_ADM_HIERARCHY"} - v)
               for r, v in found.items() if len(v) != 3}
    if missing:
        raise ValueError(f"Неполный снимок ГАР: {missing}")
    (out / "source.json").write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")


def cached_checksum(path, entry):
    if not path.is_file() or path.stat().st_size != entry.file_size:
        return None
    crc, digest = 0, hashlib.sha256()
    with path.open("rb") as stream:
        while block := stream.read(1024 * 1024):
            crc = zlib.crc32(block, crc)
            digest.update(block)
    return digest.hexdigest() if crc == entry.CRC else None


def rows(path):
    events = ET.iterparse(path, events=("start", "end"))
    _, root = next(events)
    for event, elem in events:
        if event == "end" and elem is not root:
            yield elem.attrib
            root.remove(elem)


def files(source, kind):
    return sorted(source.glob(kind + "_[0-9]*.XML"))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source")
    parser.add_argument("out", type=Path)
    parser.add_argument("regions", nargs="+", choices=[f"{n:02}" for n in range(1, 100)])
    args = parser.parse_args()
    unpack(args.source, args.out, args.regions)
