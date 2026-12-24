<?php
// Bu faylni "config.php" nomi bilan nusxa qiling va o'z ma'lumotlaringizni yozing.
return [
    // @BotFather dan olingan token (/newbot buyrug'i)
    'token' => 'BU_YERGA_TOKENNI_YOZING',

    // Ustaning Telegram ID raqami. Bilish uchun botga /myid deb yozadi.
    // Bir nechta odam bo'lsa, vergul bilan: '111111111, 222222222'
    'admin_id' => '',

    // Sartaroshxona haqida
    'shop_name'  => 'Arslonbek Barbershop',
    'address'    => 'Sartaroshxona manzili',
    'shop_phone' => '+998 90 123 45 67',

    // Ish jadvali
    'timezone'     => 'Asia/Tashkent',
    'work_start'   => '10:00',
    'work_end'     => '22:00',
    'break_start'  => '12:30', // tushlik
    'break_end'    => '13:30',
    'slot_minutes' => 30,      // jadval qadami, xizmatlar davomiyligi shunga bo'linsin
    'days_ahead'   => 7,       // necha kun oldinga yozilish mumkin
    'days_off'     => [7],     // 1 = Dushanba ... 7 = Yakshanba. Usta botda alohida ocha oladi

    // Xizmatlar: narxi so'mda, davomiyligi daqiqada
    'services' => [
        ['name' => 'Soch olish',    'price' => 30000,  'minutes' => 60],
        ['name' => 'Soch va soqol', 'price' => 50000,  'minutes' => 60],
        ['name' => 'Bolalar uchun', 'price' => 25000,  'minutes' => 30],
        ['name' => 'Faqat soqol',   'price' => 25000,  'minutes' => 30],
        ['name' => 'Kuyov xizmati', 'price' => 100000, 'minutes' => 60],
    ],

    // Qoidalar
    'max_active_bookings' => 2, // bitta mijozda bir vaqtda nechta navbat
    'max_changes'         => 2, // bitta navbatni necha marta o'zgartirish mumkin
    'late_cancel_hours'   => 3, // shundan kam qolsa, bekor qilishdan oldin qo'ng'iroq so'raladi

    // Eslatmalar
    'daily_list_time'   => '08:00', // ustaga bugungi ro'yxat
    'day_reminder_time' => '18:00', // mijozga bir kun oldin
    'reminder_minutes'  => 60,      // mijozga navbatdan necha daqiqa oldin

    // Navbat oynasi (Mini App) manzili, https bilan. Bo'sh qolsa, tugmali usul ishlaydi.
    'webapp_url' => '',

    // «Ochish» tugmasi uchun: bot bo'sh/band jadvalini GitHub'dagi "jadval" tarmog'iga yuklab turadi.
    // Ism va telefon yuklanmaydi. Kompyuterda git sozlangan va repo ochiq (Public) bo'lishi kerak.
    'publish_schedule' => false,

    // Faqat serverda: api.php ning doimiy manzili (https://...). U holda GitHub'ga yuklash kerak emas.
    'api_url' => '',

    // Xaritadagi joylashuv, masalan: ['lat' => 40.6200, 'lng' => 72.5100]
    'location' => null,

    // Sodiqlik: 'paid' ta kelishdan keyingisi 'percent' foiz chegirmali. Faqat shu xizmatlar sanaladi.
    // O'chirish uchun: 'loyalty' => null
    'loyalty' => ['paid' => 5, 'percent' => 50, 'services' => ['Soch olish', 'Soch va soqol']],

    // Xizmat tugagach, necha daqiqadan keyin mijozdan baho so'raladi
    'rating_after_minutes' => 60,
];
