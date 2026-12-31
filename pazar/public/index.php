<?php
declare(strict_types=1);
$yol = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (PHP_SAPI === 'cli-server' && $yol !== '/' && is_file(__DIR__ . $yol)) return false;

require dirname(__DIR__) . '/src/lib.php';
require dirname(__DIR__) . '/src/gorunum.php';
require dirname(__DIR__) . '/src/ulke.php';
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Istanbul');
set_exception_handler(function (Throwable $t) {
    error_log((string) $t);
    while (ob_get_level()) ob_end_clean();
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><title>Bir sorun oluştu</title><p>Bir sorun oluştu. Biraz sonra yeniden deneyin.</p></html>';
});

if ($yol === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    exit(ayar('test_modu') ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nDisallow: /panel\nDisallow: /yonetim\nDisallow: /giris\nDisallow: /sifre\nSitemap: " . ayar('site_url') . "/sitemap.xml\n");
}
if ($yol === '/sitemap.xml' && !ayar('test_modu')) {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (array_keys(DILLER) as $d) foreach (['/', '/ilanlar', '/arananlar', '/nasil'] as $y) echo '<url><loc>' . e(ayar('site_url') . u($y, $d)) . '</loc></url>';
    echo '<url><loc>' . e(ayar('site_url')) . '/hizmet</loc></url>';
    foreach (hepsi("SELECT i.id, i.baslik, i.baslik_en, i.ihracat FROM ilan i JOIN firma f ON f.id = i.firma_id WHERE i.durum = 'yayinda' AND f.durum = 'onayli' ORDER BY i.id DESC LIMIT 10000") as $i)
        foreach ($i['ihracat'] ? array_keys(DILLER) : ['tr'] as $d) { dil($d); echo '<url><loc>' . e(ayar('site_url') . ilan_yolu($i)) . '</loc></url>'; }
    exit('</urlset>');
}
if ($yol === '/saglik') { // aksama izleme servisi bu adresi yoklar
    header('Content-Type: text/plain');
    db()->query('SELECT COUNT(*) FROM ilan');
    exit('tamam');
}

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || str_starts_with((string) ayar('site_url'), 'https://');
session_name('pazar');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
ini_set('session.use_strict_mode', '1');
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
        if (!sinir('test:' . ip_anahtar(), 10, 900)) $h[] = 'Çok fazla deneme yapıldı. 15 dakika sonra yeniden deneyin.';
        elseif (ayar('test_sifresi') !== '' && hash_equals((string) ayar('test_sifresi'), $g('sifre'))) { $_SESSION['test'] = 1; git('/'); }
        else $h[] = 'Şifre yanlış.';
    }
    http_response_code($h ? 422 : 200);
    exit('<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>Test girişi</title><link rel="stylesheet" href="/assets/stil.css"><main class="en dar"><h1>' . e(ayar('site_adi')) . '</h1><p>Site hazırlanıyor. Test şifresiyle girebilirsiniz.</p>' . hatalar($h) . '<form class="form" method="post" action="/test">' . csrf_alan() . alan('sifre', 'Test şifresi', [], 'required', 'password') . '<button class="dugme">Giriş</button></form></main></html>');
}

// Dil menüsünden seçim: hatırla ve adresi temizle.
if (!$post && isset(DILLER[$q('dil')])) {
    setcookie('dil', $q('dil'), ['expires' => time() + 180 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => $https, 'httponly' => true]);
    $k = array_diff_key($_GET, ['dil' => 1]);
    header('Location: ' . '/' . ltrim(preg_replace('/[\x00-\x20\x7f]+/', '', $yol), '/\\') . ($k ? '?' . http_build_query($k) : ''), true, 302);
    exit;
}
// Yurt dışından ana adrese gelen, ihracat vitrininde başlar. Oturum açmış satıcı yönlendirilmez.
if (!$post && $yol === '/' && !ben() && ($d = ulke_oneri()) !== '') { header('Location: ' . u('/', $d), true, 302); exit; }

$p = explode('/', trim($yol, '/'));
if (isset(DILLER[$p[0]]) && $p[0] !== 'tr') {
    dil(array_shift($p));
    $p = $p ?: [''];
    if (!in_array($p[0], ['', 'ilanlar', 'ilan', 'nasil', 'arananlar', 'ariyorum'], true)) hata(404);
}
$rota = $p[0];
if (in_array($rota, ['', 'ilanlar', 'nasil', 'arananlar'], true) || ($rota === 'ariyorum' && !isset($p[1]))) cevrilir('/' . $rota);
// Yabancı dilde yalnız yurt dışına satılan ilanlar listelenir.
$yd = dil() === 'tr' ? '' : ' AND i.ihracat = 1';

