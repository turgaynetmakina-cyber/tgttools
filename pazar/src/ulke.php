<?php
declare(strict_types=1);
// Bağlanılan ülkeye göre açılış dili. Veri: src/ulke.dat (Number Resource Organization, nro.net, CC BY 4.0).

/** 'tr', 'en', 'fr', 'ar'; bilinmiyorsa '' döner. Sorgu sunucuda yapılır, IP dışarı gönderilmez. */
function ulke_dili(string $ip): string
{
    $a = @inet_pton($ip);
    if ($a === false || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && !str_starts_with($ip, '::ffff:')) return '';
    if (strlen($a) === 16 && str_starts_with($a, str_repeat("\0", 10) . "\xff\xff")) $a = substr($a, 12);
    $f = @fopen(__DIR__ . '/ulke.dat', 'rb');
    if (!$f) return '';
    $say = unpack('N', fread($f, 4))[1]; $n = 4; $bas = 4;
    if (strlen($a) === 16) { $a = substr($a, 0, 8); fseek($f, $bas = 4 + $say * 5); $say = unpack('N', fread($f, 4))[1]; $bas += 4; $n = 8; }
    $alt = 0; $ust = $say - 1; $g = 0;
    while ($alt <= $ust) {
        $o = intdiv($alt + $ust, 2);
        fseek($f, $bas + $o * ($n + 1)); $k = fread($f, $n + 1);
        if (strcmp(substr($k, 0, $n), $a) <= 0) { $g = ord($k[$n]); $alt = $o + 1; } else $ust = $o - 1;
    }
    return ['', 'tr', 'en', 'fr', 'ar'][$g];
}

/** Ziyaretçiye önerilecek yabancı dil. Türkiye, bilinmeyen adres, bot ve elle seçim yapan için ''. */
function ulke_oneri(): string
{
    static $s = null;
    if ($s !== null) return $s;
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (isset(DILLER[$_COOKIE['dil'] ?? '']) || $ua === '' || preg_match('/bot|claude|perplexity|chatgpt|openai|crawl|spider|slurp|google|bing|yandex|facebook|whatsapp|telegram|preview|monitor|curl|wget/i', $ua)) return $s = '';
    $ip = PHP_SAPI === 'cli-server' ? ($_SERVER['HTTP_X_DENEME_IP'] ?? ip()) : ip(); // başlık yalnız geliştirme sunucusunda okunur
    $d = ulke_dili($ip);
    return $s = $d === 'tr' ? '' : $d;
}
