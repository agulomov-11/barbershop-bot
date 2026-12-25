# Loyiha haqida: yordamchi uchun

Arslonbek Barbershop uchun Telegram navbat boti (PHP 8.2, SQLite). Bot: @arslon_barbershop_bot.
Egasi o'rganuvchi dasturchi, o'zbekcha (lotin) yozadi, ko'pincha telefondan. Javoblar oddiy o'zbek tilida, qisqa bo'lsin.

**Bu papka ishlab turgan haqiqiy bot.** Fayl saqlansa, sahifa so'rovlari (`api.php`) darhol yangi kod bilan ishlaydi.
Shuning uchun har o'zgarishdan keyin testlarni ishga tushiring.

## Qanday ishlaydi

- `bot.php`: Telegram'dan xabarlarni long polling bilan oladi (doimiy ishlaydi).
- `api.php`: navbat sahifasi uchun API. Telegram `initData` imzosi (`src/InitData.php`) tekshiriladi.
- `docs/index.html`: navbat sahifasi (Mini App), GitHub Pages'da: https://agulomov-11.github.io/barbershop-bot/
  O'zgarishi telefonlarda faqat GitHub'ga push qilingandan keyin ko'rinadi.
- `src/`: `BookingBot` (asosiy), `PageApi` (sahifa amallari), `AdminPanel` (usta amallari), `Extras` (sodiqlik, baho, hisobot, xabar, kutish, galereya), `Reminders`,
  `Schedule` (ish vaqti), `Database`, `Telegram`, `Publisher` (ochiq jadvalni `jadval` branchiga yozadi).
