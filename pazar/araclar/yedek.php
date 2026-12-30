<?php
// Günlük veritabanı yedeği. cPanel > Cron Jobs: php /home/KULLANICI/pazar/araclar/yedek.php
// Son 14 yedek data/yedek klasöründe kalır. Geri yükleme: phpMyAdmin > boş veritabanı > İçe Aktar.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/lib.php';
if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { fwrite(STDERR, "Bu araç MySQL içindir.\n"); exit(1); }
temizle(); // saklama süresi dolan kişisel veriler
umask(0077);
$k = getenv('PAZAR_YEDEK') ?: dirname(__DIR__) . '/data/yedek';
if (!is_dir($k) && !mkdir($k, 0700, true)) { fwrite(STDERR, "Yedek klasörü açılamadı.\n"); exit(1); }
$ad = "$k/pazar-" . date('Y-m-d-His') . '.sql.gz';
$g = gzopen("$ad.yarim", 'wb6');
$yaz = function (string $s) use ($g): void { if (gzwrite($g, $s) !== strlen($s)) throw new RuntimeException('Yedek yazılamadı; disk dolu olabilir.'); };
db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
db()->beginTransaction(); // bütün tablolar aynı ana ait olsun
$yaz("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
$satir = 0;
foreach (['firma', 'ilan', 'gecmis', 'foto', 'mesaj', 'sikayet', 'talep'] as $t) {
    $yaz(db()->query("SHOW CREATE TABLE $t")->fetch(PDO::FETCH_NUM)[1] . ";\n");
    foreach (db()->query("SELECT * FROM $t") as $r) {
        $yaz("INSERT INTO $t (`" . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : db()->quote((string) $v), $r)) . ");\n");
        $satir++;
    }
}
$yaz("CREATE TABLE IF NOT EXISTS " . substr(db()->query('SHOW CREATE TABLE deneme')->fetch(PDO::FETCH_NUM)[1], 13) . ";\nSET FOREIGN_KEY_CHECKS=1;\n");
db()->commit();
if (!gzclose($g) || !rename("$ad.yarim", $ad)) { fwrite(STDERR, "Yedek tamamlanamadı.\n"); exit(1); }
foreach (array_slice(array_reverse(glob("$k/pazar-*.sql.gz")), 14) as $eski) unlink($eski);
echo "Yedek alındı: $satir kayıt, " . round(filesize($ad) / 1024) . " KB\n";
