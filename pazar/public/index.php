<?php
declare(strict_types=1);
$yol = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (PHP_SAPI === 'cli-server' && $yol !== '/' && is_file(__DIR__ . $yol)) return false;

require dirname(__DIR__) . '/src/lib.php';
require dirname(__DIR__) . '/src/gorunum.php';
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Istanbul');
set_exception_handler(function (Throwable $t) {
    error_log((string) $t);
    while (ob_get_level()) ob_end_clean();
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><title>Bir sorun oluştu</title><p>Bir sorun oluştu. Biraz sonra yeniden deneyin.</p></html>';
});

if ($yol === '/saglik') { // aksama izleme servisi bu adresi yoklar
    header('Content-Type: text/plain');
    db()->query('SELECT COUNT(*) FROM ilan');
    exit('tamam');
}

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || str_starts_with((string) ayar('site_url'), 'https://');
session_name('pazar');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) hata(403);
$g = fn(string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
$q = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';

if (ayar('test_modu') && empty($_SESSION['test'])) {
    header('X-Robots-Tag: noindex');
    $h = [];
    if ($post && $yol === '/test') {
        if (!sinir('test:' . ip(), 10, 900)) $h[] = 'Çok fazla deneme yapıldı. 15 dakika sonra yeniden deneyin.';
        elseif (ayar('test_sifresi') !== '' && hash_equals((string) ayar('test_sifresi'), $g('sifre'))) { $_SESSION['test'] = 1; git('/'); }
        else $h[] = 'Şifre yanlış.';
    }
    http_response_code($h ? 422 : 200);
    exit('<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>Test girişi</title><link rel="stylesheet" href="/assets/stil.css"><main class="en dar"><h1>' . e(ayar('site_adi')) . '</h1><p>Site hazırlanıyor. Test şifresiyle girebilirsiniz.</p>' . hatalar($h) . '<form class="form" method="post" action="/test">' . csrf_alan() . alan('sifre', 'Test şifresi', [], 'required', 'password') . '<button class="dugme">Giriş</button></form></main></html>');
}

$p = explode('/', trim($yol, '/'));
$rota = $p[0];

switch ($rota) {
case '':
    $son = hepsi(ILAN_SEC . "WHERE i.durum = 'yayinda' AND f.durum = 'onayli' AND f.ev = 0 ORDER BY i.yayin DESC LIMIT 8");
    $ev  = hepsi(ILAN_SEC . "WHERE i.durum = 'yayinda' AND f.durum = 'onayli' AND f.ev = 1 ORDER BY i.yayin DESC LIMIT 4");
    $say = array_column(hepsi("SELECT i.kategori, COUNT(*) n FROM ilan i JOIN firma f ON f.id = i.firma_id WHERE i.durum = 'yayinda' AND f.durum = 'onayli' GROUP BY i.kategori"), 'n', 'kategori');
    ob_start(); ?>
<section class="acilis">
  <h1>Rafta bekleyen takım, başka bir tezgâhta lazım.</h1>
  <p>Firmalar fazla stoklarını, açık kutularını ve ikinci el tezgâhlarını kendileri ilan verir. Alıcı doğrudan satıcıyla görüşür.</p>
  <form class="arama" action="/ilanlar" role="search"><label class="gizli" for="q">Ürün, marka veya kod ara</label><input id="q" name="q" type="search" placeholder="Örnek: APKT 1604, Ø10 freze, BT40"><button class="dugme">Ara</button></form>
</section>
<ul class="kategoriler"><?php foreach (KATEGORILER as $k => $t): ?><li><a href="/ilanlar?kategori=<?= $k ?>"><?= e($t) ?> <span><?= (int) ($say[$k] ?? 0) ?></span></a></li><?php endforeach ?></ul>
<h2>Son ilanlar</h2>
<?php if ($son): ?><ul class="kartlar"><?= implode('', array_map('kart', $son)) ?></ul><p><a href="/ilanlar">Bütün ilanlar</a></p>
<?php else: ?><div class="bos"><p>Henüz ilan yok. Fazla stoğunuzu ilk siz yayınlayın.</p><a class="dugme" href="/kayit">Firmanızı kaydedin</a></div><?php endif ?>
<?php if ($ev): ?><h2>Site sahibinin ürünleri</h2><p class="soluk">Bu ürünleri siteyi işleten firma satar.</p><ul class="kartlar"><?= implode('', array_map('kart', $ev)) ?></ul><?php endif;
    sayfa('', ob_get_clean(), ayar('slogan'));

case 'ilanlar':
    $w = "WHERE i.durum = 'yayinda' AND f.durum = 'onayli'"; $a = [];
    foreach (array_slice(array_filter(explode(' ', sade($q('q')))), 0, 8) as $s) { $w .= " AND i.ara LIKE ? ESCAPE '!'"; $a[] = '%' . strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; }
    if (isset(KATEGORILER[$q('kategori')])) { $w .= ' AND i.kategori = ?'; $a[] = $q('kategori'); }
    if (isset(DURUMLAR[$q('durum')])) { $w .= ' AND i.durum_urun = ?'; $a[] = $q('durum'); }
    if ($q('ihracat')) $w .= ' AND i.ihracat = 1';
    foreach (['cap_min' => '>=', 'cap_max' => '<='] as $k => $op) if (($c = sayi_oku($q($k))) !== null) { $w .= " AND i.cap $op " . sprintf('%.3F', $c); }
    $n = sayi("SELECT COUNT(*) FROM ilan i JOIN firma f ON f.id = i.firma_id $w", $a);
    $sf = max(1, min((int) $q('s') ?: 1, max(1, (int) ceil($n / 24))));
    $liste = hepsi(ILAN_SEC . "$w ORDER BY i.yayin DESC, i.id DESC LIMIT 24 OFFSET " . ($sf - 1) * 24, $a);
    $bag = fn(int $s) => '/ilanlar?' . e(http_build_query(array_filter(['q' => $q('q'), 'kategori' => $q('kategori'), 'durum' => $q('durum'), 'cap_min' => $q('cap_min'), 'cap_max' => $q('cap_max'), 'ihracat' => $q('ihracat'), 's' => $s])));
    ob_start(); ?>
<h1><?= e(KATEGORILER[$q('kategori')] ?? 'İlanlar') ?></h1>
<div class="liste"><form class="suzgec form" action="/ilanlar">
  <?= alan('q', 'Ürün, marka veya kod', ['q' => $q('q')], '', 'search') ?>
  <?= secim('kategori', 'Kategori', KATEGORILER, $q('kategori'), 'Hepsi') ?>
  <?= secim('durum', 'Ürün durumu', DURUMLAR, $q('durum'), 'Hepsi') ?>
  <div class="ikili"><?= alan('cap_min', 'Çap en az (mm)', ['cap_min' => $q('cap_min')], 'inputmode="decimal"') . alan('cap_max', 'Çap en çok', ['cap_max' => $q('cap_max')], 'inputmode="decimal"') ?></div>
  <label class="onay"><input type="checkbox" name="ihracat" value="1"<?= $q('ihracat') ? ' checked' : '' ?>> Yurt dışına satılabilir</label>
  <button class="dugme">Süz</button>
</form><div>
<p class="soluk"><?= $n ?> ilan</p>
<?php if ($liste): ?><ul class="kartlar"><?= implode('', array_map('kart', $liste)) ?></ul><?php else: ?><div class="bos"><p>Bu aramaya uyan ilan yok. Daha kısa bir kod deneyin veya süzgeçleri temizleyin.</p><a href="/ilanlar">Bütün ilanlar</a></div><?php endif ?>
<?php if ($n > 24): ?><p class="sayfalar"><?php if ($sf > 1): ?><a href="<?= $bag($sf - 1) ?>">Önceki</a> <?php endif ?>Sayfa <?= $sf ?> / <?= (int) ceil($n / 24) ?><?php if ($sf * 24 < $n): ?> <a href="<?= $bag($sf + 1) ?>">Sonraki</a><?php endif ?></p><?php endif ?>
</div></div><?php
    sayfa(KATEGORILER[$q('kategori')] ?? 'İlanlar', ob_get_clean());

case 'ilan':
    $f = ben();
    $i = bir(ILAN_SEC . 'WHERE i.id = ?', [(int) ($p[1] ?? 0)]);
    $gorebilir = $i && $f && ($f['yonetici'] || $f['id'] == $i['firma_id']);
    $yayinda = $i && $i['durum'] === 'yayinda' && !hepsi("SELECT 1 FROM firma WHERE id = ? AND durum <> 'onayli'", [$i['firma_id']]);
    if (!$i || (!$yayinda && !$gorebilir)) hata(404);
    $h = []; $v = $_POST;
    if ($post && $yayinda) {
        if ($g('web') !== '') git(ilan_yolu($i), 'Mesajınız iletildi.'); // gizli alanı yalnız botlar doldurur
        $sikayet = $g('islem') === 'sikayet';
        $m = mb_substr($g('metin'), 0, 2000);
        if (mb_strlen($m) < 5) $h[] = $sikayet ? 'Sorunu birkaç kelimeyle yazın.' : 'Mesajınızı yazın.';
        if (!$sikayet) {
            if ($g('ad') === '') $h[] = 'Adınızı yazın.';
            if (!filter_var($g('iletisim'), FILTER_VALIDATE_EMAIL) && !preg_match('/^\+?[\d\s()\-]{10,20}$/', $g('iletisim'))) $h[] = 'Size dönülebilecek bir telefon veya e-posta yazın.';
        }
        if (!$h && !sinir('mesaj:' . ip(), 10, 3600)) hata(429);
        if (!$h && $sikayet) {
            sorgu('INSERT INTO sikayet (ilan_id, metin, kayit) VALUES (?, ?, ?)', [$i['id'], $m, time()]);
            eposta((string) ayar('yonetici_eposta'), 'İlan bildirimi: ' . $i['baslik'], $m . "\n\n" . ayar('site_url') . '/yonetim');
            git(ilan_yolu($i), 'Bildiriminiz alındı. İlanı inceleyeceğiz.');
        }
        if (!$h) {
            sorgu('INSERT INTO mesaj (ilan_id, ad, firma, iletisim, metin, kayit) VALUES (?, ?, ?, ?, ?, ?)', [$i['id'], mb_substr($g('ad'), 0, 120), mb_substr($g('firma'), 0, 200), mb_substr($g('iletisim'), 0, 190), $m, time()]);
            eposta($i['eposta'], 'İlanınıza mesaj geldi: ' . $i['baslik'], $g('ad') . ' ' . $g('firma') . "\n" . $g('iletisim') . "\n\n" . $m);
            git(ilan_yolu($i), 'Mesajınız satıcıya iletildi.');
        }
        http_response_code(422);
    }
    $fotolar = hepsi('SELECT * FROM foto WHERE ilan_id = ? ORDER BY id', [$i['id']]);
    $satir = array_filter(['Ürün durumu' => DURUMLAR[$i['durum_urun']], 'Marka' => $i['marka'], 'Ürün kodu' => $i['kod'], 'Çap' => $i['cap'] !== null ? 'Ø' . cap_yaz($i['cap']) . ' mm' : '', 'Adet' => $i['adet'], 'Yurt dışına satış' => $i['ihracat'] ? 'Satıcı kabul ediyor' : '', 'İlan no' => $i['id']]);
    ob_start(); ?>
<p class="soluk"><a href="/ilanlar">İlanlar</a> / <a href="/ilanlar?kategori=<?= e($i['kategori']) ?>"><?= e(KATEGORILER[$i['kategori']]) ?></a></p>
<?php if (!$yayinda): ?><p class="bildirim">Bu ilan şu an herkese açık değil: <?= e(ILAN_DURUM[$i['durum']]) ?>.</p><?php endif ?>
<?= hatalar($h) ?>
<div class="detay"><div class="fotolar">
<?php foreach ($fotolar as $n => $r): ?><a href="/uploads/<?= e($r['dosya']) ?>"><img src="/uploads/<?= $n ? 'k-' : '' ?><?= e($r['dosya']) ?>" alt="<?= e($i['baslik']) ?>, fotoğraf <?= $n + 1 ?>"></a><?php endforeach ?>
<?php if (!$fotolar): ?><span class="fotosuz">Fotoğraf eklenmemiş</span><?php endif ?>
</div><div>
  <h1><?= e($i['baslik']) ?></h1>
  <p class="fiyat buyuk"><?= e(fiyat_yaz($i)) ?></p><?php if ($i['fiyat'] !== null): ?><p class="soluk">Tamamı için, KDV hariç</p><?php endif ?>
  <table><?php foreach ($satir as $k => $t): ?><tr><th scope="row"><?= $k ?></th><td><?= e($t) ?></td></tr><?php endforeach ?></table>
  <p class="aciklama"><?= nl2br(e($i['aciklama'])) ?></p>
  <section class="satici"><h2><?= e($i['unvan']) ?></h2><p><?= e($i['sehir']) ?><?= $i['ev'] ? '. Bu firma siteyi de işletir.' : '. Vergi numarası kontrol edilmiş firma.' ?></p>
  <?php if ($yayinda): ?><p class="dugmeler"><a class="dugme" href="tel:+<?= e($i['telefon']) ?>">+<?= e($i['telefon']) ?></a> <a class="dugme ikincil" rel="noopener" href="https://wa.me/<?= e($i['telefon']) ?>?text=<?= rawurlencode('Merhaba, ' . ayar('site_adi') . ' sitesindeki "' . $i['baslik'] . '" ilanınız için yazıyorum. ' . ayar('site_url') . '/ilan/' . $i['id']) ?>">WhatsApp'tan yaz</a></p><?php endif ?></section>
  <?php if ($yayinda): ?>
  <p class="uyari">Malı görmeden veya ölçü ve adet için yazılı teyit almadan ödeme yapmayın. Fatura isteyin.</p>
  <form class="form" method="post"><h2>Satıcıya mesaj</h2><?= csrf_alan() ?><input type="hidden" name="islem" value="mesaj"><input class="gizli" name="web" tabindex="-1" autocomplete="off" aria-hidden="true">
    <?= alan('ad', 'Adınız', $v, 'required maxlength="120" autocomplete="name"') . alan('firma', 'Firmanız (isteğe bağlı)', $v, 'maxlength="200" autocomplete="organization"') . alan('iletisim', 'Telefon veya e-posta', $v, 'required maxlength="190"') ?>
    <label>Mesajınız<textarea name="metin" rows="4" maxlength="2000" required><?= $g('islem') === 'mesaj' ? e($g('metin')) : '' ?></textarea></label>
    <p class="soluk">Bilgileriniz yalnızca bu satıcıya iletilir. <a href="/kvkk">Kişisel veriler</a></p><button class="dugme">Mesajı gönder</button></form>
  <details><summary>Bu ilanı bildir</summary><form class="form" method="post"><?= csrf_alan() ?><input type="hidden" name="islem" value="sikayet"><label>Sorun nedir?<textarea name="metin" rows="3" maxlength="2000" required></textarea></label><button class="dugme ikincil">Bildir</button></form></details>
  <?php endif ?>
</div></div><?php
    sayfa($i['baslik'], ob_get_clean(), $i['aciklama']);

case 'kayit':
case 'kurulum':
    $kurulum = $rota === 'kurulum';
    if ($kurulum && (strlen((string) ayar('kurulum_anahtari')) < 16 || sayi('SELECT COUNT(*) FROM firma WHERE yonetici = 1'))) hata(404);
    if (!$kurulum && ben()) git('/panel');
    $h = [];
    if ($post) {
        if (!sinir('kayit:' . ip(), 10, 3600)) hata(429);
        $tel = telefon_oku($g('telefon')); $ep = mb_strtolower($g('eposta'));
        if ($kurulum && !hash_equals((string) ayar('kurulum_anahtari'), $g('anahtar'))) $h[] = 'Kurulum anahtarı yanlış.';
        foreach (['unvan' => 'Firma unvanını', 'yetkili' => 'Yetkili adını', 'sehir' => 'Şehri'] as $k => $t) if ($g($k) === '') $h[] = "$t yazın.";
        if (!vergi_no_gecerli($g('vergi_no'))) $h[] = 'Vergi numarası geçerli değil. 10 haneli vergi no veya şahıs firması için 11 haneli kimlik no yazın.';
        if (!filter_var($ep, FILTER_VALIDATE_EMAIL)) $h[] = 'Geçerli bir e-posta yazın.';
        if (!$tel) $h[] = 'Telefonu alan koduyla yazın. Örnek: 0532 123 45 67';
        if (strlen($g('sifre')) < 10) $h[] = 'Şifre en az 10 karakter olmalı.';
        if (!$g('kabul')) $h[] = 'Kullanım koşullarını kabul edin.';
        if (!$h && sayi('SELECT COUNT(*) FROM firma WHERE eposta = ? OR vergi_no = ?', [$ep, $g('vergi_no')])) $h[] = 'Bu e-posta veya vergi numarasıyla kayıt var. Giriş yapın ya da şifrenizi yenileyin.';
        if (!$h) {
            sorgu('INSERT INTO firma (unvan, vergi_no, yetkili, eposta, telefon, sehir, sifre, durum, yonetici, ev, kayit) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [mb_substr($g('unvan'), 0, 200), $g('vergi_no'), mb_substr($g('yetkili'), 0, 120), $ep, $tel, mb_substr($g('sehir'), 0, 60), password_hash($g('sifre'), PASSWORD_DEFAULT), $kurulum ? 'onayli' : 'bekliyor', (int) $kurulum, (int) $kurulum, time()]);
            $yeni = (int) db()->lastInsertId();
            session_regenerate_id(true);
            $_SESSION['firma'] = $yeni;
            if (!$kurulum) eposta((string) ayar('yonetici_eposta'), 'Yeni firma başvurusu: ' . $g('unvan'), 'Onaylamak için: ' . ayar('site_url') . '/yonetim');
            git('/panel', $kurulum ? 'Yönetici hesabı açıldı.' : 'Başvurunuz alındı. Onaylanınca e-posta göndereceğiz.');
        }
        http_response_code(422);
    }
    sayfa($kurulum ? 'Kurulum' : 'Firma kaydı', '<div class="dar"><h1>' . ($kurulum ? 'Yönetici hesabını açın' : 'Firmanızı kaydedin') . '</h1><p>' . ($kurulum ? 'Bu hesap siteyi yönetir ve sizin ürünlerinizi yayınlar.' : 'Kayıt ve ilan ücretsiz. Yalnızca vergi mükellefi firmalar ilan verebilir; her başvuru elle onaylanır.') . '</p>' . hatalar($h)
        . '<form class="form" method="post">' . csrf_alan() . ($kurulum ? alan('anahtar', 'Kurulum anahtarı', [], 'required', 'password') : '')
        . alan('unvan', 'Firma unvanı', $_POST, 'required maxlength="200" autocomplete="organization"') . alan('vergi_no', 'Vergi numarası', $_POST, 'required inputmode="numeric" maxlength="11"', 'text', 'Sitede gösterilmez.')
        . alan('yetkili', 'Yetkili adı soyadı', $_POST, 'required maxlength="120" autocomplete="name"') . alan('telefon', 'Telefon', $_POST, 'required autocomplete="tel"', 'tel', 'İlanlarınızda alıcılara gösterilir.')
        . alan('sehir', 'Şehir', $_POST, 'required maxlength="60"') . alan('eposta', 'E-posta', $_POST, 'required autocomplete="email"', 'email') . alan('sifre', 'Şifre', [], 'required minlength="10" autocomplete="new-password"', 'password', 'En az 10 karakter.')
        . '<label class="onay"><input type="checkbox" name="kabul" value="1" required> <span><a href="/kosullar">Kullanım koşullarını</a> kabul ediyorum, <a href="/kvkk">kişisel veriler metnini</a> okudum.</span></label><button class="dugme">' . ($kurulum ? 'Hesabı aç' : 'Başvuruyu gönder') . '</button></form></div>');

case 'giris':
    if (ben()) git('/panel');
    $h = [];
    if ($post) {
        if (!sinir('giris:' . ip(), 20, 900) || !sinir('giris:' . mb_substr(mb_strtolower($g('eposta')), 0, 150), 8, 900)) hata(429);
        $f = bir('SELECT * FROM firma WHERE eposta = ?', [mb_strtolower($g('eposta'))]);
        // Hesap yoksa da aynı süre harcanır; e-postanın kayıtlı olup olmadığı anlaşılmaz.
        $tamam = password_verify($g('sifre'), $f['sifre'] ?? '$2y$10$zIOgbbTYExd7qUJxSchUzOaPZC6TVbHN9b6vNCY0yXqZ.MeuK2Q5O');
        if ($f && $tamam && $f['durum'] !== 'engelli') {
            session_regenerate_id(true);
            $_SESSION['firma'] = $f['id'];
            git($f['yonetici'] ? '/yonetim' : '/panel');
        }
        $h[] = 'E-posta veya şifre yanlış.';
        http_response_code(422);
    }
    sayfa('Giriş', '<div class="dar"><h1>Giriş</h1>' . hatalar($h) . '<form class="form" method="post">' . csrf_alan() . alan('eposta', 'E-posta', $_POST, 'required autocomplete="email"', 'email') . alan('sifre', 'Şifre', [], 'required autocomplete="current-password"', 'password') . '<button class="dugme">Giriş yap</button></form><p><a href="/sifre">Şifremi unuttum</a></p><p>Firmanız kayıtlı değilse <a href="/kayit">kaydolun</a>.</p></div>');

case 'cikis':
    if (!$post) git('/');
    unset($_SESSION['firma']);
    session_regenerate_id(true);
    git('/', 'Çıkış yaptınız.');

case 'sifre':
    $kod = $p[1] ?? ''; $h = [];
    $f = $kod ? bir("SELECT * FROM firma WHERE sifir_kod = ? AND sifir_son > ? AND durum <> 'engelli'", [hash('sha256', $kod), time()]) : null;
    if ($kod && !$f) git('/sifre', 'Bağlantının süresi dolmuş. Yeni bağlantı isteyin.');
    if ($post && $f) {
        if (strlen($g('sifre')) < 10) $h[] = 'Şifre en az 10 karakter olmalı.';
        else { sorgu('UPDATE firma SET sifre = ?, sifir_kod = NULL, sifir_son = NULL WHERE id = ?', [password_hash($g('sifre'), PASSWORD_DEFAULT), $f['id']]); git('/giris', 'Şifreniz değişti. Giriş yapabilirsiniz.'); }
    } elseif ($post) {
        if (!sinir('sifre:' . ip(), 5, 3600)) hata(429);
        if ($x = bir("SELECT * FROM firma WHERE eposta = ? AND durum <> 'engelli'", [mb_strtolower($g('eposta'))])) {
            $yeni = bin2hex(random_bytes(24));
            sorgu('UPDATE firma SET sifir_kod = ?, sifir_son = ? WHERE id = ?', [hash('sha256', $yeni), time() + 3600, $x['id']]);
            eposta($x['eposta'], 'Şifre yenileme', "Yeni şifre belirlemek için bir saat içinde açın:\n" . ayar('site_url') . '/sifre/' . $yeni . "\n\nBunu siz istemediyseniz dikkate almayın.");
        }
        git('/giris', 'Bu e-posta kayıtlıysa şifre yenileme bağlantısı gönderildi.');
    }
    sayfa('Şifre yenileme', '<div class="dar"><h1>Şifre yenileme</h1>' . hatalar($h) . '<form class="form" method="post">' . csrf_alan() . ($f ? alan('sifre', 'Yeni şifre', [], 'required minlength="10" autocomplete="new-password"', 'password', 'En az 10 karakter.') . '<button class="dugme">Şifreyi değiştir</button>' : alan('eposta', 'E-posta', [], 'required autocomplete="email"', 'email') . '<button class="dugme">Bağlantı gönder</button>') . '</form></div>');

case 'panel':
    $f = giris_sart();
    $alt = $p[1] ?? '';
    if ($alt === 'ilan') {
        $f = satici_sart();
        $id = (int) ($p[2] ?? 0);
        $i = $id ? bir('SELECT * FROM ilan WHERE id = ? AND firma_id = ?', [$id, $f['id']]) : null;
        if ($id && !$i) hata(404);
        if ($post && $i && in_array($g('islem'), ['pasif', 'satildi', 'yayinda'], true)) {
            // Yalnızca daha önce onaylanmış ilan tekrar yayına alınabilir.
            if ($i['yayin'] && !in_array($i['durum'], ['bekliyor', 'ret'], true)) sorgu('UPDATE ilan SET durum = ? WHERE id = ?', [$g('islem'), $id]);
            git('/panel', 'İlan güncellendi: ' . $i['baslik']);
        }
        if ($post && $i && $g('islem') === 'foto-sil') {
            if ($r = bir('SELECT * FROM foto WHERE id = ? AND ilan_id = ?', [(int) $g('foto'), $id])) {
                sorgu('DELETE FROM foto WHERE id = ?', [$r['id']]);
                foreach (['', 'k-'] as $o) @unlink(__DIR__ . '/uploads/' . $o . $r['dosya']);
            }
            git("/panel/ilan/$id", 'Fotoğraf silindi.');
        }
        $h = []; $v = $i ?? [];
        if ($i) { $v['cap'] = $i['cap'] !== null ? cap_yaz($i['cap']) : ''; $v['fiyat'] = $i['fiyat'] !== null ? str_replace('.', ',', (string) (float) $i['fiyat']) : ''; }
        if ($post) {
            $v = $_POST;
            $cap = $g('cap') === '' ? null : sayi_oku($g('cap')); $fiyat = $g('fiyat') === '' ? null : sayi_oku($g('fiyat'));
            if (mb_strlen($g('baslik')) < 8) $h[] = 'Başlığa ürün, ölçü ve marka yazın (en az 8 karakter).';
            if (!isset(KATEGORILER[$g('kategori')])) $h[] = 'Kategori seçin.';
            if (!isset(DURUMLAR[$g('durum_urun')])) $h[] = 'Ürün durumunu seçin.';
            if (!isset(PARALAR[$g('para')])) $h[] = 'Para birimini seçin.';
            if (!preg_match('/^[1-9]\d{0,6}$/', $g('adet'))) $h[] = 'Adet, 1 veya daha büyük bir tam sayı olmalı.';
            if ($g('cap') !== '' && ($cap === null || $cap > 9999)) $h[] = 'Çapı sayıyla yazın. Örnek: 8,5';
            if ($g('fiyat') !== '' && (!$fiyat || $fiyat > 999999999)) $h[] = 'Fiyatı sayıyla yazın veya "Fiyat sorun" için boş bırakın.';
            if (mb_strlen($g('aciklama')) < 10) $h[] = 'Açıklamada adet, eksik ve kusur bilgisini yazın.';
            if (!$h) {
                $d = [mb_substr($g('baslik'), 0, 160), $g('kategori'), $g('durum_urun'), mb_substr($g('marka'), 0, 80), mb_substr($g('kod'), 0, 80), $cap, (int) $g('adet'), $fiyat, $g('para'), $g('ihracat') ? 1 : 0, mb_substr($g('aciklama'), 0, 5000)];
                $d[] = sade("$d[0] $d[3] $d[4] " . KATEGORILER[$d[1]] . " $d[10]" . ($cap !== null ? ' ' . cap_yaz($cap) : ''));
                $fotoVar = array_filter((array) ($_FILES['foto']['name'] ?? []));
                // Yalnız fiyat veya adet değiştiyse ilan yayında kalır; diğer değişiklikler yeniden onaya gider.
                $ayni = $i && $i['durum'] !== 'ret' && !$fotoVar && [$d[0], $d[1], $d[2], $d[3], $d[4], $d[10]] === [$i['baslik'], $i['kategori'], $i['durum_urun'], $i['marka'], $i['kod'], $i['aciklama']]
                    && ($cap === null ? $i['cap'] === null : $i['cap'] !== null && abs($cap - (float) $i['cap']) < 0.0005);
                if ($i) sorgu('UPDATE ilan SET baslik=?, kategori=?, durum_urun=?, marka=?, kod=?, cap=?, adet=?, fiyat=?, para=?, ihracat=?, aciklama=?, ara=?, durum=? WHERE id=?', [...$d, $ayni ? $i['durum'] : 'bekliyor', $id]);
                else {
                    if (!sinir('ilan:' . $f['id'], 100, 86400)) hata(429);
                    sorgu('INSERT INTO ilan (baslik, kategori, durum_urun, marka, kod, cap, adet, fiyat, para, ihracat, aciklama, ara, firma_id, kayit) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$d, $f['id'], time()]);
                    $id = (int) db()->lastInsertId();
                }
                $fh = foto_kaydet($id, $_FILES['foto'] ?? []);
                if (!$ayni) eposta((string) ayar('yonetici_eposta'), 'Onay bekleyen ilan: ' . $d[0], ayar('site_url') . '/yonetim');
                git($fh ? "/panel/ilan/$id" : '/panel', ($ayni ? 'İlan güncellendi.' : 'İlan onaya gönderildi.') . ($fh ? ' ' . implode(' ', $fh) : ''));
            }
            http_response_code(422);
        }
        $fotolar = $i ? hepsi('SELECT * FROM foto WHERE ilan_id = ? ORDER BY id', [$id]) : [];
        ob_start(); ?>
<div class="dar"><h1><?= $i ? 'İlanı düzenle' : 'Yeni ilan' ?></h1>
<?php if ($i && $i['durum'] === 'ret'): ?><p class="uyari">Düzeltme istendi: <?= e($i['ret_neden']) ?></p><?php endif ?>
<?= hatalar($h) ?><form class="form" method="post" enctype="multipart/form-data"><?= csrf_alan() ?>
<?= alan('baslik', 'Başlık', $v, 'required maxlength="160"', 'text', 'Örnek: Ø10 4 ağız karbür freze, 7 adet, açık kutu') ?>
<div class="ikili"><?= secim('kategori', 'Kategori', KATEGORILER, $v['kategori'] ?? '', 'Seçin') . secim('durum_urun', 'Ürün durumu', DURUMLAR, $v['durum_urun'] ?? '', 'Seçin') ?></div>
<div class="ikili"><?= alan('marka', 'Marka', $v, 'maxlength="80"') . alan('kod', 'Ürün kodu', $v, 'maxlength="80"') ?></div>
<div class="ikili"><?= alan('adet', 'Kalan adet', $v, 'required inputmode="numeric"') . alan('cap', 'Çap (mm)', $v, 'inputmode="decimal"') ?></div>
<div class="ikili"><?= alan('fiyat', 'Toplam fiyat, KDV hariç', $v, 'inputmode="decimal"', 'text', 'Boş kalırsa "Fiyat sorun" yazar.') . secim('para', 'Para birimi', PARALAR, $v['para'] ?? 'TRY') ?></div>
<label>Açıklama<small>Kutudaki eksikleri, kusurları ve teslim şeklini yazın.</small><textarea name="aciklama" rows="6" maxlength="5000" required><?= e($v['aciklama'] ?? '') ?></textarea></label>
<label class="onay"><input type="checkbox" name="ihracat" value="1"<?= !empty($v['ihracat']) ? ' checked' : '' ?>> Yurt dışına da satarım</label>
<label>Fotoğraflar<small>En fazla <?= MAX_FOTO ?> adet. Etiketi ve ürünün kendisini çekin.</small><input type="file" name="foto[]" accept="image/jpeg,image/png,image/webp" multiple></label>
<button class="dugme"><?= $i ? 'Kaydet' : 'Onaya gönder' ?></button></form>
<?php if ($fotolar): ?><h2>Yüklü fotoğraflar</h2><ul class="minik"><?php foreach ($fotolar as $r): ?><li><img src="/uploads/k-<?= e($r['dosya']) ?>" alt=""><form method="post"><?= csrf_alan() ?><input type="hidden" name="islem" value="foto-sil"><input type="hidden" name="foto" value="<?= $r['id'] ?>"><button class="baglanti">Sil</button></form></li><?php endforeach ?></ul><?php endif ?>
</div><?php
        sayfa($i ? 'İlanı düzenle' : 'Yeni ilan', ob_get_clean());
    }
    if ($alt !== '') hata(404);
    $ilanlar = hepsi('SELECT * FROM ilan WHERE firma_id = ? ORDER BY id DESC', [$f['id']]);
    $mesajlar = hepsi('SELECT m.*, i.baslik FROM mesaj m JOIN ilan i ON i.id = m.ilan_id WHERE i.firma_id = ? ORDER BY m.id DESC LIMIT 100', [$f['id']]);
    sorgu('UPDATE mesaj SET okundu = 1 WHERE ilan_id IN (SELECT id FROM ilan WHERE firma_id = ?)', [$f['id']]);
    ob_start(); ?>
<h1><?= e($f['unvan']) ?></h1>
<?php if ($f['durum'] === 'bekliyor'): ?><div class="bos"><p>Başvurunuz inceleniyor. Onaylanınca ilan verebilirsiniz.</p></div><?php else: ?><p><a class="dugme" href="/panel/ilan">Yeni ilan</a></p><?php endif ?>
<?php if ($ilanlar): ?><h2>İlanlarım</h2><div class="kaydir"><table class="tablo"><thead><tr><th>İlan</th><th>Adet</th><th>Fiyat</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>
<?php foreach ($ilanlar as $i): ?><tr><td><a href="<?= e(ilan_yolu($i)) ?>"><?= e($i['baslik']) ?></a><?php if ($i['durum'] === 'ret'): ?><br><small><?= e($i['ret_neden']) ?></small><?php endif ?></td><td><?= $i['adet'] ?></td><td><?= e(fiyat_yaz($i)) ?></td><td><?= ILAN_DURUM[$i['durum']] ?></td><td class="islem"><a href="/panel/ilan/<?= $i['id'] ?>">Düzenle</a>
<?php foreach (['yayinda' => ['pasif' => 'Durdur', 'satildi' => 'Satıldı'], 'pasif' => ['yayinda' => 'Yayına al'], 'satildi' => ['yayinda' => 'Yayına al']][$i['durum']] ?? [] as $k => $t): ?><form method="post" action="/panel/ilan/<?= $i['id'] ?>"><?= csrf_alan() ?><button class="baglanti" name="islem" value="<?= $k ?>"><?= $t ?></button></form><?php endforeach ?></td></tr><?php endforeach ?></tbody></table></div>
<?php elseif ($f['durum'] === 'onayli'): ?><div class="bos"><p>Henüz ilanınız yok. Rafta bekleyen bir ürünle başlayın.</p></div><?php endif ?>
<?php if ($mesajlar): ?><h2>Gelen mesajlar</h2><ul class="mesajlar"><?php foreach ($mesajlar as $m): ?><li<?= $m['okundu'] ? '' : ' class="yeni"' ?>><p><b><?= e($m['ad']) ?></b> <?= e($m['firma']) ?>, <?= e($m['iletisim']) ?></p><p><?= nl2br(e($m['metin'])) ?></p><p class="soluk"><?= e($m['baslik']) ?>, <?= date('d.m.Y H:i', (int) $m['kayit']) ?></p></li><?php endforeach ?></ul><?php endif;
    sayfa('Firmam', ob_get_clean());

case 'yonetim':
    $f = yonetici_sart();
    if ($post) {
        $id = (int) $g('id'); $is = $g('islem');
        if (in_array($is, ['firma-onayla', 'firma-engelle'], true) && ($x = bir('SELECT * FROM firma WHERE id = ? AND yonetici = 0', [$id]))) {
            sorgu('UPDATE firma SET durum = ? WHERE id = ?', [$is === 'firma-onayla' ? 'onayli' : 'engelli', $id]);
            if ($is === 'firma-onayla') eposta($x['eposta'], 'Firmanız onaylandı', 'Artık ilan verebilirsiniz: ' . ayar('site_url') . '/panel/ilan');
            git('/yonetim', $x['unvan'] . ($is === 'firma-onayla' ? ' onaylandı.' : ' engellendi; ilanları yayından kalktı.'));
        }
        if (in_array($is, ['ilan-onayla', 'ilan-ret'], true) && ($x = bir(ILAN_SEC . 'WHERE i.id = ?', [$id]))) {
            if ($is === 'ilan-ret' && $g('neden') === '') git('/yonetim', 'Düzeltme istemek için nedenini yazın.');
            if ($is === 'ilan-onayla') sorgu("UPDATE ilan SET durum = 'yayinda', ret_neden = '', yayin = ? WHERE id = ?", [time(), $id]);
            else sorgu("UPDATE ilan SET durum = 'ret', ret_neden = ? WHERE id = ?", [mb_substr($g('neden'), 0, 400), $id]);
            eposta($x['eposta'], $is === 'ilan-onayla' ? 'İlanınız yayında' : 'İlanınızda düzeltme gerekiyor', $x['baslik'] . "\n" . ($is === 'ilan-ret' ? $g('neden') . "\n" . ayar('site_url') . "/panel/ilan/$id" : ayar('site_url') . ilan_yolu($x)));
            git('/yonetim', $is === 'ilan-onayla' ? 'İlan yayında.' : 'Düzeltme istendi.');
        }
        if ($is === 'sikayet-kapat') { sorgu('UPDATE sikayet SET kapandi = 1 WHERE id = ?', [$id]); git('/yonetim', 'Bildirim kapatıldı.'); }
        hata(404);
    }
    $firmalar = hepsi("SELECT * FROM firma WHERE yonetici = 0 ORDER BY CASE durum WHEN 'bekliyor' THEN 0 ELSE 1 END, id DESC LIMIT 200");
    $bekleyen = hepsi(ILAN_SEC . "WHERE i.durum = 'bekliyor' AND f.durum = 'onayli' ORDER BY i.id LIMIT 100");
    $sik = hepsi('SELECT s.*, i.baslik FROM sikayet s JOIN ilan i ON i.id = s.ilan_id WHERE s.kapandi = 0 ORDER BY s.id');
    ob_start(); ?>
<h1>Yönetim</h1>
<dl class="sayilar"><div><dt>Yayındaki ilan</dt><dd><?= sayi("SELECT COUNT(*) FROM ilan WHERE durum = 'yayinda'") ?></dd></div><div><dt>Onaylı satıcı</dt><dd><?= sayi("SELECT COUNT(*) FROM firma WHERE durum = 'onayli' AND yonetici = 0") ?></dd></div><div><dt>Alıcı mesajı, 30 gün</dt><dd><?= sayi('SELECT COUNT(*) FROM mesaj WHERE kayit > ?', [time() - 2592000]) ?></dd></div><div><dt>Satıldı</dt><dd><?= sayi("SELECT COUNT(*) FROM ilan WHERE durum = 'satildi'") ?></dd></div></dl>
<h2>Onay bekleyen ilanlar</h2>
<?php if (!$bekleyen): ?><p class="soluk">Bekleyen ilan yok.</p><?php endif; foreach ($bekleyen as $i): ?><div class="inceleme"><?php if ($i['foto']): ?><img src="/uploads/k-<?= e($i['foto']) ?>" alt=""><?php endif ?><div><p><a href="<?= e(ilan_yolu($i)) ?>"><b><?= e($i['baslik']) ?></b></a></p><p class="soluk"><?= e($i['unvan']) ?>, <?= $i['adet'] ?> adet, <?= e(fiyat_yaz($i)) ?></p><p><?= e(mb_strimwidth($i['aciklama'], 0, 240, '…')) ?></p><form method="post" class="satirici"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $i['id'] ?>"><button class="dugme" name="islem" value="ilan-onayla">Yayınla</button><input name="neden" maxlength="400" aria-label="Düzeltme nedeni" placeholder="Düzeltme nedeni"><button class="dugme ikincil" name="islem" value="ilan-ret">Düzeltme iste</button></form></div></div><?php endforeach ?>
<?php if ($sik): ?><h2>Bildirilen ilanlar</h2><?php foreach ($sik as $s): ?><div class="inceleme"><div><p><a href="/ilan/<?= $s['ilan_id'] ?>"><b><?= e($s['baslik']) ?></b></a></p><p><?= e($s['metin']) ?></p><form method="post" class="satirici"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><button class="dugme ikincil" name="islem" value="sikayet-kapat">Kapat</button></form></div></div><?php endforeach; endif ?>
<h2>Firmalar</h2><?php if (!$firmalar): ?><p class="soluk">Henüz başvuru yok.</p><?php else: ?><div class="kaydir"><table class="tablo"><thead><tr><th>Firma</th><th>Vergi no</th><th>Yetkili</th><th>İletişim</th><th>Durum</th><th>İşlem</th></tr></thead><tbody><?php foreach ($firmalar as $x): ?><tr><td><?= e($x['unvan']) ?><br><small><?= e($x['sehir']) ?></small></td><td><?= e($x['vergi_no']) ?></td><td><?= e($x['yetkili']) ?></td><td>+<?= e($x['telefon']) ?><br><small><?= e($x['eposta']) ?></small></td><td><?= ['bekliyor' => 'Bekliyor', 'onayli' => 'Onaylı', 'engelli' => 'Engelli'][$x['durum']] ?></td><td class="islem"><form method="post"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $x['id'] ?>"><?php if ($x['durum'] !== 'onayli'): ?><button class="baglanti" name="islem" value="firma-onayla">Onayla</button><?php endif; if ($x['durum'] !== 'engelli'): ?> <button class="baglanti" name="islem" value="firma-engelle">Engelle</button><?php endif ?></form></td></tr><?php endforeach ?></tbody></table></div><?php endif;
    sayfa('Yönetim', ob_get_clean());

case 'nasil':
    sayfa('Nasıl çalışır?', '<div class="dar"><h1>Nasıl çalışır?</h1><h2>Satıcıysanız</h2><ol><li>Firmanızı vergi numarasıyla kaydedin.</li><li>Onaydan sonra ürünün fotoğrafını, adedini ve fiyatını girin.</li><li>İlk kontrol bitince ilan yayına girer.</li><li>Alıcı sizi arar veya mesaj bırakır. Fatura ve kargo size aittir.</li></ol><h2>Alıcıysanız</h2><ol><li>Kod, marka veya çapla arayın.</li><li>Satıcıyı arayın, adet ve ölçüyü yazılı teyit edin.</li><li>Faturalı alın, ödemeyi satıcıyla kararlaştırın.</li></ol><p>Site şu an ödeme almaz ve satışa taraf olmaz.</p></div>');
case 'kosullar':
    sayfa('Kullanım koşulları', '<div class="dar"><h1>Kullanım koşulları</h1><p class="uyari">Taslak metin. Yayından önce hukukçu kontrolünden geçmelidir.</p><ul><li>Yalnızca vergi mükellefi firmalar ilan verebilir.</li><li>İlandaki ürün satıcının mülkiyetinde ve satışa hazır olmalıdır. Hacizli, çalıntı, kaçak veya taklit ürün yayınlanamaz.</li><li>Fotoğraflar satılan ürüne ait olmalı; eksik adet ve kusur açıkça yazılmalıdır.</li><li>Satış sözleşmesi alıcı ile satıcı arasında kurulur. Fatura, teslim, ayıp ve iade satıcının sorumluluğundadır.</li><li>Yaptırım uygulanan ülke ve kişilere satış için ilan kullanılamaz.</li><li>Kurallara uymayan ilan kaldırılır, hesap kapatılabilir.</li></ul></div>');
case 'kvkk':
    sayfa('Kişisel veriler', '<div class="dar"><h1>Kişisel veriler</h1><p class="uyari">Taslak metin. Veri sorumlusu bilgileri eklenmeli ve hukukçu kontrolünden geçmelidir.</p><ul><li><b>Satıcı:</b> unvan, vergi numarası, yetkili adı, telefon, e-posta ve şehir. Unvan, şehir ve telefon ilanlarda gösterilir; vergi numarası gösterilmez.</li><li><b>Alıcı:</b> mesaj formuna yazdığı ad, firma, iletişim bilgisi ve mesaj. Yalnızca ilan sahibi firmaya iletilir.</li><li><b>Güvenlik:</b> kötüye kullanımı önlemek için IP adresi bir gün saklanır.</li><li><b>Çerez:</b> yalnızca oturum çerezi kullanılır.</li></ul></div>');
}
hata(404);
