#!/usr/bin/env bash
# GitHub'dagi eng yangi kodni olib, botni qayta ishga tushiradi. Serverda root sifatida:
#   bash /opt/barbershop-bot/deploy/update.sh
set -euo pipefail

APP_DIR=/opt/barbershop-bot

git -C "$APP_DIR" pull -q --ff-only
bash "$APP_DIR/deploy/permissions.sh"
cp "$APP_DIR/deploy/barbershop-bot.service" /etc/systemd/system/
systemctl daemon-reload
systemctl restart barbershop-bot
sleep 3
systemctl --no-pager --lines=5 status barbershop-bot || true
echo "✅ Bot yangilandi"
