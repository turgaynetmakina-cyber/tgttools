<?php
declare(strict_types=1);

const KATEGORILER = [
    'kesici-takim' => 'Kesici takım',
    'insert'       => 'Kesici uç (insert)',
    'tutucu'       => 'Tutucu ve takım gövdesi',
    'baglama'      => 'Mengene, vakum tabla, bağlama',
    'olcu'         => 'Ölçü aletleri',
    'toplu'        => 'Toplu takım, atölye kapanışı',
    'aksesuar'     => 'Yedek parça ve aksesuar',
    'cnc-tezgah'   => 'CNC tezgâh',
    'universal'    => 'Üniversal tezgâh',
];
const DURUMLAR = [
    'sifir'      => 'Sıfır, kapalı kutu',
    'acik-kutu'  => 'Sıfır, açık kutu / eksik adet',
    'bilenmis'   => 'Bilenmiş',
    'kullanilmis'=> 'Kullanılmış',
];
const BIRIMLER = ['toplam' => 'Tamamı için', 'adet' => 'Adet fiyatı'];
const PARALAR = ['TRY' => 'TL', 'USD' => '$', 'EUR' => '€']; // yurt içi fiyat yalnız TL; döviz yalnız ihracat fiyatında
// Malın üretildiği ülke (markanın ülkesi değil).
const MENSELER = ['TR' => 'Türkiye', 'DE' => 'Almanya', 'US' => 'ABD', 'AT' => 'Avusturya', 'BE' => 'Belçika', 'GB' => 'Birleşik Krallık', 'BR' => 'Brezilya', 'BG' => 'Bulgaristan', 'CZ' => 'Çekya', 'CN' => 'Çin', 'DK' => 'Danimarka', 'FI' => 'Finlandiya', 'FR' => 'Fransa', 'KR' => 'Güney Kore', 'IN' => 'Hindistan', 'NL' => 'Hollanda', 'HK' => 'Hong Kong', 'ES' => 'İspanya', 'IL' => 'İsrail', 'SE' => 'İsveç', 'CH' => 'İsviçre', 'IT' => 'İtalya', 'JP' => 'Japonya', 'LI' => 'Lihtenştayn', 'LU' => 'Lüksemburg', 'HU' => 'Macaristan', 'MX' => 'Meksika', 'PL' => 'Polonya', 'PT' => 'Portekiz', 'RO' => 'Romanya', 'RU' => 'Rusya', 'RS' => 'Sırbistan', 'SK' => 'Slovakya', 'SI' => 'Slovenya', 'TW' => 'Tayvan', 'TH' => 'Tayland', 'UA' => 'Ukrayna', 'VN' => 'Vietnam'];
// Bu kategoriler ağır sayılır: ücretsiz kargo kuralına girmez. Listede kargo sütunu bunu ürün bazında değiştirir.
const AGIR = ['baglama', 'cnc-tezgah', 'universal'];
const KOSUL_TARIH = '30.12.2026'; // kullanım koşulları değişince güncelleyin
const MESAJ_SURE = 365 * 86400; // alıcı mesajı bu süreden sonra silinir; KVKK metni bununla aynı olmalı
const ILAN_DURUM = ['bekliyor' => 'Onay bekliyor', 'yayinda' => 'Yayında', 'ret' => 'Düzeltme istendi', 'pasif' => 'Durduruldu', 'satildi' => 'Satıldı'];
const TALEP_SURE = 60 * 86400; // "Arıyorum" talebi 60 gün yayında kalır
const MAX_FOTO = 6;
// Siteyi işletenin kendi hizmetleri. İstek yalnız yöneticiye gider, hiçbir zaman yayımlanmaz.
const HIZMETLER = ['bileme' => 'Bileme', 'ozel' => 'Özel takım'];
// Alıcı sayfaları bu dillerde de açılır: /en, /fr, /ar. Satıcı ve yönetim ekranları Türkçedir.
const DILLER = ['tr' => 'Türkçe', 'en' => 'English', 'fr' => 'Français', 'ar' => 'العربية'];

