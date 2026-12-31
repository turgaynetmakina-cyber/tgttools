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
<?php $es = esler() ?: (cevrilir() ? array_combine(array_keys(DILLER), array_map(fn($k) => u(cevrilir(), $k), array_keys(DILLER))) : []); if ($es): ?><link rel="canonical" href="<?= e(ayar('site_url') . ($es[dil()] ?? $es['tr'])) ?>">
<?php if (count($es) > 1): foreach ($es + ['x-default' => $es['en']] as $k => $x): ?><link rel="alternate" hreflang="<?= $k ?>" href="<?= e(ayar('site_url') . $x) ?>">
<?php endforeach; endif; endif ?>
<link rel="icon" href="/assets/simge.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/assets/simge-180.png">
<meta name="theme-color" content="#0f2a47">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= $ad ?>">
<meta property="og:title" content="<?= e($baslik ?: t(ayar('slogan'))) ?>">
<meta property="og:image" content="<?= e(ayar('site_url') . paylasim()) ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="stylesheet" href="/assets/stil.css?v=<?= filemtime(dirname(__DIR__) . '/public/assets/stil.css') ?>">
</head>
<body>
<a class="atla" href="#icerik"><?= t('İçeriğe geç') ?></a>
<?php if (ayar('test_modu')): ?><p class="test"><?= t('Test sürümü: ilanlar gerçek satış için değildir.') ?></p><?php endif ?>
<?php if (cevrilir()): ?><nav class="diller" aria-label="<?= t('Dil') ?>"><div class="en"><span class="vitrin"><?= t('Yurt içi satış: fiyatlar KDV dahil') ?></span><?php foreach (DILLER as $k => $x): ?><a href="<?= e(u(cevrilir(), $k) . '?' . http_build_query(['dil' => $k] + $_GET)) ?>" rel="nofollow" lang="<?= $k ?>"<?= $k === dil() ? ' aria-current="true"' : '' ?>><?= $x ?></a><?php endforeach ?></div></nav><?php endif ?>
<?php if (dil() === 'tr' && cevrilir() && !$f && ($o = ulke_oneri()) !== '' && (!esler() || isset(esler()[$o]))): ?><p class="serit" lang="<?= $o ?>" dir="<?= $o === 'ar' ? 'rtl' : 'ltr' ?>"><a href="<?= e(u(cevrilir(), $o)) ?>?dil=<?= $o ?>" rel="nofollow"><?= ['en' => 'Buying from outside Türkiye? See export prices in English', 'fr' => 'Vous achetez hors de Turquie ? Voir les prix export en français', 'ar' => 'تشتري من خارج تركيا؟ اعرض أسعار التصدير بالعربية'][$o] ?></a></p><?php endif ?>
<header><div class="en">
  <a class="marka" href="<?= u('/') ?>"><svg class="logo" viewBox="0 0 48 48" aria-hidden="true"><path class="raf" d="M5 8h38v7H5z"/><path d="M17 18h14v3.5L17 28zM17 31.5 31 25v6l-14 6.5zM17 41l14-6.5V41l-2 2H17z"/></svg><span dir="ltr"><?= str_replace('ToolRaf', 'Tool<span class="raf">Raf</span>', $ad) ?></span></a>
  <nav aria-label="<?= t('Ana menü') ?>">
    <a href="<?= u('/ilanlar') ?>"><?= t('İlanlar') ?></a>
    <a href="<?= u('/arananlar') ?>"><?= t('Arananlar') ?></a>
    <?php if (dil() === 'tr'): ?><a href="/hizmet">Bileme</a><?php endif ?>
    <?php if (dil() !== 'tr'): ?><?php elseif ($f): ?>
      <?php if ($f['yonetici']): ?><a href="/yonetim">Yönetim</a><?php endif ?>
      <a href="/panel">Firmam</a>
      <form method="post" action="/cikis"><?= csrf_alan() ?><button class="baglanti">Çıkış</button></form>
    <?php else: ?><a href="/giris">Giriş</a><?php endif ?>
    <?php if (dil() === 'tr'): ?><a class="dugme" href="<?= $f ? '/panel/ilan' : '/kayit' ?>">İlan ver</a><?php endif ?>
  </nav>
</div></header>
<main id="icerik" class="en">
<?php if ($b): ?><p class="bildirim" role="status"><?= e($b) ?></p><?php endif ?>
<?= $govde ?>
</main>
<footer><div class="en">
  <div><b class="imza"><?= $ad ?></b><p><?= t('%s, firmaların ilan yayımladığı bir sitedir. Diğer firmaların ilanlarında satış alıcı ile o firma arasındadır. "Site sahibinin ürünü" yazan ilanlarda satıcı siteyi işletendir.', $ad) ?></p></div>
  <?php if ($is = trim((string) ayar('isletmeci'))): ?><div><b><?= t('Siteyi işleten') ?></b><p dir="auto"><?= nl2br(e($is)) ?></p></div><?php endif ?>
  <p class="baglar"><a href="<?= u('/nasil') ?>"><?= t('Nasıl çalışır?') ?></a> <a href="/kosullar"><?= t('Kullanım koşulları') ?></a> <a href="/kvkk"><?= t('Kişisel veriler') ?></a></p>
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

/** Kanonik adres ve öteki dillerdeki eşleri: dil => yol. Boşsa cevrilir() kullanılır. */
function esler(?array $y = null): array
{
    static $e = [];
    return $y !== null ? $e = $y : $e;
}

