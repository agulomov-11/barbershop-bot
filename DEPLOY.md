# 🚀 Botni serverga joylash (24/7)

Bot serverda kun-tun ishlaydi, kompyuter o'chiq bo'lsa ham. Server qayta yoqilsa yoki bot to'xtab qolsa, o'zi ishga tushadi.
Sahifa doimiy `https://` manzil oladi, tunnel va `jadval` tarmog'i kerak bo'lmaydi.

## 1. Server olish
VPS, **Ubuntu 24.04**, doimiy **IPv4** bilan. Eng kichik tarif yetadi (1 CPU, 1 GB RAM).
Server yaratayotganda SSH kalitning ochiq qismini (`.pub`) qo'ying.

## 2. O'rnatish
```
ssh root@SERVER_IP
curl -fsSL https://raw.githubusercontent.com/agulomov-11/barbershop-bot/main/deploy/install.sh | bash
```
Oxirgi qatorda `api_url: https://...` chiqadi, keyingi qadamda kerak.

## 3. Ma'lumotlarni ko'chirish
> ⚠️ Avval kompyuterdagi botni to'xtating va avtomatik yoqilishini o'chiring. Bitta token bilan ikki joyda ishlab bo'lmaydi.

1. `config.php` ga qo'shing: `'api_url' => 'https://...',`
2. Kompyuterda:
```
scp config.php root@SERVER_IP:/opt/barbershop-bot/
scp data/bot.sqlite root@SERVER_IP:/opt/barbershop-bot/data/
```
3. Serverda:
```
bash /opt/barbershop-bot/deploy/permissions.sh && systemctl restart barbershop-bot
```
4. `docs/api.json` faylini yaratib, GitHub'ga yuklang: `{"a":"https://..."}`. Sahifa shu manzilga ulanadi.

## 4. Tekshirish
```
systemctl status barbershop-bot      # "active (running)" bo'lishi kerak
journalctl -u barbershop-bot -f      # jonli log (chiqish: Ctrl + C)
curl https://.../                    # {"service":"navbat"}
```

## Kundalik ishlar
| Vazifa | Serverdagi buyruq |
|---|---|
| Yangi kodni olish | `bash /opt/barbershop-bot/deploy/update.sh` |
| Sozlamani o'zgartirish | `nano /opt/barbershop-bot/config.php`, so'ng `systemctl restart barbershop-bot` |
| To'xtatish / yoqish | `systemctl stop barbershop-bot` / `systemctl start barbershop-bot` |

Baza har kuni `data/backup/` ga nusxalanadi. Vaqti-vaqti bilan nusxani kompyuterga ham oling.

## Shu serverga boshqa loyiha qo'shish
Har bir loyiha alohida turadi: o'z papkasi (`/opt/nomi`), o'z foydalanuvchisi, o'z systemd xizmati.
Sayt bo'lsa, `/etc/caddy/sites/nomi.caddy` faylini qo'shing va `systemctl reload caddy` qiling.