function dil(?string $yeni = null): string
{
    static $d = 'tr';
    return $yeni ? $d = $yeni : $d;
}
/** Metni seçili dile çevirir; karşılığı yoksa Türkçesi kalır. */
function t(string $s, mixed ...$a): string
{
    static $m = [];
    $d = dil();
    $m[$d] ??= $d === 'tr' ? [] : require __DIR__ . "/dil/$d.php";
    $s = $m[$d][$s] ?? $s;
    return $a ? vsprintf($s, $a) : $s;
}
function u(string $yol, ?string $d = null): string
{
    $d ??= dil();
    return $d === 'tr' ? $yol : "/$d" . ($yol === '/' ? '' : $yol);
}
function baslik(array $i): string { return dil() !== 'tr' && $i['baslik_en'] !== '' ? $i['baslik_en'] : $i['baslik']; }
/** Arama metni. Stok kodu ve kaynak bilerek yoktur; tedarikçi buradan anlaşılmasın. */
function ara_metni(array $i): string
{
    $c = $i['cap'] !== null ? cap_yaz($i['cap']) : '';
    return sade("$i[baslik] $i[marka] $i[kod] " . KATEGORILER[$i['kategori']] . " $i[aciklama] $i[baslik_en]" . kategori_dilleri($i['kategori']) . ($c !== '' ? " $c mm " . str_replace(',', '.', $c) . " mm {$c}mm" : ''));
}
/** Yabancı alıcı kendi dilindeki kategori adıyla da arayabilsin. */
function kategori_dilleri(string $k): string
{
    $s = '';
    foreach (['en', 'fr', 'ar'] as $d) $s .= ' ' . (require __DIR__ . "/dil/$d.php")[KATEGORILER[$k]];
    return $s;
}

