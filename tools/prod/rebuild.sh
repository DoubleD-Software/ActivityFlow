#!/usr/bin/env bash
set -e

echo "[1/5] Shutting down Docker Compose stack…"
docker compose down

echo "[2/5] Removing public-data volume…"
docker volume rm activityflow-public-data || true

echo "[3/5] Deleting opensas-app and opensas-worker images…"
docker image rm activityflow || true

echo "[4/5] Rebuilding and starting containers…"
docker compose up -d --build

echo "[5/5] All done!"
