<?php
declare(strict_types=1);

function sayfa(string $baslik, string $govde, string $aciklama = ''): never
{
    $f = ben();
    $b = $_SESSION['bildirim'] ?? '';
    unset($_SESSION['bildirim']);
    $ad = e(ayar('site_adi'));
    ?><!DOCTYPE html>
<html lang="<?= dil() ?>"<?= dil() === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $baslik ? e($baslik) . ' | ' . $ad : $ad . ' | ' . e(t(ayar('slogan'))) ?></title>
<?php if ($aciklama): ?><meta name="description" content="<?= e(mb_substr($aciklama, 0, 155)) ?>"><?php endif ?>
<?php if (ayar('test_modu')): ?><meta name="robots" content="noindex, nofollow"><?php endif ?>
<?php if (cevrilir()): foreach (DILLER as $k => $x): ?><link rel="alternate" hreflang="<?= $k ?>" href="<?= e(ayar('site_url') . u(cevrilir(), $k)) ?>">
<?php endforeach; endif ?>
<link rel="stylesheet" href="/assets/stil.css?v=<?= filemtime(dirname(__DIR__) . '/public/assets/stil.css') ?>">
</head>
<body>
<a class="atla" href="#icerik"><?= t('İçeriğe geç') ?></a>
<?php if (ayar('test_modu')): ?><p class="test"><?= t('Test sürümü: ilanlar gerçek satış için değildir.') ?></p><?php endif ?>
<header><div class="en">
  <a class="marka" href="<?= u('/') ?>"><?= $ad ?></a>
  <nav aria-label="<?= t('Ana menü') ?>">
    <a href="<?= u('/ilanlar') ?>"><?= t('İlanlar') ?></a>
    <?php if (dil() !== 'tr'): ?><a href="<?= u('/nasil') ?>"><?= t('Nasıl çalışır?') ?></a><?php elseif ($f): ?>
      <?php if ($f['yonetici']): ?><a href="/yonetim">Yönetim</a><?php endif ?>
      <a href="/panel">Firmam</a>
      <form method="post" action="/cikis"><?= csrf_alan() ?><button class="baglanti">Çıkış</button></form>
    <?php else: ?><a href="/giris">Giriş</a><?php endif ?>
    <?php if (dil() === 'tr'): ?><a class="dugme" href="<?= $f ? '/panel/ilan' : '/kayit' ?>">İlan ver</a><?php endif ?>
  </nav>
</div></header>
<?php if (cevrilir()): ?><nav class="diller" aria-label="<?= t('Dil') ?>"><div class="en"><?php foreach (DILLER as $k => $x): ?><a href="<?= e(u(cevrilir(), $k)) ?>" lang="<?= $k ?>"<?= $k === dil() ? ' aria-current="true"' : '' ?>><?= $x ?></a><?php endforeach ?></div></nav><?php endif ?>
<main id="icerik" class="en">
<?php if ($b): ?><p class="bildirim" role="status"><?= e($b) ?></p><?php endif ?>
<?= $govde ?>
</main>
<footer><div class="en">
  <p><?= t('%s bir ilan sitesidir. Satış, fatura, kargo ve iade alıcı ile satıcı firma arasındadır.', $ad) ?></p>
  <p><a href="<?= u('/nasil') ?>"><?= t('Nasıl çalışır?') ?></a> <a href="/kosullar"><?= t('Kullanım koşulları') ?></a> <a href="/kvkk"><?= t('Kişisel veriler') ?></a></p>
</div></footer>
</body></html><?php
    exit;
}

/** Sayfanın öteki dillerdeki yolu; yalnız Türkçe sayfalarda boş. */
function cevrilir(?string $yol = null): string
{
    static $y = '';
    return $yol !== null ? $y = $yol : $y;
}

function hata(int $kod): never
{
    http_response_code($kod);
    $m = [404 => ['Sayfa bulunamadı', 'İlan kaldırılmış veya satılmış olabilir.'],
          403 => ['Oturum süreniz doldu', 'Sayfayı yenileyip işlemi yeniden yapın.'],
          429 => ['Çok fazla deneme yapıldı', 'Lütfen 15 dakika sonra yeniden deneyin.'],
          500 => ['Bir sorun oluştu', 'İşlem tamamlanamadı. Biraz sonra yeniden deneyin.']][$kod];
    sayfa(t($m[0]), '<h1>' . t($m[0]) . '</h1><p>' . t($m[1]) . '</p><p><a class="dugme" href="' . u('/ilanlar') . '">' . t('İlanlara dön') . '</a></p>');
}

function hatalar(array $h): string
{
    return $h ? '<div class="hatalar" role="alert"><p>' . t('Düzeltilmesi gerekenler:') . '</p><ul><li>' . implode('</li><li>', array_map('e', $h)) . '</li></ul></div>' : '';
}
function alan(string $ad, string $etiket, array $v, string $ek = 'required', string $tur = 'text', string $ipucu = ''): string
{
    return "<label>" . e($etiket) . ($ipucu ? "<small>" . e($ipucu) . "</small>" : '') . "<input type=\"$tur\" name=\"$ad\" value=\"" . ($tur === 'password' ? '' : e($v[$ad] ?? '')) . "\" $ek></label>";
}
function secim(string $ad, string $etiket, array $s, mixed $secili, string $bos = ''): string
{
    $h = "<label>" . e($etiket) . "<select name=\"$ad\">" . ($bos ? "<option value=\"\">" . e($bos) . "</option>" : '');
    foreach ($s as $k => $t) $h .= '<option value="' . e($k) . '"' . ((string) $k === (string) $secili ? ' selected' : '') . '>' . e($t) . '</option>';
    return $h . '</select></label>';
}
function kart(array $i): string
{
    $resim = $i['foto'] ? '<img src="/uploads/k-' . e($i['foto']) . '" alt="" loading="lazy">' : '<span class="fotosuz">' . e(t(KATEGORILER[$i['kategori']])) . '</span>';
    $oz = array_filter([$i['marka'], $i['cap'] !== null ? 'Ø' . cap_yaz($i['cap']) : '', t('%s adet', $i['adet'])]);
    return '<li class="kart"><a href="' . e(ilan_yolu($i)) . '"><div class="gorsel">' . $resim . '</div><div class="yazi">'
        . '<span class="durum d-' . e($i['durum_urun']) . '">' . e(t(DURUMLAR[$i['durum_urun']])) . '</span><h3 dir="auto">' . e(baslik($i)) . '</h3><p>' . e(implode(' · ', $oz)) . '</p>'
        . '<p class="fiyat">' . e(fiyat_yaz($i)) . '</p><p class="soluk">' . e($i['unvan']) . ', ' . e($i['sehir']) . ($i['ev'] ? ' <b class="ev">' . t('Site sahibinin ürünü') . '</b>' : '') . '</p></div></a></li>';
}
const ILAN_SEC = "SELECT i.*, f.unvan, f.sehir, f.telefon, f.ev, f.eposta,
    (SELECT dosya FROM foto WHERE ilan_id = i.id ORDER BY id LIMIT 1) AS foto FROM ilan i JOIN firma f ON f.id = i.firma_id ";
