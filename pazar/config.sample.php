<?php
// Bu dosyayı config.php adıyla kopyalayıp doldurun. config.php depoya eklenmez.
return [
    'site_adi'        => 'ToolRaf',
    'slogan'          => 'Talaşlı imalatın fazla stok ve ikinci el pazarı',
    'site_url'        => 'https://pazar.example.com',   // sonda / olmadan
    'eposta_gonderen' => 'bilgi@example.com',
    'yonetici_eposta' => 'bilgi@example.com',           // yeni başvuru bildirimleri buraya gider

    // Her sayfanın altında görünür: unvan, adres, telefon, e-posta, MERSİS no. Alıcı ilk buna bakar.
    'isletmeci'       => "",

    // Yalnız site sahibinin ilanlarında yazar: KDV dahil bu tutar ve üzeri siparişte yurt içi kargo bizden. 0 yazarsanız kapanır.
    'kargo_bizden'    => 5000,

    // Canlıda MySQL: 'mysql:host=localhost;dbname=VERITABANI;charset=utf8mb4'
    'db_dsn'  => 'sqlite:' . __DIR__ . '/data/pazar.sqlite',
    'db_user' => '',
    'db_pass' => '',

    // Test modu: site şifreyle açılır ve arama motorlarına kapalıdır.
    'test_modu'     => true,
    'test_sifresi'  => '',   // boşsa site hiç açılmaz; mutlaka doldurun

    // /kurulum sayfasında ilk yöneticiyi açmak için uzun, rastgele bir metin.
    'kurulum_anahtari' => '',

    // Doluysa e-postalar gönderilmez, bu dosyaya yazılır (geliştirme için).
    'eposta_log' => '',
];
