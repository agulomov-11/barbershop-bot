<?php
// Bu faylni "config.php" nomi bilan nusxa qiling va o'z ma'lumotlaringizni yozing.
return [
    // @BotFather dan olingan token (/newbot buyrug'i)
    'token' => 'BU_YERGA_TOKENNI_YOZING',

    // Sartaroshning Telegram ID raqami — yangi navbatlar haqida xabar shunga boradi.
    // Bilish uchun: botni ishga tushirib, unga /myid deb yozing. Bo'sh qolsa — xabar yuborilmaydi.
    'admin_id' => '',

    // Sartaroshxona haqida
    'shop_name'  => 'Barber Shop',
    'address'    => 'Toshkent sh., Chilonzor tumani, 1-mavze',
    'shop_phone' => '+998 90 123 45 67',

    // Ish jadvali
    'timezone'     => 'Asia/Tashkent',
    'work_start'   => '09:00',
    'work_end'     => '20:00',
    'slot_minutes' => 60,   // bitta mijozga ajratiladigan vaqt (daqiqa)
    'days_ahead'   => 7,    // necha kun oldinga yozilish mumkin
    'days_off'     => [7],  // dam olish kunlari: 1 = Dushanba ... 7 = Yakshanba

    // Bitta mijoz bir vaqtda nechta navbat ola oladi
    'max_active_bookings' => 2,

    // Xizmatlar va narxlar (so'mda). Bo'sh qoldirilsa [] — xizmat so'ralmaydi.
    'services' => [
        ['name' => 'Soch olish',          'price' => 50000],
        ['name' => 'Soqol olish',         'price' => 30000],
        ['name' => 'Soch + soqol',        'price' => 70000],
        ['name' => 'Bolalar soch olishi', 'price' => 40000],
    ],

    // Navbatdan necha daqiqa oldin mijozga eslatma yuborilsin (0 — yuborilmaydi)
    'reminder_minutes' => 60,

    // Bron oynasi (Mini App) manzili, https bilan. Bo'sh qolsa, tugmali usul ishlaydi.
    'webapp_url' => '',

    // Xaritadagi joylashuv ("Ma'lumot" bosilganda yuboriladi). Bilmasangiz null qoldiring.
    // Google Maps'da joyni bosib turing — chiqqan ikki raqam: lat, lng
    'location' => null, // masalan: ['lat' => 40.6200, 'lng' => 72.5100],
];