function ayar(string $k): mixed
{
    static $c = null;
    if ($c === null) {
        $dosya = getenv('PAZAR_CONFIG') ?: dirname(__DIR__) . '/config.php';
        if (!is_file($dosya)) {
            http_response_code(503);
            exit('Kurulum eksik: config.sample.php dosyasını config.php olarak kopyalayıp doldurun.');
        }
        $c = require $dosya;
    }
    return $c[$k] ?? null;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO(ayar('db_dsn'), ayar('db_user') ?: null, ayar('db_pass') ?: null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    if ($sqlite) $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000');
    try {
        $pdo->query('SELECT 1 FROM foto LIMIT 1');
    } catch (PDOException) {
        tablolari_kur($pdo, $sqlite);
    }
    return $pdo;
}

function tablolari_kur(PDO $pdo, bool $sqlite): void
{
    $id  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $son = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    foreach ([
        "CREATE TABLE IF NOT EXISTS firma (id $id, unvan VARCHAR(200) NOT NULL, vergi_no VARCHAR(11) NOT NULL UNIQUE,
            yetkili VARCHAR(120) NOT NULL, eposta VARCHAR(190) NOT NULL UNIQUE, telefon VARCHAR(20) NOT NULL,
            sehir VARCHAR(60) NOT NULL, sifre VARCHAR(255) NOT NULL, durum VARCHAR(20) NOT NULL DEFAULT 'bekliyor',
            yonetici INT NOT NULL DEFAULT 0, ev INT NOT NULL DEFAULT 0,
            sifir_kod VARCHAR(64) NULL, sifir_son INT NULL, kayit INT NOT NULL)",
        "CREATE TABLE IF NOT EXISTS ilan (id $id, firma_id INT NOT NULL, baslik VARCHAR(160) NOT NULL, baslik_en VARCHAR(160) NOT NULL DEFAULT '', yil VARCHAR(4) NOT NULL DEFAULT '', kategori VARCHAR(30) NOT NULL,
            durum_urun VARCHAR(20) NOT NULL, marka VARCHAR(80) NOT NULL DEFAULT '', kod VARCHAR(80) NOT NULL DEFAULT '',
            cap DECIMAL(8,3) NULL, adet INT NOT NULL, fiyat DECIMAL(14,2) NULL, para VARCHAR(3) NOT NULL DEFAULT 'TRY',
            ihracat INT NOT NULL DEFAULT 0, aciklama TEXT NOT NULL, ara TEXT NOT NULL,
            birim VARCHAR(10) NOT NULL DEFAULT 'toplam', ihr_fiyat DECIMAL(14,2) NULL, ihr_para VARCHAR(3) NOT NULL DEFAULT 'USD', temin INT NOT NULL DEFAULT 0, kaynak VARCHAR(40) NOT NULL DEFAULT '', stok_kod VARCHAR(80) NOT NULL DEFAULT '',
            durum VARCHAR(20) NOT NULL DEFAULT 'bekliyor', ret_neden VARCHAR(400) NOT NULL DEFAULT '',
            mense VARCHAR(2) NOT NULL DEFAULT '', sahip VARCHAR(200) NOT NULL DEFAULT '', sahip_vkn VARCHAR(11) NOT NULL DEFAULT '', agir INT NOT NULL DEFAULT 0, fiyat_tarih INT NULL, ilk_yayin INT NULL,
            kayit INT NOT NULL, yayin INT NULL, FOREIGN KEY (firma_id) REFERENCES firma(id))",
        "CREATE TABLE IF NOT EXISTS gecmis (id $id, ilan_id INT NOT NULL, baslik VARCHAR(160) NOT NULL, adet INT NOT NULL, birim VARCHAR(10) NOT NULL, fiyat DECIMAL(14,2) NULL, para VARCHAR(3) NOT NULL,
            durum VARCHAR(20) NOT NULL, kayit INT NOT NULL, FOREIGN KEY (ilan_id) REFERENCES ilan(id))",
        "CREATE TABLE IF NOT EXISTS mesaj (id $id, ilan_id INT NOT NULL, ad VARCHAR(120) NOT NULL, firma VARCHAR(200) NOT NULL DEFAULT '', ulke VARCHAR(60) NOT NULL DEFAULT '',
            iletisim VARCHAR(190) NOT NULL, metin TEXT NOT NULL, okundu INT NOT NULL DEFAULT 0, kayit INT NOT NULL,
            FOREIGN KEY (ilan_id) REFERENCES ilan(id))",
        "CREATE TABLE IF NOT EXISTS sikayet (id $id, ilan_id INT NOT NULL, metin TEXT NOT NULL, kapandi INT NOT NULL DEFAULT 0,
            kayit INT NOT NULL, FOREIGN KEY (ilan_id) REFERENCES ilan(id))",
        "CREATE TABLE IF NOT EXISTS talep (id $id, baslik VARCHAR(160) NOT NULL, kategori VARCHAR(30) NOT NULL, butce VARCHAR(60) NOT NULL DEFAULT '',
            metin TEXT NOT NULL, ad VARCHAR(120) NOT NULL, firma VARCHAR(200) NOT NULL DEFAULT '', ulke VARCHAR(60) NOT NULL DEFAULT '',
            iletisim VARCHAR(190) NOT NULL, kod VARCHAR(64) NOT NULL, durum VARCHAR(20) NOT NULL DEFAULT 'bekliyor', kayit INT NOT NULL,
            hizmet VARCHAR(20) NOT NULL DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS deneme (id $id, anahtar VARCHAR(190) NOT NULL, zaman INT NOT NULL)",
        "CREATE TABLE IF NOT EXISTS foto (id $id, ilan_id INT NOT NULL, dosya VARCHAR(80) NOT NULL,
            FOREIGN KEY (ilan_id) REFERENCES ilan(id))",
    ] as $sql) $pdo->exec($sql . $son);
}

function sorgu(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}
function bir(string $sql, array $p = []): ?array { return sorgu($sql, $p)->fetch() ?: null; }
function hepsi(string $sql, array $p = []): array { return sorgu($sql, $p)->fetchAll(); }
function sayi(string $sql, array $p = []): int { return (int) sorgu($sql, $p)->fetchColumn(); }

