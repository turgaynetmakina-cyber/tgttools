<?php
// Ülke dosyasını yeniler: php araclar/ulke-derle.php ipv4-num.csv ipv6.csv
// Kaynak: npm @ip-location-db/geo-whois-asn-country (NRO verisi, CC BY 4.0)
if (PHP_SAPI !== 'cli' || $argc !== 3) exit("Kullanım: php araclar/ulke-derle.php geo-whois-asn-country-ipv4-num.csv geo-whois-asn-country-ipv6.csv\n");
$grup = ['TR' => 1];
foreach (explode(' ', 'MA DZ TN FR MC LU SN CI CM ML BF NE TG BJ GA CG CD GN TD CF DJ KM MG MR RE GP MQ GF NC PF') as $u) $grup[$u] = 3;
foreach (explode(' ', 'SA AE QA KW BH OM YE IQ JO LB SY PS EG LY SD') as $u) $grup[$u] = 4;
$parca = [];
foreach ([[$argv[1], 4], [$argv[2], 8]] as [$dosya, $n]) {
    // Aralıklar iç içe geçebilir: en dar olan geçerlidir, bitince dıştakine dönülür.
    $cik = ''; $son = 0; $say = 0; $yigin = [];
    $ekle = function (string $bas, int $g) use (&$cik, &$son, &$say, $n) {
        if ($say && strcmp(substr($cik, -$n - 1, $n), $bas) === 0) { $cik = substr($cik, 0, -$n - 1); $say--; $son = $say ? ord($cik[-1]) : 0; }
        if ($g !== $son) { $cik .= $bas . chr($g); $son = $g; $say++; }
    };
    $sonraki = function (string $s) use ($n): string { for ($i = $n - 1; $i >= 0; $i--) { $x = (ord($s[$i]) + 1) & 255; $s[$i] = chr($x); if ($x) break; } return $s; };
    $kapat = function (?string $b) use (&$yigin, $ekle, $sonraki) { // $b'den önce biten aralıkları kapat
        while ($yigin && ($b === null || strcmp(end($yigin)[0], $b) < 0)) {
            [$s] = array_pop($yigin);
            while ($yigin && strcmp(end($yigin)[0], $s) <= 0) array_pop($yigin);
            $ekle($sonraki($s), $yigin ? end($yigin)[1] : 0);
        }
    };
    $f = fopen($dosya, 'r');
    while (($r = fgetcsv($f, null, ',', '"', '')) !== false) {
        [$b, $s] = $n === 4 ? [pack('N', (int) $r[0]), pack('N', (int) $r[1])] : [substr(inet_pton($r[0]), 0, 8), substr(inet_pton($r[1]), 0, 8)];
        $kapat($b);
        $yigin[] = [$s, $grup[$r[2]] ?? 2];
        $ekle($b, end($yigin)[1]);
    }
    $kapat(null);
    $parca[] = pack('N', $say) . $cik;
}
file_put_contents(dirname(__DIR__) . '/src/ulke.dat', implode('', $parca));
echo strlen(implode('', $parca)), " bayt\n";