/** Bağlantı WhatsApp veya LinkedIn'de paylaşılınca çıkan görsel. */
function paylasim(?string $yol = null): string
{
    static $y = '/assets/paylasim.png';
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
/** Talep satırı. İletişim yalnız onaylı satıcıya gösterilir. */
function talep(array $t, bool $satici): string
{
    $yer = $t['ulke'] !== '' ? ', ' . $t['ulke'] : '';
    return '<li><p class="soluk">' . e($t['hizmet'] !== '' ? HIZMETLER[$t['hizmet']] . ' teklifi' : t(KATEGORILER[$t['kategori']])) . e($yer) . '</p><h3 dir="auto">' . e($t['baslik']) . '</h3><p dir="auto">' . nl2br(e($t['metin'])) . '</p>'
        . ($t['butce'] !== '' ? '<p><b>' . t('Bütçe') . ':</b> <bdi>' . e($t['butce']) . '</bdi></p>' : '')
        . ($satici ? '<p class="iletisim"><b>' . t('Kimden') . ':</b> ' . e(trim($t['ad'] . ' ' . $t['firma'])) . ', <bdi>' . e($t['iletisim']) . '</bdi></p>' : '') . '</li>';
}
/** Kategori ve güven simgeleri: 48'lik çizgi çizimler. */
function ikon(string $k): string
{
    $c = [
        'kesici-takim' => '<path d="M18 4h12v17H18zM18 21v19l3 4h6l3-4V21M18 29l12-7M18 37l12-8M21 44l9-7"/>',
        'insert'       => '<path d="M24 5 39 24 24 43 9 24z"/><path d="M24 12 33.5 24 24 36 14.5 24z"/><circle cx="24" cy="24" r="4.5"/>',
        'tutucu'       => '<path d="M21 3h6v5h-6zM19 8h10l4 15H15zM11 23h26v8H11zM11 27h26M17 31h14v9H17zM21 40h6v5h-6z"/>',
        'baglama'      => '<path d="M5 34h38v7H5zM8 14h9v20H8zM25 14h9v20h-9zM34 24h8M42 18v12M17 19h8v9h-8z"/>',
        'olcu'         => '<path d="M4 12h40v8H4zM7 20v18l5-6V20M22 20v12l-5 6V20M20 9h11v14H20zM35 12v4M39 12v4"/>',
        'toplu'        => '<path d="M5 25h18v17H5zM25 25h18v17H25zM15 7h18v18H15zM11 25v6h6v-6M31 25v6h6v-6M21 7v6h6V7"/>',
        'aksesuar'     => '<path d="M14 6.5h20L44 24 34 41.5H14L4 24z"/><circle cx="24" cy="24" r="9"/><circle cx="24" cy="24" r="6"/>',
        'cnc-tezgah'   => '<path d="M4 7h40v32H4zM9 12h20v20H9zM34 12h6v9h-6zM34 25h6M34 29h6M19 12v7M16 19h6l-3 5zM7 39v4M41 39v4"/>',
        'universal'    => '<path d="M4 10h13v18H4zM17 15h4v8h-4zM21 19h12M33 14h9v14h-9zM4 28h40v5H4zM7 33v10M13 33v10M35 33v10M41 33v10M25 23v5M22 23h6"/>',
        'onay'         => '<path d="M24 4 40 10v13c0 10-7 17-16 21C15 40 8 33 8 23V10zM16 24l6 6 11-12"/>',
        'incele'       => '<circle cx="21" cy="21" r="14"/><path d="m31 31 12 12M15 21l4 5 8-9"/>',
        'yazili'       => '<path d="M10 4h20l8 8v32H10zM30 4v8h8M16 20h16M16 27h16M16 34h10"/>',
    ][$k];
    return '<svg class="ikon" viewBox="0 0 48 48" aria-hidden="true">' . $c . '</svg>';
}
function kart(array $i): string
{
    $resim = $i['foto'] ? '<img src="/uploads/k-' . e($i['foto']) . '" alt="" loading="lazy">' : '<span class="fotosuz">' . ikon($i['kategori']) . '</span>';
    $oz = array_filter([$i['marka'], $i['cap'] !== null ? 'Ø' . cap_yaz($i['cap']) : '', $i['temin'] ? '' : t('%s adet', $i['adet'])]);
    return '<li class="kart"><a href="' . e(ilan_yolu($i)) . '"><div class="gorsel">' . $resim . '</div><div class="yazi">'
        . '<span class="durum d-' . e($i['durum_urun']) . '">' . e(t(DURUMLAR[$i['durum_urun']])) . '</span><h3 dir="auto">' . e(baslik($i)) . '</h3><p>' . e(implode(' · ', $oz)) . '</p>'
        . ($i['temin'] ? '<p class="temin">' . t('Siparişle, yaklaşık %s iş günü', $i['temin']) . '</p>' : '') . '<p class="fiyat">' . e(fiyat_yaz($i)) . (vitrin_fiyat($i)['fiyat'] !== null && $i['birim'] === 'adet' ? ' <small>' . t('/ adet') . '</small>' : '') . '</p><p class="firma">' . ikon('onay') . '<span><bdi>' . e($i['unvan']) . '</bdi><br><small>' . e($i['sehir']) . ($i['ev'] ? ' · ' . t('Site sahibinin ürünü') : '') . '</small></span></p></div></a></li>';
}
const ILAN_SEC = "SELECT i.*, f.unvan, f.sehir, f.telefon, f.ev, f.eposta,
    (SELECT dosya FROM foto WHERE ilan_id = i.id ORDER BY id LIMIT 1) AS foto FROM ilan i JOIN firma f ON f.id = i.firma_id ";