switch ($rota) {
case '':
    $son = hepsi(ILAN_SEC . "WHERE i.durum = 'yayinda' AND f.durum = 'onayli' AND f.ev = 0$yd ORDER BY i.yayin DESC LIMIT 8");
    $ev  = hepsi(ILAN_SEC . "WHERE i.durum = 'yayinda' AND f.durum = 'onayli' AND f.ev = 1$yd ORDER BY i.yayin DESC, i.id DESC LIMIT " . ($son ? 8 : 16));
    $say = array_column(hepsi("SELECT i.kategori, COUNT(*) n FROM ilan i JOIN firma f ON f.id = i.firma_id WHERE i.durum = 'yayinda' AND f.durum = 'onayli'$yd GROUP BY i.kategori"), 'n', 'kategori');
    ob_start(); ?>
<section class="acilis"><div>
  <h1><?= t('Rafta bekleyen takım, başka bir tezgâhta lazım.') ?></h1>
  <p><?= t('Firmalar kesici takım, mengene ve tutucu fazlasını kendileri ilan verir. Aradığınız yoksa yazın, satıcılar size ulaşsın.') ?></p>
  <form class="arama" action="<?= u('/ilanlar') ?>" role="search"><label class="gizli" for="q"><?= t('Ürün, marka veya kod ara') ?></label><input id="q" name="q" type="search" placeholder="<?= t('Örnek: APKT 1604, Ø10 freze, BT40') ?>"><button class="dugme"><?= t('Ara') ?></button></form>
  <p class="acilis-alt"><a href="<?= u('/ariyorum') ?>"><?= t('Aradığınızı yazın') ?></a></p>
</div>
<svg class="cizim" viewBox="0 0 460 230" aria-hidden="true"><g class="kalin"><path d="M40 85h180v50H40l-5-5V90zM220 85h165l12 12v26l-12 12H220z"/><path d="M220 118q35 0 60-33M245 135q50 0 85-50M295 135q50 0 82-46M345 135q32 0 52-18"/></g><g class="ince"><path d="M15 110h430M35 145v55M397 128v72M220 145v28M35 192h362M220 166h177M12 85h20M12 135h20M18 60v25M18 135v25"/><path d="m35 192 10-3v6zM397 192l-10-3v6zM220 166l10-3v6zM397 166l-10-3v6zM18 85l-3-10h6zM18 135l-3 10h6z" class="dolu"/><path d="M300 85 322 45h62"/></g><g class="yazi-c"><text x="205" y="186">72</text><text x="300" y="160">22</text><text x="28" y="66">Ø10 h6</text><text x="326" y="39">4×</text></g></svg>
</section>
<ul class="guven"><?php foreach (['onay' => ['Onaylı firmalar', 'Vergi numarası olmayan firma ilan veremez.'], 'incele' => ['Kontrol edilen ilanlar', 'Her yeni ilan yayından önce incelenir.'], 'yazili' => ['Eksiği yazılı ürün', 'Satıcı kalan adedi ve ürünün durumunu belirtir.']] as $k => $t): ?><li><?= ikon($k) ?><div><b><?= t($t[0]) ?></b><span><?= t($t[1]) ?></span></div></li><?php endforeach ?></ul>
<h2><?= t('Kategoriler') ?></h2>
<ul class="kategoriler"><?php foreach (KATEGORILER as $k => $t): ?><li><a href="<?= u('/ilanlar') ?>?kategori=<?= $k ?>"><?= ikon($k) ?><b><?= e(t($t)) ?></b><?php if (!empty($say[$k])): ?><span><?= (int) $say[$k] ?></span><?php endif ?></a></li><?php endforeach ?></ul>
<?php if (dil() === 'tr'): ?><h2>Bileme ve özel takım</h2><p>Körelen karbür frezenizi ve matkabınızı bileriz, ölçünüze göre özel takım yaptırırız. <a href="/hizmet">Teklif isteyin</a></p><?php endif ?>
<?php if ($son || !$ev): ?><h2><?= t('Son ilanlar') ?></h2><?php endif ?>
<?php if ($son): ?><ul class="kartlar"><?= implode('', array_map('kart', $son)) ?></ul><p><a href="<?= u('/ilanlar') ?>"><?= t('Bütün ilanlar') ?></a></p>
<?php elseif (!$ev): ?><div class="bos"><p><?= t('Henüz ilan yok.') ?></p><?php if (dil() === 'tr'): ?><a class="dugme" href="/kayit">Firmanızı kaydedin</a><?php endif ?></div><?php endif ?>
<?php $tl = hepsi("SELECT * FROM talep WHERE durum = 'yayinda' AND kayit > ? ORDER BY id DESC LIMIT 4", [time() - TALEP_SURE]); ?>
<h2><?= t('Alıcıların aradıkları') ?></h2><?php if ($tl): ?><ul class="talepler"><?= implode('', array_map(fn($x) => talep($x, false), $tl)) ?></ul><?php else: ?><p class="soluk"><?= t('Henüz talep yok.') ?></p><?php endif ?><p><a class="dugme ikincil" href="<?= u('/ariyorum') ?>"><?= t('Aradığınızı yazın') ?></a> <a href="<?= u('/arananlar') ?>"><?= t('Arananlar') ?></a></p>
<?php if ($ev): ?><h2><?= t('Site sahibinin ürünleri') ?></h2><p class="soluk"><?= t('Bu ürünleri siteyi işleten firma satar.') ?></p><ul class="kartlar"><?= implode('', array_map('kart', $ev)) ?></ul><p><a href="<?= u('/ilanlar') ?>"><?= t('Bütün ilanlar') ?></a></p><?php endif;
    sayfa('', ob_get_clean(), t(ayar('slogan')));

case 'ilanlar':
    $w = "WHERE i.durum = 'yayinda' AND f.durum = 'onayli'$yd"; $a = [];
    foreach (array_slice(array_filter(explode(' ', sade($q('q')))), 0, 8) as $s) { $w .= " AND i.ara LIKE ? ESCAPE '!'"; $a[] = '%' . strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; }
    if (isset(KATEGORILER[$q('kategori')])) { $w .= ' AND i.kategori = ?'; $a[] = $q('kategori'); }
    if (isset(DURUMLAR[$q('durum')])) { $w .= ' AND i.durum_urun = ?'; $a[] = $q('durum'); }
    if ($q('ihracat')) $w .= ' AND i.ihracat = 1';
    foreach (['cap_min' => '>=', 'cap_max' => '<='] as $k => $op) if (($c = sayi_oku($q($k))) !== null) { $w .= " AND i.cap $op " . sprintf('%.3F', $c); }
    $n = sayi("SELECT COUNT(*) FROM ilan i JOIN firma f ON f.id = i.firma_id $w", $a);
    $sf = max(1, min((int) $q('s') ?: 1, max(1, (int) ceil($n / 24))));
    $liste = hepsi(ILAN_SEC . "$w ORDER BY i.yayin DESC, i.id DESC LIMIT 24 OFFSET " . ($sf - 1) * 24, $a);
    $k = isset(KATEGORILER[$q('kategori')]) ? '?kategori=' . $q('kategori') : '';
    $k .= $sf > 1 ? ($k ? '&' : '?') . "s=$sf" : '';
    foreach (DILLER as $d => $x) $es[$d] = u('/ilanlar', $d) . $k;
    esler($es);
    $bag = fn(int $s) => u('/ilanlar') . '?' . e(http_build_query(array_filter(['q' => $q('q'), 'kategori' => $q('kategori'), 'durum' => $q('durum'), 'cap_min' => $q('cap_min'), 'cap_max' => $q('cap_max'), 'ihracat' => $q('ihracat'), 's' => $s])));
    ob_start(); ?>
<h1><?= e(t(KATEGORILER[$q('kategori')] ?? 'İlanlar')) ?></h1>
<div class="liste"><form class="suzgec form" action="<?= u('/ilanlar') ?>">
  <?= alan('q', t('Ürün, marka veya kod'), ['q' => $q('q')], '', 'search') ?>
  <?= secim('kategori', t('Kategori'), array_map('t', KATEGORILER), $q('kategori'), t('Hepsi')) ?>
  <?= secim('durum', t('Ürün durumu'), array_map('t', DURUMLAR), $q('durum'), t('Hepsi')) ?>
  <div class="ikili"><?= alan('cap_min', t('Çap en az (mm)'), ['cap_min' => $q('cap_min')], 'inputmode="decimal"') . alan('cap_max', t('Çap en çok'), ['cap_max' => $q('cap_max')], 'inputmode="decimal"') ?></div>
  <?php if (dil() === 'tr'): ?><label class="onay"><input type="checkbox" name="ihracat" value="1"<?= $q('ihracat') ? ' checked' : '' ?>> Yurt dışına satılabilir</label><?php endif ?>
  <button class="dugme"><?= t('Süz') ?></button>
</form><div>
<p class="soluk"><?= t('%s ilan', $n) ?></p>
<?php if ($liste): ?><ul class="kartlar"><?= implode('', array_map('kart', $liste)) ?></ul><?php else: ?><div class="bos"><p><?= t('Bu aramaya uyan ilan yok. Daha kısa bir kod deneyin veya süzgeçleri temizleyin.') ?></p><p><a class="dugme" href="<?= u('/ariyorum') ?><?= $q('q') !== '' ? '?q=' . rawurlencode(mb_substr($q('q'), 0, 160)) : '' ?>"><?= t('Aradığınızı yazın') ?></a></p><a href="<?= u('/ilanlar') ?>"><?= t('Bütün ilanlar') ?></a></div><?php endif ?>
<?php if ($n > 24): ?><p class="sayfalar"><?php if ($sf > 1): ?><a href="<?= $bag($sf - 1) ?>"><?= t('Önceki') ?></a> <?php endif ?><?= t('Sayfa %s', $sf . ' / ' . (int) ceil($n / 24)) ?><?php if ($sf * 24 < $n): ?> <a href="<?= $bag($sf + 1) ?>"><?= t('Sonraki') ?></a><?php endif ?></p><?php endif ?>
</div></div><?php
    sayfa(t(KATEGORILER[$q('kategori')] ?? 'İlanlar'), ob_get_clean());

case 'ilan':
    $f = ben();
    $i = bir(ILAN_SEC . 'WHERE i.id = ?', [(int) ($p[1] ?? 0)]);
    $gorebilir = $i && $f && ($f['yonetici'] || $f['id'] == $i['firma_id']);
    $yayinda = $i && $i['durum'] === 'yayinda' && !hepsi("SELECT 1 FROM firma WHERE id = ? AND durum <> 'onayli'", [$i['firma_id']]);
    if (!$i || (!$yayinda && !$gorebilir)) hata(404);
    $h = []; $v = $_POST;
    if ($yayinda) {
        cevrilir('/ilan/' . $i['id']);
        $simdi = dil(); $es = [];
        foreach ($i['ihracat'] ? array_keys(DILLER) : ['tr'] as $d) { dil($d); $es[$d] = ilan_yolu($i); }
        dil($simdi); esler($es);
    }
    if ($post && $yayinda) {
        if ($g('web') !== '') git(ilan_yolu($i), t('Mesajınız satıcıya iletildi.')); // gizli alanı yalnız botlar doldurur
        $sikayet = $g('islem') === 'sikayet';
        $m = mb_substr($g('metin'), 0, 2000);
        if (mb_strlen($m) < 5) $h[] = t($sikayet ? 'Sorunu birkaç kelimeyle yazın.' : 'Mesajınızı yazın.');
        if (!$sikayet) {
            if ($g('ad') === '') $h[] = t('Adınızı yazın.');
            if (dil() !== 'tr' && $g('ulke') === '') $h[] = t('Ülkenizi yazın.');
            if (!filter_var($g('iletisim'), FILTER_VALIDATE_EMAIL) && !preg_match('/^\+?[\d\s()\-]{10,20}$/', $g('iletisim'))) $h[] = t('Size dönülebilecek bir telefon veya e-posta yazın.');
        }
        if (!$h && !sinir('mesaj:' . ip_anahtar(), 10, 3600)) hata(429);
        if (!$h && $sikayet) {
            sorgu('INSERT INTO sikayet (ilan_id, metin, kayit) VALUES (?, ?, ?)', [$i['id'], $m, time()]);
            eposta((string) ayar('yonetici_eposta'), 'İlan bildirimi: ' . $i['baslik'], $m . "\n\n" . ayar('site_url') . '/yonetim');
            git(ilan_yolu($i), t('Bildiriminiz alındı. İlanı inceleyeceğiz.'));
        }
        if (!$h) {
            sorgu('INSERT INTO mesaj (ilan_id, ad, firma, ulke, iletisim, metin, kayit) VALUES (?, ?, ?, ?, ?, ?, ?)', [$i['id'], mb_substr($g('ad'), 0, 120), mb_substr($g('firma'), 0, 200), mb_substr($g('ulke'), 0, 60), mb_substr($g('iletisim'), 0, 190), $m, time()]);
            eposta($i['eposta'], 'İlanınıza mesaj geldi: ' . $i['baslik'], $g('ad') . ' ' . $g('firma') . ' ' . $g('ulke') . "\n" . $g('iletisim') . "\n\n" . $m);
            git(ilan_yolu($i), t('Mesajınız satıcıya iletildi.'));
        }
        http_response_code(422);
    }
    $fotolar = hepsi('SELECT * FROM foto WHERE ilan_id = ? ORDER BY id', [$i['id']]);
    $satir = array_filter(['Üretim yeri' => $i['mense'] !== '' ? t(MENSELER[$i['mense']]) : '', 'Üretim yılı' => $i['yil'], 'Ürün durumu' => t(DURUMLAR[$i['durum_urun']]), 'Marka' => $i['marka'], 'Ürün kodu' => $i['kod'], 'Çap' => $i['cap'] !== null ? 'Ø' . cap_yaz($i['cap']) . ' mm' : '', 'Adet' => $i['temin'] ? '' : $i['adet'], 'Teslim' => $i['temin'] ? t('Siparişle, yaklaşık %s iş günü', $i['temin']) : t('Satıcının stoğunda'), 'Yurt dışına satış' => $i['ihracat'] ? t('Satıcı kabul ediyor') : '', 'İlan no' => $i['id']]);
    if ($fotolar) paylasim('/uploads/' . $fotolar[0]['dosya']);
    ob_start(); ?>
<p class="soluk"><a href="<?= u('/ilanlar') ?>"><?= t('İlanlar') ?></a> / <a href="<?= u('/ilanlar') ?>?kategori=<?= e($i['kategori']) ?>"><?= e(t(KATEGORILER[$i['kategori']])) ?></a></p>
<?php if (!$yayinda): ?><p class="bildirim">Bu ilan şu an herkese açık değil: <?= e(ILAN_DURUM[$i['durum']]) ?>.</p><?php endif ?>
<?= hatalar($h) ?>
<div class="detay"><div class="fotolar">
<?php foreach ($fotolar as $n => $r): ?><a href="/uploads/<?= e($r['dosya']) ?>"><img src="/uploads/<?= $n ? 'k-' : '' ?><?= e($r['dosya']) ?>" alt="<?= e(t('%1$s, fotoğraf %2$s', baslik($i), $n + 1)) ?>"></a><?php endforeach ?>
<?php if (!$fotolar): ?><span class="fotosuz"><?= ikon($i['kategori']) ?><?= t('Fotoğraf eklenmemiş') ?></span><?php endif ?>
</div><div>
  <h1 dir="auto"><?= e(baslik($i)) ?></h1>
  <p class="fiyat buyuk"><?= e(fiyat_yaz($i)) ?></p><?php if (vitrin_fiyat($i)['fiyat'] !== null): ?><p class="soluk"><?= t($i['birim'] === 'adet' ? 'Adet fiyatı, KDV dahil' : 'Tamamı için, KDV dahil') ?><?php if ($i['birim'] === 'toplam' && $i['adet'] > 1): $bol = fn($x) => $x === null ? null : $x / $i['adet']; ?><?= dil() === 'tr' ? '. ' : ' ' ?><?= e(t('Adedi yaklaşık %s.', fiyat_yaz(['fiyat' => $bol($i['fiyat']), 'ihr_fiyat' => $bol($i['ihr_fiyat'])] + $i))) ?><?php endif ?></p>
  <?php if (dil() === 'tr'): ?><p class="soluk"><?php if ($i['ev'] && $i['agir'] && (int) ayar('kargo_bizden') > 0): ?>Ağır ürün: kargo hariçtir, siparişten önce ayrıca bildirilir. Ücretsiz kargo tutarına sayılmaz.<?php elseif ($i['ev'] && ($kb = (int) ayar('kargo_bizden')) > 0): $kb = number_format($kb, 0, ',', '.'); ?><b>KDV dahil <?= $kb ?> TL ve üzeri siparişte Türkiye içi kargo bizden.</b> Altındaki siparişte kargo alıcıya aittir. Mengene gibi ağır ürünler bu kurala girmez.<?php else: ?>Kargo hariçtir.<?php endif; if ($i['fiyat_tarih']): ?> Fiyat <?= date('d.m.Y', (int) $i['fiyat_tarih']) ?> tarihinden beri geçerlidir.<?php endif ?> Stok ve toplam tutar satıcının yazılı teyidiyle kesinleşir.</p><?php endif; endif ?>
  <table><?php foreach ($satir as $k => $t): ?><tr><th scope="row"><?= t($k) ?></th><td dir="auto"><?= e($t) ?></td></tr><?php endforeach ?></table>
  <?php if (dil() !== 'tr'): ?><p class="soluk"><?= t('Açıklama satıcının dilindedir.') ?></p><?php if (!$i['ihracat']): ?><p class="uyari"><?= t('Bu satıcı yurt dışına satış belirtmemiş; önce sorun.') ?></p><?php endif; endif ?>
  <p class="aciklama" dir="auto"><?= nl2br(e($i['aciklama'])) ?></p>
  <section class="satici"><h2><?= ikon('onay') ?><?= e($i['unvan']) ?></h2><p><?= e($i['sehir']) ?>. <?= t($i['ev'] ? 'Bu firma siteyi de işletir.' : 'Kaydı site yönetimince onaylanmış firma.') ?></p>
  <?php if ($yayinda): ?><p class="dugmeler"><a class="dugme" dir="ltr" href="tel:+<?= e($i['telefon']) ?>">+<?= e($i['telefon']) ?></a><?php if (str_starts_with($i['telefon'], '905')): ?> <a class="dugme ikincil" rel="noopener" href="https://wa.me/<?= e($i['telefon']) ?>?text=<?= rawurlencode(t('Merhaba, %1$s sitesindeki "%2$s" ilanınız için yazıyorum.', ayar('site_adi'), baslik($i)) . ' ' . ayar('site_url') . '/ilan/' . $i['id']) ?>"><?= t("WhatsApp'tan yaz") ?></a><?php endif ?></p><?php endif ?></section>
  <?php if ($yayinda): ?>
  <p class="uyari"><?= t('Malı görmeden veya ölçü ve adet için yazılı teyit almadan ödeme yapmayın. Fatura isteyin.') ?></p>
  <form class="form" method="post"><h2><?= t('Satıcıya mesaj') ?></h2><?= csrf_alan() ?><input type="hidden" name="islem" value="mesaj"><input class="gizli" name="web" tabindex="-1" autocomplete="off" aria-hidden="true">
    <?= alan('ad', t('Adınız'), $v, 'required maxlength="120" autocomplete="name"') . alan('firma', t('Firmanız (isteğe bağlı)'), $v, 'maxlength="200" autocomplete="organization"') . (dil() === 'tr' ? '' : alan('ulke', t('Ülkeniz'), $v, 'required maxlength="60" autocomplete="country-name"')) . alan('iletisim', t('Telefon veya e-posta'), $v, 'required maxlength="190"') ?>
    <label><?= t('Mesajınız') ?><textarea name="metin" rows="4" maxlength="2000" required><?= $g('islem') === 'mesaj' ? e($g('metin')) : '' ?></textarea></label>
    <p class="soluk"><?= t('Bu form sipariş değildir. Bilgileriniz ilan sahibi firmaya iletilir ve en çok 12 ay sistemimizde saklanır.') ?> <a href="/kvkk"><?= t('Kişisel veriler') ?></a></p><button class="dugme"><?= t('Mesajı gönder') ?></button></form>
  <details><summary><?= t('Bu ilanı bildir') ?></summary><form class="form" method="post"><?= csrf_alan() ?><input type="hidden" name="islem" value="sikayet"><label><?= t('Sorun nedir?') ?><textarea name="metin" rows="3" maxlength="2000" required></textarea></label><button class="dugme ikincil"><?= t('Bildir') ?></button></form></details>
  <?php endif ?>
</div></div><?php
    $vf = vitrin_fiyat($i); $govde = ob_get_clean();
    $ozet = implode(', ', array_filter([baslik($i), $vf['fiyat'] !== null ? fiyat_yaz($i) . ($i['birim'] === 'adet' ? ' ' . t('/ adet') : '') : '', t(DURUMLAR[$i['durum_urun']]), $i['temin'] ? t('Siparişle, yaklaşık %s iş günü', $i['temin']) : t('%s adet', $i['adet']), $i['sehir']])) . '. ' . (dil() === 'tr' ? $i['aciklama'] : '');
    if ($yayinda && isset(esler()[dil()])) {
        $adres = ayar('site_url') . esler()[dil()];
        $urun = array_filter(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => baslik($i), 'url' => $adres, 'sku' => (string) $i['id'], 
            'category' => t(KATEGORILER[$i['kategori']]), 'description' => $i['aciklama'], 'brand' => $i['marka'] !== '' ? ['@type' => 'Brand', 'name' => $i['marka']] : null,
            'image' => array_map(fn($r) => ayar('site_url') . '/uploads/' . $r['dosya'], $fotolar),
            'additionalProperty' => $i['cap'] !== null ? [['@type' => 'PropertyValue', 'name' => t('Çap'), 'value' => (float) $i['cap'], 'unitCode' => 'MMT']] : null]);
        if ($vf['fiyat'] !== null) { // fiyatsız Offer geçersizdir; "Fiyat sorun" ilanında hiç yazılmaz
            $urun['offers'] = ['@type' => 'Offer', 'url' => $adres, 'price' => number_format((float) $vf['fiyat'], 2, '.', ''), 'priceCurrency' => $vf['para'],
                'availability' => 'https://schema.org/' . ($i['temin'] ? 'BackOrder' : 'InStock'), 'itemCondition' => match ($i['durum_urun']) { 'sifir' => 'https://schema.org/NewCondition', 'acik-kutu' => null, default => 'https://schema.org/UsedCondition' },
                'inventoryLevel' => $i['temin'] ? null : ['@type' => 'QuantitativeValue', 'value' => (int) $i['adet']],
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => number_format((float) $vf['fiyat'], 2, '.', ''), 'priceCurrency' => $vf['para'], 'valueAddedTaxIncluded' => dil() === 'tr', 'referenceQuantity' => ['@type' => 'QuantitativeValue', 'value' => $i['birim'] === 'adet' ? 1 : (int) $i['adet'], 'unitCode' => 'C62']],
                'seller' => ['@type' => 'Organization', 'name' => $i['unvan'], 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $i['sehir'], 'addressCountry' => 'TR']]];
        }
        if (isset($urun['offers'])) $urun['offers'] = array_filter($urun['offers'], fn($x) => $x !== null);
        $govde .= '<script type="application/ld+json">' . json_encode($urun, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) . '</script>';
    }
    sayfa(baslik($i), $govde, $ozet);

