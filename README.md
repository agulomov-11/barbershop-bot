# 💈 Arslonbek Barbershop: navbatga yozilish boti (PHP)

Telegram bot: mijoz xizmat, kun va vaqtni tanlab navbatga yoziladi. Usta hamma navbatni
va ish jadvalini sahifadan boshqaradi. Bot chatida faqat xabarlar va «📅 Ochish» tugmasi turadi.

## Ishga tushirish
1. PHP 8.1+ (`curl`, `pdo_sqlite`, `mbstring` kengaytmalari bilan)
2. `config.example.php` ni `config.php` ga nusxalang va to'ldiring:
   - `token`: @BotFather dan
   - `admin_id`: botga `/myid` yozib bilib olinadi, bir nechta bo'lsa vergul bilan
   - manzil, telefon, ish vaqti, xizmatlar va narxlar
3. `php bot.php` (to'xtatish: Ctrl + C)

> `config.php` (token) va `data/` (mijozlar bazasi) git'ga yuklanmaydi, ular `.gitignore` da.

## Imkoniyatlar
**Mijoz**
- xizmat → kun → vaqt, oynada yoki tugmalar bilan
- ism va telefon faqat birinchi marta so'raladi
- faqat o'z navbatlarini ko'radi
- vaqtini navbat kunidan oldin 2 martagacha o'zgartiradi, xohlagan payt bekor qiladi
- 3 soatdan kam qolgan bo'lsa, bekor qilishdan oldin ustaga qo'ng'iroq qilish so'raladi
- bir kun oldin (18:00) va 1 soat oldin eslatma oladi

**Usta**
- yangi, o'zgargan va bekor qilingan navbatlar haqida xabar, har kuni 08:00 da kunlik ro'yxat
- barcha navbatlar kun va vaqt tartibida
- vaqtni yoki butun kunni yopish va ochish, yakshanbani ochish
- mijozli kun yopilsa, bot mijozlarga yozadi va ustaga qo'ng'iroq ro'yxatini beradi
- telefon qilgan yoki o'zi kelgan mijozni qo'shish

## Tuzilma
| Fayl | Vazifasi |
|---|---|
| `bot.php` | Kirish nuqtasi: Telegram'dan xabarlarni olib turadi |
| `src/BookingBot.php` | Mijoz qismi |
| `src/AdminPanel.php` | Usta paneli |
| `src/Reminders.php` | Eslatmalar, kunlik ro'yxat, bazaning kunlik nusxasi |
| `src/Schedule.php` | Ish jadvali: kunlar, vaqtlar, tushlik |
| `src/Database.php` | SQLite (`data/bot.sqlite`) |
| `src/Telegram.php` | Telegram Bot API bilan aloqa (curl) |
| `publish.php`, `src/Publisher.php` | Bo'sh/band jadvalini GitHub'dagi `jadval` tarmog'iga yuklaydi |
| `api.php`, `src/PageApi.php`, `src/InitData.php` | Sahifa so'rovlari va Telegram imzosini tekshirish |
| `docs/index.html` | Navbat oynasi (Telegram Mini App) |

## Navbat sahifasi
`docs/index.html` GitHub Pages orqali ochiladi, manzili `config.php` dagi `webapp_url` da.
- **Ochiq jadval:** bot faqat bo'sh/band vaqtlarni GitHub'dagi `jadval` tarmog'iga yuklaydi, ism va telefonsiz (`publish_schedule`).
- **Shaxsiy ma'lumot:** sahifa navbatlarni to'g'ridan-to'g'ri botdan, `api.php` orqali oladi. Har bir so'rovda Telegram imzosi
  tekshiriladi: mijozga faqat o'z navbatlari, `admin_id` dagi ustaga hammasi qaytadi.
- `api.php` internetga Cloudflare tunneli orqali chiqadi (`deploy/windows/run-tunnel.ps1`).
  Buning uchun [cloudflared](https://github.com/cloudflare/cloudflared/releases) ni `data/bin/cloudflared.exe` ga qo'ying.
- Tunnel yoki bot ishlamasa, sahifa faqat ochiq jadvalni ko'rsatadi va tanlangan vaqtni botga havola bilan yuboradi.
- Zaxira: sahifa ochilmay qolsa, usta botga `/panel` yozib, ish jadvalini chatdagi tugmalar bilan boshqara oladi.

## Doimiy ishlatish
**Server (24/7):** [DEPLOY.md](DEPLOY.md)

**Windows**
- `start-bot.bat` botni yoqadi, to'xtab qolsa qayta yoqadi va kompyuterni uxlatmaydi
- `deploy/windows/enable-autostart.ps1` Windows'ga kirganda avtomatik yoqiladigan qiladi