function e(mixed $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Türkçe karakterlerden bağımsız arama için sadeleştirir. */
function sade(string $s): string
{
    $s = strtr($s, ['İ'=>'i','I'=>'i','ı'=>'i','Ş'=>'s','ş'=>'s','Ğ'=>'g','ğ'=>'g','Ü'=>'u','ü'=>'u','Ö'=>'o','ö'=>'o','Ç'=>'c','ç'=>'c','Â'=>'a','â'=>'a','Ø'=>' ','ø'=>' ']);
    return trim(preg_replace('/\s+/', ' ', mb_strtolower($s, 'UTF-8')));
}
function kisa_ad(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', sade($s)), '-'); }
function ilan_yolu(array $i): string { return u('/ilan/' . $i['id'] . '-' . kisa_ad(baslik($i))); }

/** "1.250,50", "1250.5" ve "1.250" yazımlarını sayıya çevirir; geçersizse null. */
function sayi_oku(string $s): ?float
{
    $s = str_replace(' ', '', trim($s));
    if (strlen($s) > 20) return null;
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) $s = str_replace(['.', ','], ['', '.'], $s);
    else $s = str_replace(',', '.', $s);
    return preg_match('/^\d+(\.\d+)?$/', $s) ? (float) $s : null;
}
/** Türkçe sayfada KDV dahil yurt içi fiyatı, yabancı dilde ayrıca girilen ihracat fiyatı geçerlidir. */
function vitrin_fiyat(array $i): array
{
    return dil() === 'tr' ? $i : ['fiyat' => $i['ihracat'] ? $i['ihr_fiyat'] : null, 'para' => $i['ihr_para']] + $i;
}
function fiyat_yaz(array $i): string
{
    $i = vitrin_fiyat($i);
    if ($i['fiyat'] === null) return t('Fiyat sorun');
    $f = (float) $i['fiyat'];
    [$o, $b] = ['tr' => [',', '.'], 'fr' => [',', "\u{202F}"]][dil()] ?? ['.', ','];
    return number_format($f, fmod($f, 1.0) == 0.0 ? 0 : 2, $o, $b) . ' ' . PARALAR[$i['para']];
}
function cap_yaz(mixed $c): string { return rtrim(rtrim(number_format((float) $c, 3, $o = in_array(dil(), ['tr', 'fr'], true) ? ',' : '.', ''), '0'), $o); }

function vergi_no_gecerli(string $v): bool
{
    if (preg_match('/^\d{10}$/', $v)) {
        $t = 0;
        for ($i = 0; $i < 9; $i++) {
            $a = ((int) $v[$i] + 9 - $i) % 10;
            if ($a === 0) continue;
            $b = ($a * (2 ** (9 - $i))) % 9;
            $t += $b === 0 ? 9 : $b;
        }
        return (10 - $t % 10) % 10 === (int) $v[9];
    }
    if (preg_match('/^[1-9]\d{10}$/', $v)) { // şahıs firması: TC kimlik no
        $d = array_map('intval', str_split($v));
        $tek = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $cift = $d[1] + $d[3] + $d[5] + $d[7];
        return (($tek * 7 - $cift) % 10 + 10) % 10 === $d[9] && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }
    return false;
}
/** Telefonu 905xxxxxxxxx biçimine getirir; olmuyorsa null. */
function telefon_oku(string $t): ?string
{
    $r = preg_replace('/\D/', '', $t);
    $r = preg_replace('/^(0090|90|0)(?=\d{10}$)/', '', $r);
    return preg_match('/^[2-58]\d{9}$/', $r) ? '90' . $r : null;
}

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(24)); }
function csrf_alan(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }

/** Süre içinde sınır aşıldıysa false döner; her çağrı bir deneme sayılır. */
function sinir(string $anahtar, int $adet, int $saniye): bool
{
    sorgu('DELETE FROM deneme WHERE zaman < ?', [time() - 86400]);
    if (sayi('SELECT COUNT(*) FROM deneme WHERE anahtar = ? AND zaman > ?', [$anahtar, time() - $saniye]) >= $adet) return false;
    sorgu('INSERT INTO deneme (anahtar, zaman) VALUES (?, ?)', [$anahtar, time()]);
    return true;
}
function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '-'; }
/** Hız sınırı anahtarı: IPv6'da bir bağlantının bütün /64 aralığı tek ziyaretçi sayılır. */
function ip_anahtar(): string
{
    $a = @inet_pton(ip());
    return $a !== false && strlen($a) === 16 && !str_starts_with($a, str_repeat("\0", 10)) ? bin2hex(substr($a, 0, 8)) : ip();
}