case 'arananlar':
    talep_kapat();
    $f = ben();
    $satici = $f && $f['durum'] === 'onayli';
    $tl = hepsi("SELECT * FROM talep WHERE durum = 'yayinda' AND kayit > ? ORDER BY id DESC LIMIT 100", [time() - TALEP_SURE]);
    sayfa(t('Arananlar'), '<h1>' . t('Alıcıların aradıkları') . '</h1><p><a class="dugme" href="' . u('/ariyorum') . '">' . t('Aradığınızı yazın') . '</a></p>'
        . ($satici ? '' : '<p class="soluk">' . t('İletişim bilginizi yalnızca onaylı satıcılar görür.') . (dil() === 'tr' ? ' Satıcıysanız <a href="/giris">giriş yapın</a> veya <a href="/kayit">firmanızı kaydedin</a>.' : '') . '</p>')
        . ($tl ? '<ul class="talepler">' . implode('', array_map(fn($x) => talep($x, $satici), $tl)) . '</ul>' : '<div class="bos"><p>' . t('Henüz talep yok.') . '</p></div>'));

case 'ariyorum':
    if ($kod = $p[1] ?? '') { // talep sahibinin kaldırma bağlantısı
        $x = bir("SELECT * FROM talep WHERE kod = ? AND durum <> 'kapali'", [hash('sha256', $kod)]) ?? hata(404);
        // Kapanan talebin kişisel bilgisi saklanmaz.
        if ($post) { talep_kapat((int) $x['id']); git(u('/arananlar'), t('Talebiniz kaldırıldı.')); }
        sayfa(t('Talebi kaldır'), '<div class="dar"><h1>' . t('Talebi kaldır') . '</h1><p dir="auto">' . e($x['baslik']) . '</p><form method="post">' . csrf_alan() . '<button class="dugme">' . t('Talebi kaldır') . '</button></form></div>');
    }
    $h = []; $v = $post ? $_POST : ['baslik' => mb_substr($q('q'), 0, 160)];
    if ($post) {
        if ($g('web') !== '') git(u('/arananlar'));
        if (mb_strlen($g('baslik')) < 5) $h[] = t('Ne aradığınızı yazın.');
        if (!isset(KATEGORILER[$g('kategori')])) $h[] = t('Kategori seçin.');
        if (mb_strlen($g('metin')) < 5) $h[] = t('Ölçü, adet veya durum bilgisi yazın.');
        if ($g('ad') === '') $h[] = t('Adınızı yazın.');
        if (dil() !== 'tr' && $g('ulke') === '') $h[] = t('Ülkenizi yazın.');
        if (!filter_var($g('iletisim'), FILTER_VALIDATE_EMAIL) && !preg_match('/^\+?[\d\s()\-]{10,20}$/', $g('iletisim'))) $h[] = t('Size dönülebilecek bir telefon veya e-posta yazın.');
        if (!$h && !sinir('talep:' . ip_anahtar(), 5, 3600)) hata(429);
        if (!$h) {
            $kod = bin2hex(random_bytes(16));
            sorgu('INSERT INTO talep (baslik, kategori, butce, metin, ad, firma, ulke, iletisim, kod, kayit) VALUES (?,?,?,?,?,?,?,?,?,?)', [mb_substr($g('baslik'), 0, 160), $g('kategori'), mb_substr($g('butce'), 0, 60), mb_substr($g('metin'), 0, 2000), mb_substr($g('ad'), 0, 120), mb_substr($g('firma'), 0, 200), mb_substr($g('ulke'), 0, 60), mb_substr($g('iletisim'), 0, 190), hash('sha256', $kod), time()]);
            eposta((string) ayar('yonetici_eposta'), 'Yeni talep: ' . $g('baslik'), $g('metin') . "\n\n" . ayar('site_url') . '/yonetim');
            $b = e(ayar('site_url') . u('/ariyorum/' . $kod));
            sayfa(t('Talebiniz alındı'), '<div class="dar"><h1>' . t('Talebiniz alındı') . '</h1><p>' . t('Kontrol edildikten sonra yayına girer. Bulduğunuzda kaldırmak için bu bağlantıyı saklayın:') . "</p><p><a class=\"uzun\" dir=\"ltr\" href=\"$b\">$b</a></p></div>");
        }
        http_response_code(422);
    }
    sayfa(t('Aradığınızı yazın'), '<div class="dar"><h1>' . t('Aradığınızı yazın') . '</h1><p>' . t('Bulamadığınız ürünü yazın. Kontrol edildikten sonra 60 gün yayında kalır.') . '</p>' . hatalar($h) . '<form class="form" method="post" action="' . u('/ariyorum') . '">' . csrf_alan() . '<input class="gizli" name="web" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . alan('baslik', t('Ne arıyorsunuz?'), $v, 'required maxlength="160"', 'text', t('Örnek: 400x300 vakum tabla'))
        . '<div class="ikili">' . secim('kategori', t('Kategori'), array_map('t', KATEGORILER), $g('kategori'), '-') . alan('butce', t('Bütçeniz (isteğe bağlı)'), $v, 'maxlength="60"') . '</div>'
        . '<label>' . t('Ölçü, adet, durum') . '<textarea name="metin" rows="4" maxlength="2000" required>' . e($g('metin')) . '</textarea></label>'
        . alan('ad', t('Adınız'), $v, 'required maxlength="120" autocomplete="name"') . alan('firma', t('Firmanız (isteğe bağlı)'), $v, 'maxlength="200" autocomplete="organization"') . (dil() === 'tr' ? '' : alan('ulke', t('Ülkeniz'), $v, 'required maxlength="60" autocomplete="country-name"')) . alan('iletisim', t('Telefon veya e-posta'), $v, 'required maxlength="190"')
        . '<p class="soluk">' . t('İletişim bilginizi yalnızca onaylı satıcılar görür.') . ' <a href="/kvkk">' . t('Kişisel veriler') . '</a></p><button class="dugme">' . t('Talebi gönder') . '</button></form></div>');

