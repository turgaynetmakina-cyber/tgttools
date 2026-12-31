<?php
declare(strict_types=1);
// Site sahibinin ürün listesini (CSV) ilanlara çevirir. Eşleşme: kaynak adı + stok kodu.

const AKTAR_SUTUN = ['stok_kodu', 'baslik', 'kategori', 'durum', 'marka', 'urun_kodu', 'cap', 'adet', 'fiyat', 'para', 'birim', 'temin_gun', 'ihracat', 'ihracat_fiyat', 'ihracat_para', 'aciklama', 'baslik_en', 'uretim_yeri', 'kargo'];

/** @return array{0: list<array>, 1: list<string>} satırlar ve hatalar */
function aktar_oku(string $dosya): array
{
    $s = (string) file_get_contents($dosya);
    if (str_starts_with($s, "\xEF\xBB\xBF")) $s = substr($s, 3);
    if (!mb_check_encoding($s, 'UTF-8')) $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1254'); // Excel'in eski Türkçe CSV biçimi
    $ilk = strtok($s, "\r\n") ?: '';
    $ayrac = substr_count($ilk, ';') >= substr_count($ilk, ',') ? ';' : ',';
    $f = fopen('php://temp', 'r+'); fwrite($f, $s); rewind($f);
    $bas = array_map(fn($x) => strtolower(trim((string) $x)), fgetcsv($f, null, $ayrac, '"', '') ?: []);
    if ($eksik = array_diff(['stok_kodu', 'baslik', 'kategori', 'durum', 'adet', 'aciklama'], $bas)) return [[], ['Eksik sütun: ' . implode(', ', $eksik)]];
    if ($fazla = array_diff($bas, AKTAR_SUTUN)) return [[], ['Tanınmayan sütun: ' . implode(', ', $fazla) . '. Alış fiyatı gibi iç bilgileri dosyadan silin.']];
    $satirlar = $hata = $gorulen = []; $no = 1;
    while (($r = fgetcsv($f, null, $ayrac, '"', '')) !== false) {
        $no++;
        if (trim(implode('', array_map('strval', $r))) === '') continue;
        if (count($r) !== count($bas)) { $hata[] = "Satır $no: sütun sayısı başlıkla uyuşmuyor."; continue; }
        $x = array_map(fn($v) => trim((string) $v), array_combine($bas, $r)) + array_fill_keys(AKTAR_SUTUN, '');
        $h = [];
        $cap = $x['cap'] === '' ? null : sayi_oku($x['cap']); $fiyat = $x['fiyat'] === '' ? null : sayi_oku($x['fiyat']);
        $para = strtoupper($x['para'] ?: 'TRY'); if ($para === 'TL') $para = 'TRY';
        $ihrFiyat = $x['ihracat_fiyat'] === '' ? null : sayi_oku($x['ihracat_fiyat']); $ihrPara = strtoupper($x['ihracat_para'] ?: 'USD');
        $birim = $x['birim'] ?: 'adet'; $temin = $x['temin_gun'] === '' ? '0' : $x['temin_gun'];
        if ($x['stok_kodu'] === '' || mb_strlen($x['stok_kodu']) > 80) $h[] = 'stok_kodu boş veya çok uzun';
        elseif (isset($gorulen[mb_strtolower($x['stok_kodu'])])) $h[] = 'stok_kodu dosyada iki kez geçiyor';
        $gorulen[mb_strtolower($x['stok_kodu'])] = 1;
        if (mb_strlen($x['baslik']) < 8 || mb_strlen($x['baslik']) > 160) $h[] = 'baslik 8-160 karakter olmalı';
        if (!isset(KATEGORILER[$x['kategori']])) $h[] = 'kategori geçersiz';
        if (!isset(DURUMLAR[$x['durum']])) $h[] = 'durum geçersiz';
        if ($para !== 'TRY') $h[] = 'para TL olmalı; döviz fiyatını ihracat_fiyat ve ihracat_para sütunlarına yazın';
        $mense = '';
        $kargo = sade($x['kargo']);
        if (!in_array($kargo, ['', 'ayri', 'normal'], true)) $h[] = 'kargo boş, ayri veya normal olmalı';
        if ($x['uretim_yeri'] !== '') {
            foreach (MENSELER as $k => $u) if (sade($x['uretim_yeri']) === sade($u) || strtoupper($x['uretim_yeri']) === $k) $mense = $k;
            if ($mense === '') $h[] = 'uretim_yeri tanınmadı; ülke adını Türkçe yazın';
        }
        if (!isset(BIRIMLER[$birim])) $h[] = 'birim adet veya toplam olmalı';
        if (!preg_match('/^[1-9]\d{0,6}$/', $x['adet'])) $h[] = 'adet tam sayı olmalı';
        if (!preg_match('/^\d{1,3}$/', $temin)) $h[] = 'temin_gun 0-999 olmalı';
        if ($x['cap'] !== '' && ($cap === null || $cap > 9999)) $h[] = 'cap okunamadı';
        if ($x['fiyat'] !== '' && (!$fiyat || $fiyat > 999999999)) $h[] = 'fiyat okunamadı';
        if ($x['ihracat_fiyat'] !== '' && (!$ihrFiyat || $ihrFiyat > 999999999)) $h[] = 'ihracat_fiyat okunamadı';
        if (!isset(PARALAR[$ihrPara])) $h[] = 'ihracat_para TRY, USD veya EUR olmalı';
        if (in_array(sade($x['ihracat']), ['1', 'evet', 'e', 'x'], true) && $x['baslik_en'] === '') $h[] = 'ihracat ürününde baslik_en gerekli';
        if (mb_strlen($x['aciklama']) < 10) $h[] = 'aciklama en az 10 karakter olmalı';
        if ($h) { $hata[] = "Satır $no ({$x['stok_kodu']}): " . implode('; ', $h); continue; }
        $satirlar[] = ['stok_kod' => $x['stok_kodu'], 'baslik' => $x['baslik'], 'baslik_en' => mb_substr($x['baslik_en'], 0, 160), 'kategori' => $x['kategori'], 'durum_urun' => $x['durum'],
            'marka' => mb_substr($x['marka'], 0, 80), 'kod' => mb_substr($x['urun_kodu'], 0, 80), 'cap' => $cap, 'adet' => (int) $x['adet'], 'fiyat' => $fiyat, 'para' => $para, 'birim' => $birim, 'ihr_fiyat' => $ihrFiyat, 'ihr_para' => $ihrPara,
            'temin' => (int) $temin, 'ihracat' => in_array(sade($x['ihracat']), ['1', 'evet', 'e', 'x'], true) ? 1 : 0, 'aciklama' => mb_substr($x['aciklama'], 0, 5000), 'mense' => $mense, 'agir' => $kargo === 'ayri' || ($kargo === '' && in_array($x['kategori'], AGIR, true)) ? 1 : 0];
        if (count($satirlar) > 5000) return [[], ['Bir dosyada en fazla 5000 ürün olabilir.']];
    }
    if (!$satirlar && !$hata) $hata[] = 'Dosyada ürün yok.';
    return [$satirlar, $hata];
}

