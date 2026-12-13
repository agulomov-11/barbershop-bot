# 🚀 Botni serverga joylash (24/7 ishlashi uchun)

Natija: bot serverda kun-tun ishlaydi, kompyuteringiz o'chiq bo'lsa ham.
Server qayta yoqilsa yoki bot xato bilan to'xtasa — o'zi qayta ishga tushadi.

## 1. Server olish
Har qanday **VPS**, operatsion tizim: **Ubuntu 22.04 yoki 24.04**.
Eng kichik tarif yetarli (1 CPU, 1 GB RAM).

| Provayder | Taxminiy narx |
|---|---|
| Hetzner (CX22) | ~4 € / oy |
| DigitalOcean, Vultr | ~4–6 $ / oy |
| O'zbek hostinglari (VPS) | ~30–60 ming so'm / oy |

Server yaratilgach sizga **IP manzil** (masalan `65.21.10.20`) va **root parol** beriladi.

## 2. Serverga ulanish
Kompyuterda PowerShell (yoki telefonda Termius ilovasi):
```
ssh root@SERVER_IP
```

## 3. Botni o'rnatish (bitta buyruq)
Serverda:
```
curl -fsSL https://raw.githubusercontent.com/agulomov-11/barbershop-bot/main/deploy/install.sh | bash
```
Skript PHP'ni o'rnatadi, kodni GitHub'dan oladi va avtomatik ishga tushishni sozlaydi.

## 4. config.php ni yuklash
> ⚠️ Avval kompyuteringizdagi botni to'xtating (Ctrl + C). Bitta token bilan ikki joyda ishlab bo'lmaydi.

Kompyuterda, `barbershop-bot` papkasida PowerShell:
```
scp config.php root@SERVER_IP:/opt/barbershop-bot/
```
Eski navbatlar ham kerak bo'lsa:
```
scp data/bot.sqlite root@SERVER_IP:/opt/barbershop-bot/data/
```
So'ng serverda:
```
chown -R botuser:botuser /opt/barbershop-bot && systemctl start barbershop-bot
```

## 5. Tekshirish
```
systemctl status barbershop-bot      # "active (running)" bo'lishi kerak
journalctl -u barbershop-bot -f      # jonli log (chiqish: Ctrl + C)
```

## Kundalik ishlar
| Vazifa | Serverdagi buyruq |
|---|---|
| Yangi kodni GitHub'dan olish | `bash /opt/barbershop-bot/deploy/update.sh` |
| Sozlamalarni o'zgartirish | `nano /opt/barbershop-bot/config.php`, so'ng `systemctl restart barbershop-bot` |
| Botni to'xtatish / yoqish | `systemctl stop barbershop-bot` / `systemctl start barbershop-bot` |
| Bazani zaxiralash (kompyuterga) | `scp root@SERVER_IP:/opt/barbershop-bot/data/bot.sqlite .` |

## Telefondan ishlash tartibi
1. claude.ai/code (yoki Claude ilovasi) → `barbershop-bot` reposida sessiya → kodni o'zgartirish → GitHub'ga push
2. Termius ilovasi orqali serverga ulanib: `bash /opt/barbershop-bot/deploy/update.sh`