case 'hizmet':
    if (dil() !== 'tr' || isset($p[1])) hata(404);
    $h = [];
    $tur = $post ? $g('hizmet') : $q('tur');
    if ($post) {
        if ($g('web') !== '') git('/hizmet');
        if (!isset(HIZMETLER[$tur])) $h[] = 'Bileme veya özel takım seçin.';
        if (mb_strlen($g('metin')) < 10) $h[] = 'Takımın cinsini, ölçüsünü ve adedini yazın.';
        if ($g('ad') === '') $h[] = 'Adınızı yazın.';
        if (!filter_var($g('iletisim'), FILTER_VALIDATE_EMAIL) && !preg_match('/^\+?[\d\s()\-]{10,20}$/', $g('iletisim'))) $h[] = 'Size dönülebilecek bir telefon veya e-posta yazın.';
        if (!$h && !sinir('talep:' . ip_anahtar(), 5, 3600)) hata(429);
        if (!$h) {
            sorgu('INSERT INTO talep (baslik, kategori, metin, ad, firma, iletisim, kod, kayit, hizmet) VALUES (?,?,?,?,?,?,?,?,?)', [HIZMETLER[$tur] . ' isteği', 'kesici-takim', mb_substr($g('metin'), 0, 2000), mb_substr($g('ad'), 0, 120), mb_substr($g('firma'), 0, 200), mb_substr($g('iletisim'), 0, 190), hash('sha256', random_bytes(16)), time(), $tur]);
            eposta((string) ayar('yonetici_eposta'), 'Teklif isteği: ' . HIZMETLER[$tur], $g('metin') . "\n\n" . ayar('site_url') . '/yonetim');
            git('/hizmet', 'İsteğiniz alındı. Fiyat ve süre için size döneceğiz.');
        }
        http_response_code(422);
    }
    sayfa('Bileme ve özel takım', '<div class="dar"><h1>Bileme ve özel takım</h1><ul><li><b>Bileme:</b> körelen karbür freze ve matkap. Çapı, ağız sayısını, kaplama isteyip istemediğinizi ve adedi yazın.</li><li><b>Özel takım:</b> kademeli matkap, form freze ve standart dışı ölçüler. İşlenecek malzemeyi ve ölçüleri yazın; teknik resmi sizinle konuşurken isteriz.</li></ul><p>Teklifi siteyi işleten firma verir. Fiyatı ve süreyi siz onaylamadan işe başlanmaz.</p>' . hatalar($h)
        . '<form class="form" method="post" action="/hizmet">' . csrf_alan() . '<input class="gizli" name="web" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . secim('hizmet', 'Ne istiyorsunuz?', HIZMETLER, $tur, '-')
        . '<label>Takım, ölçü ve adet<textarea name="metin" rows="5" maxlength="2000" required>' . e($g('metin')) . '</textarea></label>'
        . alan('ad', 'Adınız', $_POST, 'required maxlength="120" autocomplete="name"') . alan('firma', 'Firmanız (isteğe bağlı)', $_POST, 'maxlength="200" autocomplete="organization"') . alan('iletisim', 'Telefon veya e-posta', $_POST, 'required maxlength="190"')
        . '<p class="soluk">İsteğiniz yayımlanmaz, yalnız siteyi işleten firma görür. <a href="/kvkk">Kişisel veriler</a></p><button class="dugme">Teklif iste</button></form></div>');

