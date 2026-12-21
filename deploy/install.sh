#!/usr/bin/env bash
# Botni toza Ubuntu 24.04 serverga o'rnatadi. root sifatida:
#   curl -fsSL https://raw.githubusercontent.com/agulomov-11/barbershop-bot/main/deploy/install.sh | bash
# Qayta ishga tushirsa ham bo'ladi: config.php va data/ ga tegmaydi.
set -euo pipefail

APP_DIR=/opt/barbershop-bot
REPO=https://github.com/agulomov-11/barbershop-bot.git
SERVICE=barbershop-bot
export DEBIAN_FRONTEND=noninteractive

if [ "$(id -u)" -ne 0 ]; then
    echo "Bu skriptni root sifatida ishga tushiring." >&2
    exit 1
fi

echo "==> 1/6 Kerakli dasturlar (PHP, git, Caddy)..."
apt-get update -qq
apt-get install -y -qq php-cli php-fpm php-curl php-sqlite3 php-mbstring git curl gnupg ca-certificates ufw unattended-upgrades >/dev/null
if ! command -v caddy >/dev/null; then
    curl -1sLf https://dl.cloudsmith.io/public/caddy/stable/gpg.key | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
    curl -1sLf https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt > /etc/apt/sources.list.d/caddy-stable.list
    chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg /etc/apt/sources.list.d/caddy-stable.list
    apt-get update -qq
    apt-get install -y -qq caddy >/dev/null
fi
timedatectl set-timezone Asia/Tashkent || true

echo "==> 2/6 Himoya: faqat SSH va sayt portlari ochiq..."
ufw allow OpenSSH >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw --force enable >/dev/null
systemctl enable --now unattended-upgrades >/dev/null 2>&1 || true
# Parol bilan kirish faqat SSH kalit qo'yilgan bo'lsa o'chiriladi, aks holda server yopilib qoladi
if [ -s /root/.ssh/authorized_keys ]; then
    printf 'PasswordAuthentication no\nPermitRootLogin prohibit-password\n' > /etc/ssh/sshd_config.d/00-faqat-kalit.conf
    sshd -t && systemctl reload ssh
fi

echo "==> 3/6 Kod GitHub'dan yuklanmoqda..."
id -u botuser >/dev/null 2>&1 || useradd --system --home "$APP_DIR" --shell /usr/sbin/nologin botuser
if [ -d "$APP_DIR/.git" ]; then
    git -C "$APP_DIR" pull -q --ff-only
else
    git clone -q "$REPO" "$APP_DIR"
fi
bash "$APP_DIR/deploy/permissions.sh"

echo "==> 4/6 Bot doimiy ishlaydigan qilinmoqda..."
cp "$APP_DIR/deploy/$SERVICE.service" /etc/systemd/system/
systemctl daemon-reload
systemctl enable "$SERVICE" >/dev/null 2>&1

echo "==> 5/6 Sahifa uchun himoyalangan manzil (https)..."
PHP_V=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
cp "$APP_DIR/deploy/php-fpm.conf" "/etc/php/$PHP_V/fpm/pool.d/barbershop.conf"
"php-fpm$PHP_V" -t 2>/dev/null
systemctl restart "php$PHP_V-fpm"

IP=$(curl -4 -fsS -m 10 https://api.ipify.org)
HOST="${IP//./-}.sslip.io"
mkdir -p /etc/caddy/sites
sed "s/__HOST__/$HOST/" "$APP_DIR/deploy/Caddyfile" > /etc/caddy/sites/barbershop.caddy
# Har bir loyiha /etc/caddy/sites/ da alohida faylda turadi
grep -qs 'import sites/\*' /etc/caddy/Caddyfile || echo 'import sites/*.caddy' > /etc/caddy/Caddyfile
caddy validate --config /etc/caddy/Caddyfile >/dev/null 2>&1
systemctl reload-or-restart caddy

echo "==> 6/6 Yakunlash..."
if [ -f "$APP_DIR/config.php" ]; then
    systemctl restart "$SERVICE"
    sleep 3
    systemctl --no-pager --lines=5 status "$SERVICE" || true
    echo "✅ Bot ishga tushdi"
else
    echo "✅ O'rnatildi. Endi config.php ni yuklash kerak (DEPLOY.md, 3-qadam)."
fi
echo "api_url: https://$HOST"
