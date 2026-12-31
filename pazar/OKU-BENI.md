# ToolRaf: talaşlı imalat ilan sitesi

Firmalar kaydolur, siz onaylarsınız, ürünlerini kendileri yükler. Alıcı satıcıyı telefon, WhatsApp veya mesaj formuyla bulur. Site ödeme almaz.

## Hosting şartları
- PHP 8.2 veya üzeri; `pdo_mysql`, `gd` (JPEG, PNG, WebP), `mbstring`, `exif`
- MySQL 5.7+ veya MariaDB 10.3+, SSL, günlük yedek
- Yükleme sınırı: `upload_max_filesize` 10M, `post_max_size` 64M

## Kurulum (cPanel)
1. `pazar` klasörünü `public_html` **dışına** yükleyin. Alan adının kök dizinini `pazar/public` yapın.
2. MySQL veritabanı ve kullanıcısı oluşturun.
3. `config.sample.php` dosyasını `config.php` olarak kopyalayın; site adresi, veritabanı, test şifresi ve en az 16 karakterlik kurulum anahtarını girin.
4. `public/uploads` klasörünün yazılabilir olduğunu kontrol edin.
5. `/kurulum` adresinden yönetici hesabını açın. Sayfa, sunucuda eksik ayar varsa üstte yazar; önce onları düzeltin. Tablolar kendiliğinden kurulur. Sonra `config.php` içindeki kurulum anahtarını boşaltın.
6. Kayıt, onay, ilan, fotoğraf, mesaj ve şifre yenileme e-postasını gerçek adreslerle deneyin.

## Toplu ürün yükleme
Yönetim > Toplu ürün yükle. Örnek: `public/assets/urun-sablonu.csv`. Her tedarikçiye ayrı kaynak adı verin; aynı kaynağı yeniden yüklemek fiyat ve adetleri günceller. Kaynak adı ve stok kodu eşleşme içindir. Alış fiyatını dosyaya koymayın.
- kategori: kesici-takim, insert, tutucu, baglama, olcu, toplu, aksesuar, cnc-tezgah, universal
- durum: sifir, acik-kutu, bilenmis, kullanilmis
- uretim_yeri: ürünün yapıldığı ülke, Türkçe (Türkiye, Çin, Tayvan...). Boş bırakılabilir ama ön izlemede uyarı çıkar
- kargo: boş bırakın. Bağlama ve tezgâh kategorileri kendiliğinden ağır sayılır ve ücretsiz kargoya girmez; tek ürünü değiştirmek için `ayri` (ağır) veya `normal` yazın
- fiyat: yurt içi, **TL ve KDV dahil**; döviz kabul edilmez. ihracat_fiyat: KDV'siz, yalnız yabancı dildeki sayfalarda görünür; boşsa "Fiyat sorun" yazar
- temin_gun: 0 stokta, 1 ve üzeri siparişle

## Ülkeye göre açılış
Yurt dışından `/` adresine gelen ziyaretçiye `/fr` (Fas, Cezayir, Tunus, Fransa...), `/ar` (Körfez, Mısır...) veya `/en` açılır. Türkiye, bilinmeyen adresler ve arama motoru botları Türkçe sayfayı görür. Menüden yapılan seçim hatırlanır. Sorgu `src/ulke.dat` ile sunucuda yapılır; dosyayı yılda bir kez `araclar/ulke-derle.php` ile yenileyin. Araya Cloudflare gibi bir vekil sunucu konursa ziyaretçi IP'si için ayar gerekir.

## GİB ilan listesi
Yönetim > GİB ilan listesi, seçilen ayda yayında kalan ilanları satıcı ve vergi bilgisiyle CSV olarak indirir (VUK 538/595). BTRANS'ın kesin sütunları görülmedi; dosya mali müşavir için çalışma listesidir, doğrudan yüklenecek biçim değildir. İlan ve satıcı kayıtlarını veritabanından silmeyin.

## Yedek
cPanel'de Cron Jobs bölümüne her gece için ekleyin: `php /home/KULLANICI/pazar/araclar/yedek.php`
Son 14 yedek `data/yedek` klasöründe kalır. Aynı sunucudaki yedek tek başına yetmez: haftada bir bu klasörü ve `public/uploads` klasörünü bilgisayarınıza indirin. Yedekte kişisel veri vardır, kimseyle paylaşmayın.
Geri yükleme: boş bir veritabanı açın, phpMyAdmin'de İçe Aktar ile son `.sql.gz` dosyasını yükleyin, fotoğrafları `public/uploads` klasörüne koyun.

## Yayına çıkmadan önce
- [ ] Kullanım koşulları ve KVKK metinleri hukukçu kontrolünden geçti
- [ ] BTRANS başvurusu tamamlandı (ilk ilandan önce)
- [ ] Ürünlerde üretim yeri dolu; Türkiye üretimi için yerli üretim logosu kararı verildi
- [ ] ETBİS ve ilan sitesi yükümlülükleri mali müşavire soruldu
- [ ] E-postalar spam klasörüne düşmüyor (SPF ve DKIM tanımlı)
- [ ] Yedekten bir kez geri dönüldü
- [ ] Aksama izleme servisi `/saglik` adresini yokluyor (yanıt: `tamam`)
- [ ] `config.php` içindeki `isletmeci` alanı dolduruldu (unvan, adres, telefon, MERSİS)
- [ ] `test_modu` kapatıldı

## Diller
Alıcı sayfaları `/en`, `/fr` ve `/ar` adreslerinde de açılır; yabancı dilde yalnız "Yurt dışına da satarım" işaretli ilanlar listelenir. Metinler `src/dil/` klasöründedir. Yayından önce Fransızca ve Arapçayı o dili bilen birine okutun.

## Test
`python3 tests/test.py` (SQLite) veya `python3 tests/test.py "mysql:host=...;dbname=..." kullanici sifre`.
MySQL testi **boş** bir veritabanı ister; canlı veritabanında çalıştırmayın.