case 'kayit':
case 'kurulum':
    $kurulum = $rota === 'kurulum';
    if ($kurulum && (strlen((string) ayar('kurulum_anahtari')) < 16 || sayi('SELECT COUNT(*) FROM firma WHERE yonetici = 1'))) hata(404);
    if (!$kurulum && ben()) git('/panel');
    $h = [];
    if ($kurulum) { // sunucu eksikleri ilan veren firmadan önce burada görülsün
        foreach (['gd', 'mbstring', 'exif'] as $x) if (!extension_loaded($x)) $h[] = "Sunucuda PHP $x eklentisi kapalı. cPanel > Select PHP Version bölümünden açın.";
        if (function_exists('gd_info') && empty(gd_info()['WebP Support'])) $h[] = 'Sunucudaki GD eklentisi WebP fotoğrafları açamıyor.';
        if (!is_writable(__DIR__ . '/uploads')) $h[] = 'public/uploads klasörüne yazılamıyor. Klasör iznini 755 yapın.';
        if (ini_parse_quantity((string) ini_get('upload_max_filesize')) < 10 << 20) $h[] = 'upload_max_filesize en az 10M olmalı.';
        if (ini_parse_quantity((string) ini_get('post_max_size')) < 60 << 20) $h[] = 'post_max_size en az 64M olmalı.';
    }
    if ($post) {
        if (!sinir('kayit:' . ip_anahtar(), 10, 3600)) hata(429);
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
            oturum_ac($yeni);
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
        . '<label class="onay"><input type="checkbox" name="kabul" value="1" required> <span><a href="/kosullar">Kullanım koşullarını</a> firmam adına kabul ediyorum. Verdiğim bilgiler doğrudur; ilan ve vergi bilgilerimin mevzuat gereği Gelir İdaresine bildirilebileceğini biliyorum.</span></label><p class="soluk">Verilerinizi nasıl kullandığımız: <a href="/kvkk">Kişisel veriler</a></p><button class="dugme">' . ($kurulum ? 'Hesabı aç' : 'Başvuruyu gönder') . '</button></form></div>');