function eposta(string $kime, string $konu, string $metin): void
{
    if (!$kime) return;
    $metin .= "\n\n" . ayar('site_adi') . "\n" . ayar('site_url');
    if ($log = ayar('eposta_log')) {
        file_put_contents($log, "KIME: $kime\nKONU: $konu\n$metin\n-----\n", FILE_APPEND);
        return;
    }
    $g = ayar('eposta_gonderen');
    $ad = mb_encode_mimeheader(ayar('site_adi'), 'UTF-8');
    if (!@mail($kime, mb_encode_mimeheader($konu, 'UTF-8'), $metin, "From: $ad <$g>\r\nContent-Type: text/plain; charset=UTF-8")) {
        error_log("E-posta gönderilemedi: $konu");
    }
}

function ben(): ?array
{
    static $f = false;
    if ($f === false) $f = isset($_SESSION['firma']) ? bir("SELECT * FROM firma WHERE id = ? AND durum <> 'engelli'", [$_SESSION['firma']]) : null;
    // Şifre değişince eski oturumlar kapanır.
    if ($f && !hash_equals(hash('sha256', $f['sifre']), (string) ($_SESSION['ozet'] ?? ''))) { unset($_SESSION['firma'], $_SESSION['ozet']); $f = null; }
    return $f;
}
function oturum_ac(int $id): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf'], $_SESSION['aktar']);
    $_SESSION['firma'] = $id;
    $_SESSION['ozet'] = hash('sha256', (string) bir('SELECT sifre FROM firma WHERE id = ?', [$id])['sifre']);
}
/** Kapanan veya süresi dolan talepte kişisel bilgi bırakmaz. */
/** İlanın değişen hâlini geçmişe yazar; ilk yayın ve fiyat tarihini korur. İlanı değiştiren her işlemden sonra çağrılır. */
function gecmis_yaz(int $id): void
{
    $i = bir('SELECT * FROM ilan WHERE id = ?', [$id]);
    $son = bir('SELECT * FROM gecmis WHERE ilan_id = ? ORDER BY id DESC LIMIT 1', [$id]);
    $iz = fn(array $x, array $k) => array_map(fn($a) => $a === 'fiyat' && $x[$a] !== null ? number_format((float) $x[$a], 2, '.', '') : (string) $x[$a], $k);
    if (!$son || $iz($i, ['fiyat', 'birim']) !== $iz($son, ['fiyat', 'birim'])) sorgu('UPDATE ilan SET fiyat_tarih = ? WHERE id = ?', [time(), $id]);
    if ($i['durum'] === 'yayinda' && !$i['ilk_yayin']) sorgu('UPDATE ilan SET ilk_yayin = ? WHERE id = ?', [time(), $id]);
    $k = ['baslik', 'adet', 'birim', 'fiyat', 'para', 'durum'];
    if (!$son || $iz($i, $k) !== $iz($son, $k)) sorgu('INSERT INTO gecmis (ilan_id, baslik, adet, birim, fiyat, para, durum, kayit) VALUES (?,?,?,?,?,?,?,?)', [$id, ...array_map(fn($a) => $i[$a], $k), time()]);
}
/** Saklama süresi dolan kişisel verileri siler. Gece yedeği ve yönetim sayfası çağırır. */
function temizle(): void
{
    talep_kapat();
    sorgu('DELETE FROM deneme WHERE zaman < ?', [time() - 86400]);
    sorgu('DELETE FROM mesaj WHERE kayit < ?', [time() - MESAJ_SURE]);
    sorgu('DELETE FROM sikayet WHERE kapandi = 1 AND kayit < ?', [time() - MESAJ_SURE]);
}
/** Bir ay içinde yayında kalan ilanlar: GİB ilan bildirimi (VUK 538/595) için çalışma listesi. */
function aylik_ilanlar(string $ay): array
{
    $b = strtotime("$ay-01 00:00:00"); $s = strtotime('+1 month', $b); $liste = [];
    foreach (hepsi('SELECT i.id, i.kategori, i.durum_urun, i.sahip, i.sahip_vkn, i.ilk_yayin, f.unvan, f.yetkili, f.vergi_no, f.ev FROM ilan i JOIN firma f ON f.id = i.firma_id WHERE i.ilk_yayin < ? ORDER BY i.id', [$s]) as $i) {
        $g = hepsi('SELECT * FROM gecmis WHERE ilan_id = ? AND kayit < ? ORDER BY id', [$i['id'], $s]);
        $son = null; $acik = false;
        foreach ($g as $x) { // ay başındaki durum, sonra ay içindeki değişiklikler
            if ($x['kayit'] < $b) $acik = $x['durum'] === 'yayinda'; elseif ($x['durum'] === 'yayinda') $acik = true;
            $son = $x;
        }
        if ($acik) $liste[] = $i + ['baslik' => $son['baslik'], 'adet' => $son['adet'], 'birim' => $son['birim'], 'fiyat' => $son['fiyat'], 'para' => $son['para'], 'durum' => $son['durum']];
    }
    return $liste;
}
function talep_kapat(?int $id = null): void
{
    $b = "UPDATE talep SET durum = 'kapali', ad = '', firma = '', iletisim = '', metin = '' WHERE ";
    $id ? sorgu($b . 'id = ?', [$id]) : sorgu($b . "durum <> 'kapali' AND kayit < ?", [time() - TALEP_SURE]);
}
function git(string $yol, string $mesaj = ''): never
{
    if ($mesaj) $_SESSION['bildirim'] = $mesaj;
    header('Location: ' . $yol, true, 303);
    exit;
}
function giris_sart(): array { return ben() ?? git('/giris', 'Devam etmek için giriş yapın.'); }
function satici_sart(): array
{
    $f = giris_sart();
    if ($f['durum'] !== 'onayli') git('/panel', 'Firmanız onaylandıktan sonra ilan verebilirsiniz.');
    return $f;
}
function yonetici_sart(): array
{
    $f = giris_sart();
    if (!$f['yonetici']) hata(404);
    return $f;
}

