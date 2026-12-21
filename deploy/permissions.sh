#!/usr/bin/env bash
# Kod root'niki, bot uni o'zgartira olmaydi. Bot faqat data/ ga yozadi, config.php ni faqat o'qiydi.
set -euo pipefail
APP_DIR=/opt/barbershop-bot
chown -R root:root "$APP_DIR"
mkdir -p "$APP_DIR/data"
chown -R botuser:botuser "$APP_DIR/data"
chmod 750 "$APP_DIR/data"
if [ -f "$APP_DIR/config.php" ]; then
    chown root:botuser "$APP_DIR/config.php"
    chmod 640 "$APP_DIR/config.php"
fi