- Hozir noutbukda ishlaydi: `start-bot.bat` → `deploy/windows/run-bot.ps1` (bot to'xtasa 5 soniyada qayta yoqadi)
  va `run-tunnel.ps1` (Cloudflare tunnel, manzili `data/api-url.txt` ga yoziladi).
- Botni qayta ishga tushirish (yangi kod chatda ham ishlashi uchun): faqat `bot.php` ni bajarayotgan `php.exe` jarayonini
  to'xtating, `run-bot.ps1` uni 5 soniyada o'zi yoqadi. Oynani yopmang, keyin tunnelni ham, botni ham qaytadan yoqish kerak bo'ladi.
- `run-bot.ps1` ni yordamchining terminalidan **to'g'ridan-to'g'ri ishga tushirmang**: u ilova jarayoniga bog'lanib qoladi
  va ilova yoki sessiya qayta ishga tushganda bot, tunnel va API bilan birga o'chib ketadi (2026-12-22 da shunday bo'ldi).
  Mustaqil ishga tushirish: `Invoke-CimMethod Win32_Process -MethodName Create -Arguments @{CommandLine='powershell.exe -NoProfile -ExecutionPolicy Bypass -File "<papka>\deploy\windows\run-bot.ps1"'}`
  (ota jarayon `WmiPrvSE.exe` bo'ladi) yoki Desktop'dagi `start-bot.bat` ni foydalanuvchining o'zi ochadi.
- **2026-12-25 dan serverda ishlaydi** (`/opt/barbershop-bot`, `barbershop-bot` xizmati, https://barber.95-217-239-52.sslip.io), shu serverda quiz bot ham bor. Yangilash: `deploy/update.sh`. Noutbukda yoqilmasin: `data/serverda.txt` shuni to'sadi.

## Testlar

```
C:\xampp\php\php.exe tests/run.php        # 312 ta tekshiruv, soxta Telegram bilan, haqiqiy bazaga tegmaydi
C:\xampp\php\php.exe tests/livecheck.php  # ishlab turgan botni tekshiradi (faqat o'qiydi)
```

Yangi imkoniyat qo'shsangiz, `tests/test_all.php` (chat), `tests/test_page.php` (sahifa) yoki `tests/test_extras.php` (sodiqlik, baho, hisobot, xabar, kutish, galereya) ga tekshiruv qo'shing.
Kod PHP 8.1 bilan ham ishlashi kerak (masalan, trait ichida konstanta bo'lmaydi).

## Kod yozish qoidalari (oldingi xatolardan)

Chat va sahifa bir vaqtda bitta bazaga yozadi. Shuning uchun:

1. Yozuvni cheklaydigan har bir qoida (bo'sh vaqt, navbatlar soni, o'zgartirishlar soni) yozuv bilan **bitta qulf ichida**
   tekshiriladi: `Database::locked()`. PHP'da oldindan tekshirish faqat foydalanuvchiga tushuntirish uchun.
2. Hech narsa o'zgartirmasligi mumkin bo'lgan yozuvning natijasi (`cancelBooking`, `moveBooking`, `addBooking`)
   **tekshiriladi**, keyingina mijozga yoki ustaga xabar yuboriladi.
3. Ochilgan narsa (`ob_start`, tranzaksiya, fayl) xato bo'lganda ham yopiladi.
4. `config.php` dagi qiymat (dam olish kunlari, vaqt mintaqasi, narxlar, chegaralar) kodda yoki sahifada **qayta yozilmaydi**.
5. Har katak uchun alohida so'rov emas: kun ma'lumoti bir marta o'qiladi.
6. Poyga (ikki tomon bir vaqtda) tuzatilsa, ikki tomonni aralashtiradigan test yoziladi
   va tuzatishsiz bu test yiqilishi tekshiriladi.

## Maxfiylik: buzmang

- `config.php` (bot tokeni, usta ID) va `data/` (mijozlar bazasi: ism, telefon) **hech qachon** GitHub'ga va chatga chiqmaydi.
  Ikkalasi `.gitignore` da. Ularni o'qib, ichidagini ko'rsatmang.
- Ochiq joyga (GitHub, `jadval` branchi) faqat bo'sh/band vaqt chiqadi, ism va telefon emas.
- Mijoz faqat o'z navbatlarini ko'radi; hammasini faqat usta (`admin_id`) ko'radi.
- `data/bot.sqlite` ni o'zgartirishdan oldin nusxa oling (`data/backup/`).

## Kelishilgan qoidalar

- Sodiqlik: 5 marta soch olish yoki soch va soqol uchun kelsa, 6-si 50% chegirmali. Kelmagan va bekor qilingan navbat sanalmaydi.
  Chegirmali navbat bekor bo'lsa yoki kelmasa, huquq qaytadi. Sozlamasi: config'dagi `loyalty` (yozilmasa standart, `null` bo'lsa o'chiq).
- Usta sahifada vaqti o'tgan navbatni «Kelmadi» deb belgilaydi (2 kun orqagacha). Yangi navbatda «oldin N marta kelmagan» ogohlantirishi chiqadi.
- Xizmat tugaganidan 1 soat keyin mijozdan baho (1–5) so'raladi, faqat 09:00–22:30 da. 3 va undan past bo'lsa fikr so'raladi.
- Galereya: usta botga rasm yuboradi, rasm `data/gallery` ga tushadi va api.php `/g/<nom>.jpg` orqali beradi. GitHub'ga chiqmaydi.
  Yuzi ko'rinadigan rasmga mijozdan ruxsat olinadi.
- Kutish ro'yxati: to'la kunni tanlagan mijozga bo'sh vaqt chiqsa bir marta xabar boradi (08:00 dan ish tugaguncha).
- Hammaga xabar: usta sahifadagi «Ko'proq» bo'limidan yozadi, bot har aylanishda 20 tadan yuboradi.

- Mijozlarga ustani «Arslon aka» demang. «Bron» so'zini ishlatmang: «navbat», «band qilish» deng.
- Vaqtni o'zgartirish faqat navbat kunidan oldin, ko'pi bilan 2 marta. 3-urinishda «Navbat qolsin» / «Bekor qilish» taklif qilinadi.
- Bekor qilish doim mumkin. 3 soatdan kam qolganda avval +998 88 999 37 30 ga qo'ng'iroq qilish so'raladi.
- Navbat darhol tasdiqlanadi. Usta xabar oladi, har kuni 08:00 da kun ro'yxati keladi.
  Mijozga eslatma: bir kun oldin 18:00 da va 1 soat oldin.
- Ish vaqti 10:00–22:00, tushlik 12:30–13:30, yakshanba dam, 7 kun oldindan yoziladi. Vaqt Toshkent bo'yicha (UTC+5).
- Xizmatlar va narxlar `config.php` da. SMS yo'q.
- Hamma ish sahifada bo'ladi; chatda faqat xabarlar va «📅 Ochish» tugmasi. Usta uchun zaxira: `/panel`.

## Git

- Repo: github.com/agulomov-11/barbershop-bot, branch `main`. `jadval` branchini bot o'zi yozadi, qo'lda tegmang.
- Commit va push faqat egasi so'raganda.
