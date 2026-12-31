FROM debian:13.2-slim

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates gdal-bin python3-gdal python3-venv \
    && rm -rf /var/lib/apt/lists/* \
    && python3 -m venv --system-site-packages /opt/map \
    && /opt/map/bin/pip install --no-cache-dir osmium==4.2.0 pmtiles==3.7.0 shapely==2.1.2

ENV PATH="/opt/map/bin:${PATH}"
WORKDIR /work