case 'giris':
    if (ben()) git('/panel');
    $h = [];
    if ($post) {
        if (!sinir('giris:' . ip_anahtar(), 20, 900) || !sinir('giris:' . ip_anahtar() . mb_substr(mb_strtolower($g('eposta')), 0, 100), 8, 900) || !sinir('giris:' . mb_substr(mb_strtolower($g('eposta')), 0, 150), 100, 900)) hata(429);
        $f = bir('SELECT * FROM firma WHERE eposta = ?', [mb_strtolower($g('eposta'))]);
        // Hesap yoksa da aynı süre harcanır; e-postanın kayıtlı olup olmadığı anlaşılmaz.
        $tamam = password_verify($g('sifre'), $f['sifre'] ?? '$2y$10$zIOgbbTYExd7qUJxSchUzOaPZC6TVbHN9b6vNCY0yXqZ.MeuK2Q5O');
        if ($f && $tamam && $f['durum'] !== 'engelli') {
            oturum_ac((int) $f['id']);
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
        if (!sinir('sifre:' . ip_anahtar(), 5, 3600)) hata(429);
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
            if ($i['yayin'] && !in_array($i['durum'], ['bekliyor', 'ret'], true)) { sorgu('UPDATE ilan SET durum = ? WHERE id = ?', [$g('islem'), $id]); gecmis_yaz($id); }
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
        if ($i) { $v['cap'] = $i['cap'] !== null ? cap_yaz($i['cap']) : ''; $v['ihr_fiyat'] = $i['ihr_fiyat'] !== null ? str_replace('.', ',', (string) (float) $i['ihr_fiyat']) : ''; $v['fiyat'] = $i['fiyat'] !== null ? str_replace('.', ',', (string) (float) $i['fiyat']) : ''; }
        if ($post) {
            $v = $_POST;
            $cap = $g('cap') === '' ? null : sayi_oku($g('cap')); $fiyat = $g('fiyat') === '' ? null : sayi_oku($g('fiyat')); $ihrFiyat = $g('ihr_fiyat') === '' ? null : sayi_oku($g('ihr_fiyat'));
            if (mb_strlen($g('baslik')) < 8) $h[] = 'Başlığa ürün, ölçü ve marka yazın (en az 8 karakter).';
            if (!isset(KATEGORILER[$g('kategori')])) $h[] = 'Kategori seçin.';
            if (!isset(DURUMLAR[$g('durum_urun')])) $h[] = 'Ürün durumunu seçin.';
            if (!isset(MENSELER[$g('mense')])) $h[] = 'Üretim yerini seçin. Kutunun veya etiketin üstünde yazar (Made in ...).';
            if (($g('sahip') === '') !== ($g('sahip_vkn') === '')) $h[] = 'Ürün başkasına aitse sahibinin hem unvanını hem vergi numarasını yazın.';
            elseif ($g('sahip_vkn') !== '' && !vergi_no_gecerli($g('sahip_vkn'))) $h[] = 'Ürün sahibinin vergi numarası hatalı.';
            if (!preg_match('/^[1-9]\d{0,6}$/', $g('adet'))) $h[] = 'Adet, 1 veya daha büyük bir tam sayı olmalı.';
            if ($g('cap') !== '' && ($cap === null || $cap > 9999)) $h[] = 'Çapı sayıyla yazın. Örnek: 8,5';
            if ($g('fiyat') !== '' && (!$fiyat || $fiyat > 999999999)) $h[] = 'Fiyatı sayıyla yazın veya "Fiyat sorun" için boş bırakın.';
            if ($g('ihr_fiyat') !== '' && (!$ihrFiyat || $ihrFiyat > 999999999)) $h[] = 'İhracat fiyatını sayıyla yazın veya boş bırakın.';
            if ($g('ihracat') && mb_strlen($g('baslik_en')) < 5) $h[] = 'Yurt dışına satılan ürüne İngilizce başlık yazın.';
            if (mb_strlen($g('aciklama')) < 10) $h[] = 'Açıklamada adet, eksik ve kusur bilgisini yazın.';
            if ($g('yil') !== '' && (!preg_match('/^(19|20)\d\d$/', $g('yil')) || (int) $g('yil') > (int) date('Y') + 1)) $h[] = 'Üretim yılını dört rakamla yazın. Örnek: 2014';
            if (!$h) {
                $d = [mb_substr($g('baslik'), 0, 160), $g('kategori'), $g('durum_urun'), mb_substr($g('marka'), 0, 80), mb_substr($g('kod'), 0, 80), $cap, (int) $g('adet'), $fiyat, 'TRY', $g('ihracat') ? 1 : 0, mb_substr($g('aciklama'), 0, 5000), mb_substr($g('baslik_en'), 0, 160), $g('yil'), isset(BIRIMLER[$g('birim')]) ? $g('birim') : 'toplam', $ihrFiyat, isset(PARALAR[$g('ihr_para')]) ? $g('ihr_para') : 'USD', $g('mense'), mb_substr($g('sahip'), 0, 200), $g('sahip_vkn')];
                $d[] = ara_metni(['baslik' => $d[0], 'marka' => $d[3], 'kod' => $d[4], 'kategori' => $d[1], 'aciklama' => $d[10], 'baslik_en' => $d[11], 'cap' => $cap]);
                $fotoVar = array_filter((array) ($_FILES['foto']['name'] ?? []), fn($a) => $a !== '');
                // Yalnız fiyat veya adet değiştiyse ilan yayında kalır; diğer değişiklikler yeniden onaya gider.
                $ayni = $i && $i['durum'] !== 'ret' && !$fotoVar && [$d[0], $d[1], $d[2], $d[3], $d[4], $d[10], $d[11], $d[12], $d[16], $d[17], $d[18]] === [$i['baslik'], $i['kategori'], $i['durum_urun'], $i['marka'], $i['kod'], $i['aciklama'], $i['baslik_en'], $i['yil'], $i['mense'], $i['sahip'], $i['sahip_vkn']]
                    && ($cap === null ? $i['cap'] === null : $i['cap'] !== null && abs($cap - (float) $i['cap']) < 0.0005);
                if ($i) sorgu('UPDATE ilan SET baslik=?, kategori=?, durum_urun=?, marka=?, kod=?, cap=?, adet=?, fiyat=?, para=?, ihracat=?, aciklama=?, baslik_en=?, yil=?, birim=?, ihr_fiyat=?, ihr_para=?, mense=?, sahip=?, sahip_vkn=?, ara=?, durum=? WHERE id=?', [...$d, $ayni ? $i['durum'] : 'bekliyor', $id]);
                else {
                    if (!sinir('ilan:' . $f['id'], 100, 86400)) hata(429);
                    sorgu('INSERT INTO ilan (baslik, kategori, durum_urun, marka, kod, cap, adet, fiyat, para, ihracat, aciklama, baslik_en, yil, birim, ihr_fiyat, ihr_para, mense, sahip, sahip_vkn, ara, firma_id, kayit) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$d, $f['id'], time()]);
                    $id = (int) db()->lastInsertId();
                }
                if (!$i || $i['kategori'] !== $d[1]) sorgu('UPDATE ilan SET agir = ? WHERE id = ?', [in_array($d[1], AGIR, true) ? 1 : 0, $id]);
                gecmis_yaz($id);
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
<div class="ikili"><?= secim('birim', 'Fiyat neyin fiyatı?', ['toplam' => 'Tamamının', 'adet' => 'Bir adedin'], $v['birim'] ?? 'toplam') . alan('fiyat', 'Fiyat (TL), KDV dahil', $v, 'inputmode="decimal"', 'text', 'Boş kalırsa "Fiyat sorun" yazar.') ?></div>
<?= secim('mense', 'Üretim yeri (ülke)', MENSELER, $v['mense'] ?? '', 'Seçin') ?>
<label>Açıklama<small>Kutudaki eksikleri, kusurları ve teslim şeklini yazın.</small><textarea name="aciklama" rows="6" maxlength="5000" required><?= e($v['aciklama'] ?? '') ?></textarea></label>
<label class="onay"><input type="checkbox" name="ihracat" value="1"<?= !empty($v['ihracat']) ? ' checked' : '' ?>> Yurt dışına da satarım</label>
<?= alan('yil', 'Üretim yılı', $v, 'maxlength="4" inputmode="numeric"', 'text', 'Tezgâhlarda yazın; bazı ülkeler ikinci el makinede yaş sınırı uygular.') ?>
<div class="ikili"><?= alan('ihr_fiyat', 'İhracat fiyatı, KDV’siz', $v, 'inputmode="decimal"', 'text', 'Yalnız yabancı dildeki sayfalarda görünür. Boşsa "Fiyat sorun" yazar.') . secim('ihr_para', 'İhracat para birimi', PARALAR, $v['ihr_para'] ?? 'USD') ?></div>
<?= alan('baslik_en', 'İngilizce başlık', $v, 'maxlength="160"', 'text', 'Yurt dışına satacaksanız yazın. Örnek: Ø10 4-flute carbide end mill, 7 pcs, open box') ?>
<div class="ikili"><?= alan('sahip', 'Ürün başkasına aitse sahibinin unvanı', $v, 'maxlength="200"', 'text', 'Kendi malınızsa boş bırakın. Sitede gösterilmez.') . alan('sahip_vkn', 'Sahibinin vergi numarası', $v, 'maxlength="11" inputmode="numeric"') ?></div>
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
<?php if ($mesajlar): ?><h2>Gelen mesajlar</h2><ul class="mesajlar"><?php foreach ($mesajlar as $m): ?><li<?= $m['okundu'] ? '' : ' class="yeni"' ?>><p><b><?= e($m['ad']) ?></b> <?= e($m['firma']) ?><?= $m['ulke'] !== '' ? ' (' . e($m['ulke']) . ')' : '' ?>, <span dir="ltr"><?= e($m['iletisim']) ?></span></p><p><?= nl2br(e($m['metin'])) ?></p><p class="soluk"><?= e($m['baslik']) ?>, <?= date('d.m.Y H:i', (int) $m['kayit']) ?></p></li><?php endforeach ?></ul><?php endif;
    sayfa('Firmam', ob_get_clean());

case 'yonetim':
    $f = yonetici_sart();
    if (($p[1] ?? '') === 'gib') {
        $ay = $q('ay');
        if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $ay)) sayfa('GİB ilan listesi', '<div class="dar"><p class="soluk"><a href="/yonetim">Yönetim</a></p><h1>GİB ilan listesi</h1><p>Seçilen ayda yayında kalan ilanları ve satıcıların vergi bilgilerini indirir. Bildirimi mali müşaviriniz BTRANS üzerinden yapar; son gün, izleyen ayın son günüdür. Dosyada vergi numaraları vardır, başkasıyla paylaşmayın.</p><form class="form" method="get"><label>Ay<input type="month" name="ay" required value="' . date('Y-m', strtotime('first day of last month')) . '"></label><button class="dugme">Listeyi indir</button></form></div>');
        header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"gib-ilan-$ay.csv\""); header('Cache-Control: no-store');
        $c = fopen('php://output', 'w'); fwrite($c, "\xEF\xBB\xBF");
        $sat = fn(array $r) => fputcsv($c, array_map(fn($x) => preg_match('/^[=+\-@\t\r]/', (string) $x) ? "'" . $x : $x, $r), ';', '"', '');
        $sat(['ilan_no', 'ilan_adresi', 'satici_unvan', 'yetkili', 'vergi_no', 'vergi_no_turu', 'mal_sahibi', 'mal_sahibi_vergi_no', 'site_sahibinin_ilani', 'baslik', 'kategori', 'durum', 'adet', 'fiyat', 'fiyat_birimi', 'para', 'ilk_yayin', 'ay_sonu_durumu']);
        foreach (aylik_ilanlar($ay) as $x) $sat([$x['id'], ayar('site_url') . '/ilan/' . $x['id'], $x['unvan'], $x['yetkili'], $x['vergi_no'], strlen($x['vergi_no']) === 11 ? 'TCKN' : 'VKN', $x['sahip'], $x['sahip_vkn'], $x['ev'] ? 'evet' : 'hayır', $x['baslik'], KATEGORILER[$x['kategori']], DURUMLAR[$x['durum_urun']], $x['adet'], $x['fiyat'] === null ? '' : number_format((float) $x['fiyat'], 2, ',', ''), $x['birim'], $x['para'], date('d.m.Y', (int) $x['ilk_yayin']), ILAN_DURUM[$x['durum']]]);
        exit;
    }
    if (($p[1] ?? '') === 'aktar') {
        require dirname(__DIR__) . '/src/aktar.php';
        $h = []; $on = null; $kaynak = mb_strtolower($g('kaynak')); $durdur = (bool) $g('durdur');
        if ($post && $g('islem') === 'foto') {
            $d = $_FILES['foto'] ?? []; $n = 0; $eslesmeyen = [];
            foreach ((array) ($d['name'] ?? []) as $k => $ad) {
                if ($d['error'][$k] === UPLOAD_ERR_NO_FILE) continue;
                $kok = pathinfo($ad, PATHINFO_FILENAME); // KOD.jpg veya KOD_2.jpg
                $bul = fn(string $s) => $s === '' ? null : bir('SELECT id FROM ilan WHERE firma_id = ? AND stok_kod = ?', [$f['id'], $s]);
                $i = $bul($kok) ?? $bul(preg_replace('/_\d$/', '', $kok));
                if (!$i) { $eslesmeyen[] = $ad; continue; }
                $x = foto_kaydet((int) $i['id'], array_map(fn($v) => [$v[$k]], array_intersect_key($d, ['name' => 1, 'tmp_name' => 1, 'error' => 1])));
                if ($x) array_push($h, ...$x); else $n++;
            }
            if ($eslesmeyen) $h[] = 'Stok kodu bulunamayan fotoğraf: ' . implode(', ', $eslesmeyen);
            if (!$h) git('/yonetim/aktar', "$n fotoğraf eklendi.");
            if ($n) $h[] = "Diğer $n fotoğraf eklendi.";
        } elseif ($post && $g('islem') === 'yayinla' && ($b = $_SESSION['aktar'] ?? null)) {
            $dosya = dirname(__DIR__) . '/data/aktar-' . $b['kod'] . '.csv';
            unset($_SESSION['aktar']);
            if (is_file($dosya)) {
                [$sat, $h] = aktar_oku($dosya); unlink($dosya);
                if (!$h) { $s = aktar_uygula((int) $f['id'], $b['kaynak'], $sat, $b['durdur'], true); git('/yonetim/aktar', "$s[yeni] yeni ilan yayında, $s[guncel] ilan güncellendi, $s[durdur] ilan durduruldu."); }
            } else $h[] = 'Dosyayı yeniden seçin.';
        } elseif ($post) {
            $d = $_FILES['liste'] ?? null;
            if (!preg_match('/^[a-z0-9-]{2,40}$/', $kaynak)) $h[] = 'Kaynak adını küçük harf, rakam ve tireyle yazın. Örnek: stok veya tedarikci-1';
            if (!$d || is_array($d['error']) || $d['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($d['tmp_name'])) $h[] = 'CSV dosyasını seçin.';
            if (!$h) [$sat, $h] = aktar_oku($d['tmp_name']);
            if (!$h) {
                foreach (glob(dirname(__DIR__) . '/data/aktar-*.csv') as $x) if (filemtime($x) < time() - 86400) unlink($x);
                $kod = bin2hex(random_bytes(12));
                if (!move_uploaded_file($d['tmp_name'], dirname(__DIR__) . "/data/aktar-$kod.csv")) $h[] = 'data klasörüne yazılamıyor.';
                else { $_SESSION['aktar'] = ['kod' => $kod, 'kaynak' => $kaynak, 'durdur' => $durdur]; $on = aktar_uygula((int) $f['id'], $kaynak, $sat, $durdur, false); }
            }
        }
        if ($h) http_response_code(422);
        if (count($h) > 40) $h = [...array_slice($h, 0, 40), '... ve ' . (count($h) - 40) . ' hata daha'];
        ob_start(); ?>
<p class="soluk"><a href="/yonetim">Yönetim</a></p><h1>Toplu ürün yükleme</h1><?= hatalar($h) ?>
<?php if ($on): ?><section class="satici"><h2>Kontrol edin, henüz yayınlanmadı</h2><p><b><?= $on['yeni'] ?></b> yeni ilan, <b><?= $on['guncel'] ?></b> güncelleme, <b><?= $on['durdur'] ?></b> durdurulacak ilan. Fiyat ve adetleri ilk satırlarda gözle kontrol edin.</p><?php if ($ym = count(array_filter($sat, fn($x) => $x['mense'] === ''))): ?><p class="uyari"><?= $ym ?> üründe üretim yeri yazmıyor. İthal üründe ülke adı gerekir; yayından önce tamamlayın.</p><?php endif ?>
<div class="kaydir"><table class="tablo"><thead><tr><th>Stok kodu</th><th>Başlık</th><th>Adet</th><th>KDV dahil fiyat</th><th>İhracat fiyatı</th><th>Teslim</th></tr></thead><tbody><?php foreach (array_slice($sat, 0, 20) as $x): ?><tr><td><?= e($x['stok_kod']) ?></td><td><?= e($x['baslik']) ?></td><td><?= $x['adet'] ?></td><td><?= e(fiyat_yaz($x)) ?>, <?= e(BIRIMLER[$x['birim']]) ?></td><td><?= $x['ihr_fiyat'] !== null ? e(fiyat_yaz(['fiyat' => $x['ihr_fiyat'], 'para' => $x['ihr_para']] + $x)) : '-' ?></td><td><?= $x['temin'] ? $x['temin'] . ' iş günü' : 'Stokta' ?></td></tr><?php endforeach ?></tbody></table></div>
<form method="post"><?= csrf_alan() ?><p><button class="dugme" name="islem" value="yayinla">Hepsini yayınla</button></p></form></section><?php endif ?>
<div class="dar"><form class="form" method="post" enctype="multipart/form-data"><h2>1. Ürün listesi</h2><?= csrf_alan() ?>
<?= alan('kaynak', 'Kaynak', $_POST, 'required maxlength="40"', 'text', 'Sitede gösterilmez. Kendi stoğunuz için stok, tedarikçiler için tedarikci-1 gibi yazın.') ?>
<label>CSV dosyası<small>Sütunlar için <a href="/assets/urun-sablonu.csv">örnek dosyayı</a> kullanın. Alış fiyatı eklemeyin.</small><input type="file" name="liste" accept=".csv,text/csv" required></label>
<label class="onay"><input type="checkbox" name="durdur" value="1"<?= $durdur ? ' checked' : '' ?>> Bu kaynağın listede olmayan ilanlarını durdur</label><button class="dugme" name="islem" value="kontrol">Kontrol et</button></form>
<form class="form" method="post" enctype="multipart/form-data"><h2>2. Fotoğraflar</h2><?= csrf_alan() ?><label>Fotoğraf dosyaları<small>Dosya adı stok kodu olsun: ORNEK-001.jpg, ikinci fotoğraf ORNEK-001_2.jpg. Bir seferde en fazla 20 dosya.</small><input type="file" name="foto[]" accept="image/jpeg,image/png,image/webp" multiple required></label><button class="dugme" name="islem" value="foto">Fotoğrafları ekle</button></form></div><?php
        sayfa('Toplu ürün yükleme', ob_get_clean());
    }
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
            gecmis_yaz($id);
            eposta($x['eposta'], $is === 'ilan-onayla' ? 'İlanınız yayında' : 'İlanınızda düzeltme gerekiyor', $x['baslik'] . "\n" . ($is === 'ilan-ret' ? $g('neden') . "\n" . ayar('site_url') . "/panel/ilan/$id" : ayar('site_url') . ilan_yolu($x)));
            git('/yonetim', $is === 'ilan-onayla' ? 'İlan yayında.' : 'Düzeltme istendi.');
        }
        if (in_array($is, ['talep-onayla', 'talep-kaldir'], true)) {
            if ($is === 'talep-onayla') sorgu("UPDATE talep SET durum = 'yayinda' WHERE id = ? AND durum = 'bekliyor' AND hizmet = ''", [$id]);
            else talep_kapat($id);
            git('/yonetim', $is === 'talep-onayla' ? 'Talep yayında.' : 'Talep kaldırıldı.');
        }
        if ($is === 'sikayet-kapat') { sorgu('UPDATE sikayet SET kapandi = 1 WHERE id = ?', [$id]); git('/yonetim', 'Bildirim kapatıldı.'); }
        hata(404);
    }
    temizle();
    $firmalar = hepsi("SELECT * FROM firma WHERE yonetici = 0 ORDER BY CASE durum WHEN 'bekliyor' THEN 0 ELSE 1 END, id DESC LIMIT 200");
    $bekleyen = hepsi(ILAN_SEC . "WHERE i.durum = 'bekliyor' AND f.durum = 'onayli' ORDER BY i.id LIMIT 100");
    $talepler = hepsi("SELECT * FROM talep WHERE durum <> 'kapali' AND kayit > ? ORDER BY CASE durum WHEN 'bekliyor' THEN 0 ELSE 1 END, id DESC LIMIT 100", [time() - TALEP_SURE]);
    $sik = hepsi('SELECT s.*, i.baslik FROM sikayet s JOIN ilan i ON i.id = s.ilan_id WHERE s.kapandi = 0 ORDER BY s.id');
    ob_start(); ?>
<h1>Yönetim</h1>
<p><a class="dugme ikincil" href="/yonetim/aktar">Toplu ürün yükle</a> <a class="dugme ikincil" href="/yonetim/gib">GİB ilan listesi</a></p>
<dl class="sayilar"><div><dt>Yayındaki ilan</dt><dd><?= sayi("SELECT COUNT(*) FROM ilan WHERE durum = 'yayinda'") ?></dd></div><div><dt>Onaylı satıcı</dt><dd><?= sayi("SELECT COUNT(*) FROM firma WHERE durum = 'onayli' AND yonetici = 0") ?></dd></div><div><dt>Alıcı mesajı, 30 gün</dt><dd><?= sayi('SELECT COUNT(*) FROM mesaj WHERE kayit > ?', [time() - 2592000]) ?></dd></div><div><dt>Satıldı</dt><dd><?= sayi("SELECT COUNT(*) FROM ilan WHERE durum = 'satildi'") ?></dd></div></dl>
<h2>Onay bekleyen ilanlar</h2>
<?php if (!$bekleyen): ?><p class="soluk">Bekleyen ilan yok.</p><?php endif; foreach ($bekleyen as $i): ?><div class="inceleme"><?php if ($i['foto']): ?><img src="/uploads/k-<?= e($i['foto']) ?>" alt=""><?php endif ?><div><p><a href="<?= e(ilan_yolu($i)) ?>"><b><?= e($i['baslik']) ?></b></a></p><p class="soluk"><?= e($i['unvan']) ?>, <?= $i['adet'] ?> adet, <?= e(fiyat_yaz($i)) ?></p><p><?= e(mb_strimwidth($i['aciklama'], 0, 240, '…')) ?></p><form method="post" class="satirici"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $i['id'] ?>"><button class="dugme" name="islem" value="ilan-onayla">Yayınla</button><input name="neden" maxlength="400" aria-label="Düzeltme nedeni" placeholder="Düzeltme nedeni"><button class="dugme ikincil" name="islem" value="ilan-ret">Düzeltme iste</button></form></div></div><?php endforeach ?>
<h2>Alıcı talepleri</h2><?php if (!$talepler): ?><p class="soluk">Talep yok.</p><?php else: ?><ul class="talepler"><?php foreach ($talepler as $x): ?><?= substr(talep($x, true), 0, -5) ?><form method="post" class="satirici"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $x['id'] ?>"><?php if ($x['durum'] === 'bekliyor' && $x['hizmet'] === ''): ?><button class="dugme" name="islem" value="talep-onayla">Yayınla</button><?php endif ?><button class="dugme ikincil" name="islem" value="talep-kaldir">Kaldır</button></form></li><?php endforeach ?></ul><?php endif ?>
<?php if ($sik): ?><h2>Bildirilen ilanlar</h2><?php foreach ($sik as $s): ?><div class="inceleme"><div><p><a href="/ilan/<?= $s['ilan_id'] ?>"><b><?= e($s['baslik']) ?></b></a></p><p><?= e($s['metin']) ?></p><form method="post" class="satirici"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><button class="dugme ikincil" name="islem" value="sikayet-kapat">Kapat</button></form></div></div><?php endforeach; endif ?>
<h2>Firmalar</h2><?php if (!$firmalar): ?><p class="soluk">Henüz başvuru yok.</p><?php else: ?><div class="kaydir"><table class="tablo"><thead><tr><th>Firma</th><th>Vergi no</th><th>Yetkili</th><th>İletişim</th><th>Durum</th><th>İşlem</th></tr></thead><tbody><?php foreach ($firmalar as $x): ?><tr><td><?= e($x['unvan']) ?><br><small><?= e($x['sehir']) ?></small></td><td><?= e($x['vergi_no']) ?></td><td><?= e($x['yetkili']) ?></td><td>+<?= e($x['telefon']) ?><br><small><?= e($x['eposta']) ?></small></td><td><?= ['bekliyor' => 'Bekliyor', 'onayli' => 'Onaylı', 'engelli' => 'Engelli'][$x['durum']] ?></td><td class="islem"><form method="post"><?= csrf_alan() ?><input type="hidden" name="id" value="<?= $x['id'] ?>"><?php if ($x['durum'] !== 'onayli'): ?><button class="baglanti" name="islem" value="firma-onayla">Onayla</button><?php endif; if ($x['durum'] !== 'engelli'): ?> <button class="baglanti" name="islem" value="firma-engelle">Engelle</button><?php endif ?></form></td></tr><?php endforeach ?></tbody></table></div><?php endif;
    sayfa('Yönetim', ob_get_clean());

case 'nasil':
    if (dil() !== 'tr') sayfa(t('Nasıl çalışır?'), '<div class="dar"><h1>' . t('Nasıl çalışır?') . '</h1><ol><li>' . implode('</li><li>', (require dirname(__DIR__) . '/src/dil/' . dil() . '.php')['nasil']) . '</li></ol><p>' . t('Sitede sipariş ve ödeme alınmaz. Başka firmaların satışlarına taraf değiliz. "Site sahibinin ürünü" yazan ilanlarda satıcı biziz.') . '</p></div>');
    sayfa('Nasıl çalışır?', '<div class="dar"><h1>Nasıl çalışır?</h1><h2>Satıcıysanız</h2><ol><li>Firmanızı vergi numarasıyla kaydedin.</li><li>Onaydan sonra ürünün fotoğrafını, adedini ve fiyatını girin.</li><li>İlk kontrol bitince ilan yayına girer.</li><li>Alıcı sizi arar veya mesaj bırakır. Fatura ve kargo size aittir.</li></ol><h2>Alıcıysanız</h2><ol><li>Kod, marka veya çapla arayın.</li><li>Satıcıyı arayın, adet ve ölçüyü yazılı teyit edin.</li><li>Faturalı alın, ödemeyi satıcıyla kararlaştırın.</li></ol><p>Sitede sipariş ve ödeme alınmaz. Başka firmaların satışlarına taraf değiliz. "Site sahibinin ürünü" yazan ilanlarda satıcı biziz; fatura, teslim ve iade bize aittir.</p></div>');
case 'kosullar':
    $kim = trim((string) ayar('isletmeci')) !== '' ? nl2br(e(trim((string) ayar('isletmeci')))) : '(işletmeci bilgisi config.php içinde eksik)';
    sayfa('Kullanım koşulları', '<div class="dar"><h1>Kullanım koşulları</h1><p class="uyari">Taslak metin. Yayından önce hukukçu kontrolünden geçmelidir.</p><p>Siteyi işleten:<br>' . $kim . '</p><p>Yürürlük: ' . KOSUL_TARIH . '</p><ol>'
        . '<li>Site ilan yayımlar; sitede ödeme, sepet ve sipariş yoktur. İlan bağlayıcı teklif, mesaj sipariş değildir.</li>'
        . '<li>"Site sahibinin ürünü" yazan ilanlarda satıcı, siteyi işleten firmadır. Diğer ilanlarda sözleşme alıcı ile ilan sahibi firma arasında kurulur; fatura, teslim, ayıp ve iadeden ilan sahibi sorumludur. İşletmecinin kanundan doğan sorumluluğu saklıdır.</li>'
        . '<li>Yalnız vergi mükellefi firmalar ilan verir. Firma bilgilerinin doğru olduğunu ve ürünü satmaya yetkili olduğunu beyan eder. Ürün başkasına aitse sahibinin unvanını ve vergi numarasını bildirir.</li>'
        . '<li>Türkçe ilanda fiyat Türk lirası ve KDV dahil yazılır. Yabancı dildeki fiyat yalnız Türkiye dışına teslim için geçerlidir. İlanda aksi yazmıyorsa kargo fiyata dahil değildir.</li>'
        . '<li>Fotoğraf satılan ürüne ait olur. İkinci el, açık kutu, bilenmiş veya eksik ürün ve bilinen kusur açıkça yazılır. Üretildiği ülke doğru yazılır. Sıfır ve ithal üründe imalatçı veya ithalatçı bilgisi ve gerekli Türkçe uyarılar açıklamaya eklenir. Stokta olmayan ürünün temin süresi yazılır.</li>'
        . '<li>Hacizli, rehinli, çalıntı, kaçak, taklit veya güvensiz ürün yayımlanamaz. Yaptırım uygulanan kişi ve ülkelere satış için site kullanılamaz.</li>'
        . '<li>Tüketiciye satan firma ön bilgilendirme, cayma ve ayıplı mal kurallarını kendisi uygular. Yalnız işletmelere satan firma bunu ilanda belirtir ve satıştan önce alıcının vergi kaydını ister.</li>'
        . '<li>Firma, mesaj ve talep sahiplerinin bilgilerini yalnız o ürün için görüşmek üzere kullanır; reklam için kullanamaz, başkasına veremez, iş bitince siler.</li>'
        . '<li>İlan ve satıcı bilgileri, mevzuatın istediği durumda Gelir İdaresine ve yetkili kurumlara bildirilir. İlan geçmişi bu amaçla saklanır.</li>'
        . '<li>Hak ihlali ilandaki formla bildirilir; en geç 48 saat içinde değerlendirilir. Açık ihlalde ilan hemen durdurulur. Firma belgeyle itiraz edebilir.</li>'
        . '<li>Kurala uymayan ilan kaldırılır, tekrarında hesap kapatılır; gerekçe firmaya bildirilir.</li>'
        . '<li>Kayıt ve ilan şu an ücretsizdir. Ücret getirilirse en az 30 gün önce bildirilir ve ayrıca kabul edilmeden ücret alınmaz.</li></ol></div>');
case 'kvkk':
    $kim = trim((string) ayar('isletmeci')) !== '' ? nl2br(e(trim((string) ayar('isletmeci')))) : '(işletmeci bilgisi config.php içinde eksik)';
    sayfa('Kişisel veriler', '<div class="dar"><h1>Kişisel veriler</h1><p class="uyari">Taslak metin. Yayından önce hukukçu kontrolünden geçmelidir.</p><p><b>Veri sorumlusu:</b><br>' . $kim . '</p><ul>'
        . '<li><b>Satıcı firma yetkilisi:</b> unvan, vergi veya kimlik numarası, yetkili adı, telefon, e-posta, şehir ve şifre özeti; üyeliği kurmak, vergi kaydını kontrol etmek ve ilanı yayımlamak için işlenir (sözleşmenin kurulması ve ifası, hukuki yükümlülük). Unvan, şehir ve telefon ilanda herkese açıktır. Vergi numarası ve varsa ürün sahibinin bilgisi gösterilmez.</li>'
        . '<li><b>Mesaj gönderen alıcı:</b> ad, firma, ülke, iletişim bilgisi ve mesaj; isteği ilan sahibine ulaştırmak için işlenir ve ona iletilir (sözleşmenin kurulması). Firma aldığı bilgiden kendisi de sorumludur. Kayıt 12 ay sonra silinir.</li>'
        . '<li><b>Arıyorum talebi:</b> aranan ürün, açıklama, ülke ve bütçe herkese açıktır; açıklamaya telefon yazmayın. Ad, firma ve iletişim bilgisini giriş yapmış onaylı satıcılar ve yönetici görür. Talep 60 gün sonra kapanır ve kişisel bilgiler silinir.</li>'
        . '<li><b>Bileme ve özel takım isteği:</b> istek, ad, firma ve iletişim bilgisi teklif hazırlamak için işlenir (sözleşmenin kurulması). Yalnız siteyi işleten firma görür, yayımlanmaz. 60 gün sonra kişisel bilgiler silinir.</li>'
        . '<li><b>İlan bildirimi:</b> yazdığınız metin ihlali incelemek için işlenir (hukuki yükümlülük, hakkın korunması); kapatılan bildirim en geç 12 ay sonra silinir.</li>'
        . '<li><b>İlan kayıtları:</b> ilan geçmişi ve satıcı kimlik bilgisi vergi ve ürün izlenebilirliği kuralları için 10 yıl saklanır.</li>'
        . '<li><b>Güvenlik:</b> IP adresi ve giriş denemeleri kötüye kullanımı önlemek için yaklaşık bir gün saklanır (meşru menfaat). Barındırma firmasının erişim kayıtları ayrıca tutulur.</li>'
        . '<li><b>Kime aktarılır?</b> İlan sahibi veya onaylı satıcı firmaya, barındırma ve e-posta hizmeti veren firmaya, mevzuatın istediği durumda Gelir İdaresine ve yetkili kurumlara.</li>'
        . '<li><b>Yedek:</b> silinen kayıtlar en çok 14 yedek boyunca yedeklerde kalabilir.</li>'
        . '<li><b>Çerez:</b> oturum çerezi ve dili elle seçerseniz 180 günlük dil çerezi kullanılır. Reklam ve analiz çerezi yoktur. Ülkeniz IP adresinden sunucumuzda tahmin edilir, kaydedilmez. Ülke verisi: Number Resource Organization (nro.net), CC BY 4.0.</li>'
        . '<li><b>WhatsApp:</b> düğme sizi WhatsApp uygulamasına götürür; oradaki veriler onun kurallarına tabidir.</li>'
        . '<li><b>Toplama yöntemi:</b> site formları ve sunucu kayıtları, elektronik ortam.</li>'
        . '<li><b>Haklarınız:</b> 6698 sayılı Kanunun 11. maddesindeki haklar için yukarıdaki adreslerden başvurabilirsiniz. En geç 30 gün içinde yanıtlanır.</li></ul></div>');
}
hata(404);