/** Yüklenen fotoğrafları yeniden JPEG olarak kaydeder; konum bilgisi ve gizli içerik böylece silinir. */
function foto_kaydet(int $ilan, array $dosyalar): array
{
    $hatalar = [];
    $var = sayi('SELECT COUNT(*) FROM foto WHERE ilan_id = ?', [$ilan]);
    foreach ((array) ($dosyalar['tmp_name'] ?? []) as $n => $tmp) {
        $kod = $dosyalar['error'][$n];
        if ($kod === UPLOAD_ERR_NO_FILE) continue;
        $ad = $dosyalar['name'][$n];
        if ($var >= MAX_FOTO) { $hatalar[] = 'En fazla ' . MAX_FOTO . ' fotoğraf eklenebilir; fazlası alınmadı.'; break; }
        $b = $kod === UPLOAD_ERR_OK && is_uploaded_file($tmp) && filesize($tmp) <= 10_000_000 ? @getimagesize($tmp) : false;
        $ac = $b ? [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$b[2]] ?? null : null;
        if (!$ac || $b[0] * $b[1] > 24_000_000 || !($kaynak = @$ac($tmp))) {
            $hatalar[] = "$ad yüklenemedi. JPG, PNG veya WebP olmalı; 10 MB'ı ve 24 megapikseli geçmemeli.";
            continue;
        }
        if ($b[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $aci = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($tmp)['Orientation'] ?? 0] ?? 0;
            if ($aci) $kaynak = imagerotate($kaynak, $aci, 0);
        }
        $g = imagesx($kaynak); $y = imagesy($kaynak);
        $o = min(1, 1400 / max($g, $y));
        $yg = max(1, (int) round($g * $o)); $yy = max(1, (int) round($y * $o));
        $hedef = imagecreatetruecolor($yg, $yy);
        imagefill($hedef, 0, 0, imagecolorallocate($hedef, 255, 255, 255));
        imagecopyresampled($hedef, $kaynak, 0, 0, 0, 0, $yg, $yy, $g, $y);
        $dosya = bin2hex(random_bytes(12)) . '.jpg';
        if (!imagejpeg($hedef, dirname(__DIR__) . '/public/uploads/' . $dosya, 82)) { $hatalar[] = "$ad kaydedilemedi."; continue; }
        // Liste sayfaları hafif kalsın diye küçük kopya
        $ko = min(1, 480 / max($yg, $yy));
        imagejpeg(imagescale($hedef, max(1, (int) round($yg * $ko)), max(1, (int) round($yy * $ko))), dirname(__DIR__) . '/public/uploads/k-' . $dosya, 78);
        sorgu('INSERT INTO foto (ilan_id, dosya) VALUES (?, ?)', [$ilan, $dosya]);
        $var++;
    }
    return $hatalar;
}
