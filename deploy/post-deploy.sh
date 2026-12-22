#!/bin/sh
# Runs on the server from cron (every couple of minutes).
#  1. When a newly deployed revision shows up it applies migrations and
#     refreshes the Laravel caches, then records the revision so that work
#     happens once per deploy.
#  2. Every run it also calls Laravel's scheduler (routes/console.php), so
#     scheduled jobs run without a second cron entry. With a 2-minute cron an
#     everyMinute() job runs every 2 minutes, which is fine for state syncs.
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)" || exit 1
cd "$APP_DIR" || exit 1

REV_FILE=.deploy-revision
STAMP=storage/.deployed-revision
LOG=storage/logs/deploy.log
SCHEDULE_LOG=storage/logs/schedule.log
ENV_BACKUP="$APP_DIR/../.env.fyp"

PHP=/opt/alt/php83/usr/bin/php
[ -x "$PHP" ] || PHP=php

deploy_if_new() {
  [ -f "$REV_FILE" ] || return 0
  NEW="$(cat "$REV_FILE")"
  [ "$NEW" = "$(cat "$STAMP" 2>/dev/null)" ] && return 0

  # storage/app/public, storage/app/private and storage/logs are symlinks into this folder (see deploy/publish.sh).
  mkdir -p "$APP_DIR/../persist/public" "$APP_DIR/../persist/private" "$APP_DIR/../persist/logs"
  mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache

  # Safety net: keep a copy of .env outside the web root and restore it if a deploy ever removes it.
  if [ ! -f .env ] && [ -f "$ENV_BACKUP" ]; then cp "$ENV_BACKUP" .env; fi
  [ -f .env ] || { echo "$(date -u +%FT%TZ) no .env found, aborting" >> "$LOG"; return 1; }
  [ -f "$ENV_BACKUP" ] || { cp .env "$ENV_BACKUP" && chmod 600 "$ENV_BACKUP"; }

  {
    echo "$(date -u +%FT%TZ) deploying ${NEW}"
    $PHP artisan migrate --force &&
    $PHP artisan config:cache &&
    $PHP artisan view:cache &&
    echo "$NEW" > "$STAMP" &&
    echo "$(date -u +%FT%TZ) done ${NEW}"
  } >> "$LOG" 2>&1
}

deploy_if_new || exit 1

# Only run the scheduler once the current revision is fully deployed (migrations applied).
[ -f .env ] || exit 0
if [ ! -f "$REV_FILE" ] || [ "$(cat "$REV_FILE")" = "$(cat "$STAMP" 2>/dev/null)" ]; then
  # Log only problems; successful runs every 2 minutes would just fill the disk.
  $PHP artisan schedule:run --no-interaction 2>&1 \
    | grep -iE 'fail|error|exception' \
    | sed "s/^/$(date -u +%FT%TZ) /" >> "$SCHEDULE_LOG"
fi
exit 0
