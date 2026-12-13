#!/usr/bin/env bash
# Botni Ubuntu serverga o'rnatadi. root sifatida ishga tushiring:
#   curl -fsSL https://raw.githubusercontent.com/agulomov-11/barbershop-bot/main/deploy/install.sh | bash
set -euo pipefail

APP_DIR=/opt/barbershop-bot
REPO=https://github.com/agulomov-11/barbershop-bot.git
SERVICE=barbershop-bot

if [ "$(id -u)" -ne 0 ]; then
    echo "Bu skriptni root sifatida ishga tushiring." >&2
    exit 1
fi

echo "==> 1/5 Kerakli dasturlar o'rnatilmoqda (PHP, git)..."
apt-get update -qq
DEBIAN_FRONTEND=noninteractive apt-get install -y -qq php-cli php-curl php-sqlite3 php-mbstring git ca-certificates >/dev/null

echo "==> 2/5 Server vaqti Toshkentga sozlanmoqda..."
timedatectl set-timezone Asia/Tashkent || true

echo "==> 3/5 Bot uchun alohida foydalanuvchi (botuser)..."
id -u botuser >/dev/null 2>&1 || useradd --system --home "$APP_DIR" --shell /usr/sbin/nologin botuser

echo "==> 4/5 Kod GitHub'dan yuklanmoqda..."
if [ -d "$APP_DIR/.git" ]; then
    git -C "$APP_DIR" pull --ff-only
else
    git clone -q "$REPO" "$APP_DIR"
fi
mkdir -p "$APP_DIR/data"
chown -R botuser:botuser "$APP_DIR"
git config --system --add safe.directory "$APP_DIR"

echo "==> 5/5 Avtomatik ishga tushish (systemd) sozlanmoqda..."
cp "$APP_DIR/deploy/$SERVICE.service" /etc/systemd/system/
systemctl daemon-reload
systemctl enable "$SERVICE" >/dev/null

echo
if [ -f "$APP_DIR/config.php" ]; then
    systemctl restart "$SERVICE"
    sleep 3
    systemctl --no-pager --lines=5 status "$SERVICE" || true
    echo
    echo "✅ Bot ishga tushdi!"
else
    echo "✅ O'rnatildi. Endi config.php ni serverga yuklang:"
    echo "     scp config.php root@SERVER_IP:$APP_DIR/"
    echo "   So'ng serverda:"
    echo "     chown botuser:botuser $APP_DIR/config.php && systemctl start $SERVICE"
fi