/** Yazmadan sayar veya yazar. Listeden düşen ürünler istenirse durdurulur, silinmez. */
function aktar_uygula(int $firma, string $kaynak, array $satirlar, bool $durdur, bool $yaz): array
{
    $var = [];
    foreach (hepsi('SELECT id, stok_kod, durum FROM ilan WHERE firma_id = ? AND kaynak = ?', [$firma, $kaynak]) as $r) $var[mb_strtolower($r['stok_kod'])] = $r;
    $say = ['yeni' => 0, 'guncel' => 0, 'durdur' => 0];
    if ($yaz) db()->beginTransaction();
    try {
        foreach ($satirlar as $s) {
            $a = mb_strtolower($s['stok_kod']);
            $s['ara'] = ara_metni($s);
            if ($i = $var[$a] ?? null) {
                $say['guncel']++; unset($var[$a]);
                // Satıldı işaretlenen ürün listede yeniden varsa tekrar yayına girer.
                if ($yaz) sorgu('UPDATE ilan SET ' . implode('=?, ', array_keys($s)) . "=?, durum='yayinda', ret_neden='', yayin=COALESCE(yayin, ?) WHERE id=?", [...array_values($s), time(), $i['id']]); if ($yaz) gecmis_yaz((int) $i['id']);
            } else {
                $say['yeni']++;
                if ($yaz) sorgu('INSERT INTO ilan (' . implode(',', array_keys($s)) . ',firma_id,kaynak,durum,kayit,yayin) VALUES (' . str_repeat('?,', count($s)) . "?,?,'yayinda',?,?)", [...array_values($s), $firma, $kaynak, time(), time()]); if ($yaz) gecmis_yaz((int) db()->lastInsertId());
            }
        }
        if ($durdur) foreach ($var as $r) if ($r['durum'] === 'yayinda') { $say['durdur']++; if ($yaz) { sorgu("UPDATE ilan SET durum='pasif' WHERE id=?", [$r['id']]); gecmis_yaz((int) $r['id']); } }
        if ($yaz) db()->commit();
    } catch (Throwable $t) { if ($yaz) db()->rollBack(); throw $t; }
    return $say;
}
