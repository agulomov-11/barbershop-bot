# 💈 Sartaroshxona — navbatga yozilish boti (PHP)

Telegram bot: mijoz kun → vaqt → xizmat → telefon → izoh tanlab navbatga yoziladi.
Band vaqtlar 🔴, bo'sh vaqtlar 🟢 ko'rinadi. Sartarosh (admin) jadvalni bot ichidan boshqaradi.

## Ishga tushirish
1. PHP 8.1+ (`curl`, `pdo_sqlite`, `mbstring` kengaytmalari bilan)
2. `config.example.php` ni `config.php` ga nusxalang va to'ldiring:
   - `token` — @BotFather dan
   - `admin_id` — botga `/myid` yozib bilib olinadi
   - sartaroshxona nomi, manzil, ish vaqti, xizmatlar va narxlar
3. `php bot.php` (to'xtatish: Ctrl + C)

> `config.php` (token) va `data/` (mijozlar bazasi) git'ga yuklanmaydi — `.gitignore` da.

## Tuzilma
| Fayl | Vazifasi |
|---|---|
| `bot.php` | Kirish nuqtasi: long polling sikli, eslatmalarni yuborish |
| `src/BookingBot.php` | Botning barcha mantiqi: mijoz oqimi va admin paneli |
| `src/Schedule.php` | Ish jadvali: kunlar, vaqtlar, o'tgan vaqtni aniqlash |
| `src/Database.php` | SQLite (`data/bot.sqlite`): navbatlar, yopiq vaqtlar, holatlar |
| `src/Telegram.php` | Telegram Bot API bilan aloqa (curl) |

## Imkoniyatlar
**Mijoz:** navbatga yozilish, xizmat va narx tanlash, oldingi raqamni qayta ishlatish,
izoh qoldirish, o'z navbatlarini ko'rish va bekor qilish, 1 soat oldin eslatma.

**Admin:** yangi va bekor qilingan navbatlar haqida xabar, 📒 bugungi va 📅 ertangi ro'yxat,
🛠 jadvalni boshqarish (vaqtni va butun kunni yopish/ochish, mijoz navbatini bekor qilish).

## Rejadagi g'oyalar
- Bir nechta sartarosh (usta tanlash)
- Webhook rejimi
- Statistika: kunlik/oylik mijozlar va daromad

## Serverga joylash
24/7 ishlashi uchun: [DEPLOY.md](DEPLOY.md)

## Bron oynasi (Mini App)
`docs/index.html` GitHub Pages orqali ochiladi, manzili `config.php` dagi `webapp_url` da.
Bot jadvalni manzil ichida beradi (faqat bo'sh/band, mijoz ma'lumotisiz), tanlovni esa qayta tekshiradi.
`webapp_url` bo'sh bo'lsa, faqat tugmali usul ishlaydi.

## Windows'da doimiy ishlatish
- `start-bot.bat` botni yoqadi, to'xtab qolsa qayta yoqadi va kompyuterni uxlatmaydi
- `deploy/windows/enable-autostart.ps1` Windows'ga kirganda avtomatik yoqiladigan qiladi
