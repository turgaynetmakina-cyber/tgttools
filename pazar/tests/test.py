"""Uçtan uca test. Kullanım: python3 tests/test.py [PDO_DSN KULLANICI SIFRE]  (varsayılan: geçici SQLite)"""
import http.cookiejar, json, os, re, subprocess, sys, tempfile, time, urllib.error, urllib.parse, urllib.request
KOK = os.environ.get('PAZAR_KOK') or os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
tmp = tempfile.mkdtemp()
dsn, ku, si = (sys.argv[1:4] + ['', '', ''])[:3]
dsn = dsn or f'sqlite:{tmp}/t.sqlite'
PORT = int(os.environ.get('PAZAR_PORT', 8791)); U = f'http://127.0.0.1:{PORT}'; ANAHTAR = 'kurulum-anahtari-test-123'
open(f'{tmp}/c.php', 'w').write(f"""<?php return ['site_adi'=>'Test Pazarı','slogan'=>'s','site_url'=>'{U}','eposta_gonderen'=>'a@example.com','yonetici_eposta'=>'yon@example.com',
'db_dsn'=>'{dsn}','db_user'=>'{ku}','db_pass'=>'{si}','test_modu'=>true,'kargo_bizden'=>5000,'test_sifresi'=>'gir','kurulum_anahtari'=>'{ANAHTAR}','isletmeci'=>'Deneme İşletmeci Ltd.','eposta_log'=>'{tmp}/posta.txt'];""")
srv = subprocess.Popen(['php', '-d', 'upload_max_filesize=10M', '-d', 'post_max_size=64M', '-S', f'127.0.0.1:{PORT}', '-t', f'{KOK}/public', f'{KOK}/public/index.php'], env={**os.environ, 'PAZAR_CONFIG': f'{tmp}/c.php'}, stderr=open(f'{tmp}/log', 'w'))
gecen = 0; kalan = []
def ok(ad, k):
    global gecen
    if k: gecen += 1
    else: kalan.append(ad); print('KALDI:', ad)
class Kisi:
    def __init__(s, gir=True):
        s.jar = http.cookiejar.CookieJar(); s.o = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(s.jar))
        if gir: s.post('/test', {'sifre': 'gir'}, '/')
    def al(s, yol, veri=None, baslik={}):
        try: r = s.o.open(urllib.request.Request(U + yol, veri, baslik))
        except urllib.error.HTTPError as e: r = e
        s.kod = r.status if hasattr(r, 'status') else r.code; s.url = r.url; s.t = r.read().decode('utf-8', 'replace'); return s.t
    def post(s, yol, v, form=None, foto=None, csrf=None, alan='foto[]'):
        m = re.search(r'name="csrf" value="(\w+)"', s.al(form or yol)); v = {**v, 'csrf': csrf or (m[1] if m else '')}
        if not foto: return s.al(yol, urllib.parse.urlencode(v).encode())
        b = 'SINIR'; g = b''.join(f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{x}\r\n'.encode() for k, x in v.items())
        for ad, i in foto: g += f'--{b}\r\nContent-Disposition: form-data; name="{alan}"; filename="{ad}"\r\nContent-Type: image/jpeg\r\n\r\n'.encode() + i + b'\r\n'
        return s.al(yol, g + f'--{b}--\r\n'.encode(), {'Content-Type': f'multipart/form-data; boundary={b}'})
def vkn(ilk9):
    t = 0
    for i, c in enumerate(ilk9):
        a = (int(c) + 9 - i) % 10
        if a: t += (a * 2 ** (9 - i)) % 9 or 9
    return ilk9 + str((10 - t % 10) % 10)
try:
    for _ in range(50):
        try: urllib.request.urlopen(U + '/saglik'); break
        except Exception: time.sleep(.1)
    z = Kisi(False); z.al('/ilanlar'); ok('test modu siteyi kapatır', 'Test şifresi' in z.t and 'Son ilanlar' not in z.t)
    z.post('/test', {'sifre': 'yanlis'}, '/'); ok('yanlış test şifresi', z.kod == 422)
    z = Kisi(); z.al('/'); ok('ana sayfa', z.kod == 200 and 'Henüz ilan yok' in z.t and 'Deneme İşletmeci' in z.t)
    F = lambda n, **k: {'unvan': f'Firma {n}', 'yetkili': 'Deneme Kişi', 'sehir': 'Bursa', 'vergi_no': vkn(f'12345678{n}'), 'eposta': f'f{n}@example.com', 'telefon': '0532 123 45 6' + str(n), 'sifre': 'uzun-sifre-1', 'kabul': '1', **k}
    y = Kisi(); y.post('/kurulum', F(0, anahtar='yanlis')); ok('yanlış kurulum anahtarı', y.kod == 422)
    y.post('/kurulum', F(0, anahtar=ANAHTAR)); ok('yönetici kurulumu', 'Yönetici hesabı açıldı' in y.t)
    z.al('/kurulum'); ok('kurulum bir kez çalışır', z.kod == 404)
    z.al('/robots.txt'); ok('test modunda arama motoruna kapalı', 'Disallow: /\n' in z.t)
    z.al('/sitemap.xml'); ok('test modunda site haritası yok', z.kod == 404)
    a = Kisi(); a.post('/kayit', F(1, vergi_no='1234567891')); ok('geçersiz vergi no reddedilir', a.kod == 422)
    a.post('/kayit', F(1, sifre='kisa')); ok('kısa şifre reddedilir', a.kod == 422)
    a.post('/kayit', F(1)); ok('firma kaydı', 'Başvurunuz' in a.t)
    a.al('/panel/ilan'); ok('onaysız firma ilan veremez', 'onaylandıktan sonra' in a.t)
    a.al('/yonetim'); ok('satıcı yönetimi göremez', a.kod == 404); a.al('/yonetim/gib?ay=2027-01'); ok('satıcı GİB listesine giremez', a.kod == 404)
    b = Kisi(); b.post('/kayit', F(2, vergi_no=F(1)['vergi_no'])); ok('aynı vergi no reddedilir', b.kod == 422)
    b.post('/kayit', F(2))
    for i in (2, 3): y.post('/yonetim', {'id': i, 'islem': 'firma-onayla'})
    ok('firma onayı', 'onaylandı' in y.t); ok('onay e-postası', 'Firmanız onaylandı' in open(f'{tmp}/posta.txt').read())
    I = {'baslik': 'Ø10 Karbür Freze <script>x</script>', 'kategori': 'kesici-takim', 'durum_urun': 'acik-kutu', 'marka': 'TGT', 'kod': 'EM-10_4', 'cap': '10,5', 'adet': '7', 'fiyat': '1.250,50', 'mense': 'TW', 'aciklama': 'Kutudan 3 adet eksik, hiç kullanılmadı.'}
    a.post('/panel/ilan', {**I, 'adet': '0'}); ok('sıfır adet reddedilir', a.kod == 422)
    jpg = subprocess.run(['php', '-r', '$i=imagecreatetruecolor(2000,1500);imagefill($i,0,0,0x336699);imagejpeg($i);'], capture_output=True).stdout
    a.post('/panel/ilan', I, foto=[('a.jpg', jpg), ('kotu.php', b'<?php echo 1;')]); ok('ilan gönderimi; sahte foto alınmaz', 'onaya gönderildi' in a.t and 'kotu.php yüklenemedi' in a.t)
    z.al('/ilan/1'); ok('onaysız ilan gizli', z.kod == 404)
    y.post('/yonetim', {'id': 1, 'islem': 'ilan-ret', 'neden': 'Etiketi ekleyin'}); a.al('/panel'); ok('düzeltme isteği satıcıya görünür', 'Etiketi ekleyin' in a.t)
    a.post('/panel/ilan/1', I); y.post('/yonetim', {'id': 1, 'islem': 'ilan-onayla'})
    z.al('/ilan/1'); ok('ilan yayında', z.kod == 200 and '1.250,50 TL' in z.t and 'Ø10,5' in z.t); ok('başlık kaçışlanır', '<script>x' not in z.t)
    f = re.search(r'/uploads/(\w+\.jpg)', z.t); r = urllib.request.urlopen(f'{U}/uploads/k-{f[1]}'); ok('küçük fotoğraf', r.status == 200 and len(r.read()) < 60000)
    for s, n in [('KARBÜR freze', 1), ('karbur', 1), ('em-10_4', 1), ('10%4', 0), ('yokboyle', 0)]:
        z.al('/ilanlar?q=' + urllib.parse.quote(s)); ok(f'arama: {s}', f'>{n} ilan<' in z.t)
    for s, n in [('cap_min=10&cap_max=11', 1), ('cap_min=11', 0), ('kategori=insert', 0), ('durum=acik-kutu', 1), ('ihracat=1', 0), ('q[]=x&s=-5', 1)]:
        z.al('/ilanlar?' + s); ok(f'süzgeç: {s}', f'>{n} ilan<' in z.t)
    z.post('/ilan/1', {'islem': 'mesaj', 'ad': 'Alıcı', 'iletisim': 'bozuk', 'metin': 'Merhaba, var mı?'}); ok('bozuk iletişim reddedilir', z.kod == 422)
    z.post('/ilan/1', {'islem': 'mesaj', 'ad': 'Alıcı', 'iletisim': '0532 000 00 00', 'metin': 'Merhaba, var mı?'}); ok('mesaj gönderimi', 'satıcıya iletildi' in z.t)
    for d, s in [('en', 'Cutting tools'), ('fr', 'Outils coupants'), ('ar', 'dir="rtl"')]:
        z.al(f'/{d}/ilanlar'); ok(f'{d}: ihracat kapalı ilan listelenmez', z.kod == 200 and s in z.t and '/ilan/1' not in z.t)
    a.post('/panel/ilan/1', {**I, 'yil': '20x4'}); ok('bozuk üretim yılı reddedilir', a.kod == 422)
    I = {**I, 'ihracat': '1', 'yil': '2014', 'ihr_fiyat': '990,5', 'ihr_para': 'EUR', 'baslik_en': 'Carbide end mill 10.5 mm'}
    a.post('/panel/ilan/1', I); y.post('/yonetim', {'id': 1, 'islem': 'ilan-onayla'})
    for q in ('end mill', 'cutting tools', 'outils coupants', 'أدوات القطع'):
        z.al('/en/ilanlar?q=' + urllib.parse.quote(q)); ok(f'yabancı dilde arama: {q}', '/en/ilan/1-carbide-end-mill' in z.t)
    for d in ('', '/en', '/fr', '/ar'):
        for s in ('', '/ilanlar', '/ilan/1', '/nasil'): z.al((d + s) or '/'); ok(f'sayfa {d}{s}', z.kod == 200)
    z.al('/en/ilan/1'); ok('İngilizce ilan', 'Carbide end mill' in z.t and '990.50 €' in z.t and '1,250.50' not in z.t and 'Export price' in z.t and '2014' in z.t and 'Ø10.5 mm' in z.t)
    z.post('/en/ilan/1', {'islem': 'mesaj', 'ad': 'Buyer', 'iletisim': '+212 600 000 000', 'metin': 'Is it available?'}); ok('yabancı alıcı ülke yazmalı', z.kod == 422 and 'Enter your country' in z.t)
    z.post('/ar/ilan/1', {'islem': 'mesaj', 'ad': 'Buyer', 'ulke': 'Morocco', 'iletisim': '+212 600 000 000', 'metin': 'Is it available?'}); a.al('/panel'); ok('ülke satıcıya görünür', '(Morocco)' in a.t)
    z.al('/ilan/1'); ok('Türkçe vitrinde KDV dahil fiyat', '1.250,50 TL' in z.t and 'KDV dahil' in z.t and '990' not in z.t); ok('üretim yeri, adet fiyatı ve fiyat tarihi', 'Tayvan' in z.t and 'Adedi yaklaşık 178,64 TL' in z.t and time.strftime('%d.%m.%Y') + ' tarihinden' in z.t); z.al('/en/ilan/1'); ok('üretim yeri çevrilir', 'Taiwan' in z.t and 'Country of origin' in z.t)
    a.post('/panel/ilan/1', {**I, 'mense': ''}); ok('üretim yeri zorunlu', a.kod == 422)
    a.post('/panel/ilan/1', {**I, 'sahip': 'Başka Ltd'}); ok('ürün sahibinin vergi numarası istenir', a.kod == 422)
    a.post('/panel/ilan/1', {**I, 'ihr_fiyat': ''}); z.al('/en/ilan/1'); ok('ihracat fiyatı yoksa yurt içi fiyat sızmaz', 'Ask for price' in z.t and '1,250.50' not in z.t); z.al('/en/ilanlar'); ok('listede de sızmaz', 'Ask for price' in z.t and '1,250.50' not in z.t); a.post('/panel/ilan/1', I)
    z.al('/ilanlar?q=10.5+mm'); ok('ölçü iki yazımla bulunur', '>0 ilan<' not in z.t)
    z.al('/ilan/1'); m = re.search(r'<script type="application/ld\+json">(.*?)</script>', z.t); j = json.loads(m[1]); ok('ürün verisi okunur', j['@type'] == 'Product' and j['offers']['priceCurrency'] == 'TRY' and 'itemCondition' not in j['offers'] and 'rel="canonical"' in z.t)
    ok('cep telefonunda WhatsApp düğmesi', 'wa.me/905' in z.t)
    a.post('/panel/ilan/1', I, foto=[('0', jpg)]); z.al('/ilan/1'); ok('adı 0 olan fotoğraf onaya düşer', z.kod == 404); y.post('/yonetim', {'id': 1, 'islem': 'ilan-onayla'})
    z.al('/en/panel'); ok('panel yalnız Türkçe', z.kod == 404)
    b.al('/panel'); ok('mesaj başka firmaya görünmez', 'var mı?' not in b.t); a.al('/panel'); ok('mesaj satıcıya görünür', 'var mı?' in a.t)
    b.al('/panel/ilan/1'); ok('başkasının ilanı düzenlenemez', b.kod == 404)
    b.post('/panel/ilan/1', {'islem': 'satildi'}, '/panel/ilan'); ok('başkasının ilanı satıldı yapılamaz', b.kod == 404)
    a.post('/panel/ilan/1', {'islem': 'pasif'}, csrf='yanlis'); ok('CSRF koruması', a.kod == 403)
    a.post('/panel/ilan/1', {**I, 'fiyat': '1000', 'adet': '5'}); z.al('/ilan/1'); ok('fiyat değişikliği yayında kalır', z.kod == 200 and '1.000 TL' in z.t); ok('başka firmanın ilanında kargo hariç', 'Kargo hariçtir.' in z.t and 'kargo bizden' not in z.t)
    a.post('/panel/ilan/1', {**I, 'aciklama': 'Bambaşka bir ürün açıklaması'}); z.al('/ilan/1'); ok('içerik değişikliği yeniden onaya gider', z.kod == 404)
    a.post('/panel/ilan/1', {'islem': 'yayinda'}); z.al('/ilan/1'); ok('satıcı onayı atlayamaz', z.kod == 404)
    y.post('/yonetim', {'id': 1, 'islem': 'ilan-onayla'}); z.post('/ilan/1', {'islem': 'sikayet', 'metin': 'Ürün sahte olabilir'}); y.al('/yonetim'); ok('ilan bildirimi yönetime düşer', 'Ürün sahte olabilir' in y.t)
    H = {'hizmet': 'bileme', 'metin': 'Ø10 karbür freze, 4 ağız, 20 adet', 'ad': 'Bileten', 'iletisim': '0555 111 22 33'}
    z.al('/hizmet'); ok('hizmet sayfası', z.kod == 200 and 'Teklif iste' in z.t)
    z.post('/hizmet', {**H, 'hizmet': 'x'}); ok('bozuk hizmet isteği reddedilir', z.kod == 422)
    z.post('/hizmet', H); ok('hizmet isteği alınır', 'İsteğiniz alındı' in z.t)
    y.al('/yonetim'); hid = re.search(r'Bileme teklifi.*?name="id" value="(\d+)"', y.t, re.S); ok('yönetici isteği görür', bool(hid) and '0555 111 22 33' in y.t)
    y.post('/yonetim', {'id': hid[1], 'islem': 'talep-onayla'}); z.al('/arananlar'); a.al('/arananlar'); ok('hizmet isteği yayımlanamaz', '20 adet' not in z.t and '20 adet' not in a.t)
    y.post('/yonetim', {'id': hid[1], 'islem': 'talep-kaldir'}); y.al('/yonetim'); ok('hizmet isteği kapanınca silinir', '0555 111 22 33' not in y.t)
    z.al('/en/hizmet'); ok('hizmet yalnız Türkçe', z.kod == 404)
    z.al('/ilanlar?q=vakum+tabla'); ok('sonuçsuz arama talebe yönlendirir', '/ariyorum?q=vakum%20tabla' in z.t)
    T = {'baslik': '150 mm mengene <b>', 'kategori': 'baglama', 'butce': '8.000 TL', 'metin': 'Uygun fiyatlı, kullanılmış olabilir', 'ad': 'Arayan Kişi', 'iletisim': '0532 999 88 77'}
    z.post('/ariyorum', {**T, 'kategori': 'x'}); ok('bozuk talep reddedilir', z.kod == 422)
    z.post('/ariyorum', T); kod = re.search(r'/ariyorum/(\w{32})', z.t); ok('talep alınır', bool(kod))
    z.al('/arananlar'); ok('onaysız talep gizli', '150 mm' not in z.t)
    a.post('/yonetim', {'id': 2, 'islem': 'talep-onayla'}, '/panel/ilan'); ok('satıcı talep onaylayamaz', a.kod == 404)
    y.post('/yonetim', {'id': 2, 'islem': 'talep-onayla'}); z.al('/arananlar'); ok('talep yayında, iletişim gizli', '8.000 TL' in z.t and '999 88 77' not in z.t and 'Arayan' not in z.t and '<b>"' not in z.t)
    z.al('/'); ok('ana sayfada iletişim gizli', '150 mm mengene' in z.t and '999 88 77' not in z.t)
    n = Kisi(); n.post('/kayit', F(3)); n.al('/arananlar'); ok('onaysız firma iletişimi göremez', '999 88 77' not in n.t)
    a.al('/arananlar'); ok('onaylı satıcı iletişimi görür', '999 88 77' in a.t)
    z.post('/ar/ariyorum', {**T, 'ulke': 'Morocco'}); ok('Arapça talep', '/ar/ariyorum/' in z.t)
    for s in ('/en/arananlar', '/fr/ariyorum', '/ar/arananlar'): z.al(s); ok(s, z.kod == 200)
    z.post('/ariyorum/' + kod[1], {}); a.al('/arananlar'); ok('talep sahibi kaldırabilir', '999 88 77' not in a.t); z.al('/ariyorum/' + kod[1]); ok('kaldırma bağlantısı bir kez çalışır', z.kod == 404)
    a.post('/panel/ilan/1', {'islem': 'satildi'}); z.al('/ilan/1'); ok('satılan ilan kalkar', z.kod == 404)
    a.post('/panel/ilan/1', {'islem': 'yayinda'}); z.al('/ilan/1'); ok('tekrar yayına alınır', z.kod == 200)
    a.al('/panel'); once = a.url
    c = Kisi(); c.post('/sifre', {'eposta': 'f1@example.com'}); kod = re.findall(r'/sifre/(\w+)', open(f'{tmp}/posta.txt').read())[-1]
    c.post('/sifre/' + kod, {'sifre': 'yepyeni-sifre-2'}); c.al('/sifre/' + kod); ok('şifre bağlantısı bir kez geçerli', 'süresi dolmuş' in c.t)
    a.al('/panel'); ok('şifre değişince eski oturum kapanır', once.endswith('/panel') and a.url.endswith('/giris'))
    c.post('/giris', {'eposta': 'f1@example.com', 'sifre': 'uzun-sifre-1'}); ok('eski şifre geçmez', c.kod == 422)
    c.post('/giris', {'eposta': 'F1@example.com', 'sifre': 'yepyeni-sifre-2'}); ok('yeni şifreyle giriş', c.url.endswith('/panel'))
    y.post('/yonetim', {'id': 2, 'islem': 'firma-engelle'}); z.al('/ilan/1'); ok('engelli firmanın ilanı kalkar', z.kod == 404); c.al('/panel'); ok('engelli firma oturumu düşer', c.url.endswith('/giris'))
    # Toplu ürün yükleme
    A = '/yonetim/aktar'; B = 'stok_kodu;baslik;kategori;durum;cap;adet;fiyat;para;birim;temin_gun;ihracat;aciklama;baslik_en\n'
    S1 = 'K-1;Ø12 karbür freze stok;kesici-takim;sifir;12;25;1.250,50;TL;adet;0;evet;Kapalı kutu, stoktan teslim;Carbide end mill 12\n'; S2 = 'K-2;Hassas mengene 150 mm;baglama;sifir;;5;210;TRY;adet;10;;Siparişle tedarik edilir;\n'
    yuk = lambda m, k='stok', **e: y.post(A, {'kaynak': k, 'islem': 'kontrol', **e}, foto=[('l.csv', m if isinstance(m, bytes) else m.encode())], alan='liste')
    b.al(A); ok('satıcı toplu yükleme göremez', b.kod == 404)
    yuk(B + 'K-1;kısa;yok;sifir;;0;x;GBP;adet;0;;az;\n'); ok('hatalı liste reddedilir', y.kod == 422 and 'Satır 2 (K-1)' in y.t and 'kategori geçersiz' in y.t)
    yuk(B.replace('aciklama', 'alis_fiyati;aciklama') + S1); ok('alış fiyatı sütunu reddedilir', y.kod == 422 and 'alis_fiyati' in y.t)
    yuk(B + S1.replace(';TL;', ';USD;')); ok('dövizli yurt içi fiyat reddedilir', y.kod == 422 and 'para TL olmalı' in y.t)
    yuk(B.replace('aciklama', 'uretim_yeri;aciklama') + S1.replace('evet;', 'evet;Atlantis;')); ok('bilinmeyen üretim yeri reddedilir', 'uretim_yeri tanınmadı' in y.t)
    yuk(B.replace('aciklama', 'kargo;aciklama') + S1.replace('evet;', 'evet;bedava;')); ok('geçersiz kargo değeri reddedilir', 'kargo boş, ayri' in y.t)
    yuk(B + S1 + S1); ok('yinelenen stok kodu reddedilir', 'iki kez' in y.t)
    yuk(('\ufeff' + B + S1 + S2)); z.al('/ilanlar?q=stok'); ok('kontrol adımı yayınlamaz', '<b>2</b> yeni ilan' in y.t and 'K-1' in y.t and 'freze stok' not in z.t)
    y.post(A, {'islem': 'yayinla'}); ok('liste yayınlanır', '2 yeni ilan yayında' in y.t)
    z.al('/ilanlar?q=freze+stok'); ok('stok ürünü adet fiyatıyla görünür', '1.250,50 TL <small>/ adet' in z.t and 'Siparişle' not in z.t)
    z.al('/ilanlar?q=hassas+mengene'); ok('tedarik ürününde süre yazar', 'Siparişle, yaklaşık 10 iş günü' in z.t); no = re.search(r'/ilan/(\d+)', z.t)[1]
    z.al('/ilan/' + no); ok('kaynak adı sitede görünmez', z.kod == 200 and 'kaynak' not in z.t)
    ok('ağır üründe kargo ayrı', 'Ağır ürün: kargo hariçtir' in z.t and 'siparişte Türkiye içi' not in z.t); z.al('/ilanlar?q=freze+stok'); z.al(re.search(r'/ilan/\d+', z.t)[0]); ok('kendi ilanında kargo kuralı', '5.000 TL ve üzeri siparişte' in z.t);
    y.post(A, {'islem': 'foto'}, foto=[('K-2.jpg', jpg), ('K-2_2.jpg', jpg), ('YOK.jpg', jpg)]); z.al('/ilan/' + no); ok('fotoğraf stok koduyla eşleşir', 'YOK.jpg' in y.t and len(re.findall('<img', z.t)) == 2)
    yuk((B + S1.replace('1.250,50', '999')).encode('cp1254', 'replace'), durdur='1'); ok('güncelleme önizlemesi', '<b>1</b> güncelleme, <b>1</b> durdurulacak' in y.t)
    y.post(A, {'islem': 'yayinla'}); z.al('/ilan/' + no); ok('listeden düşen ürün durur', z.kod == 404); z.al('/ilanlar?q=freze+stok'); ok('fiyat güncellenir', '999 TL' in z.t and '>1 ilan<' in z.t)
    yuk(B + S2, 'tedarikci-1', durdur='1'); y.post(A, {'islem': 'yayinla'}); z.al('/ilanlar?q=freze+stok'); ok('başka kaynağa dokunmaz', '>1 ilan<' in z.t)
    ay = time.strftime('%Y-%m'); y.al('/yonetim/gib?ay=' + ay); ok('GİB listesi', '/ilan/1;' in y.t and F(1)['vergi_no'] in y.t and 'Durduruldu' in y.t)
    y.al('/yonetim/gib?ay=2020-01'); ok('GİB listesi yalnız o ayı içerir', y.t.strip().count('\n') == 0); y.al('/yonetim/gib'); ok('GİB sayfası', 'Listeyi indir' in y.t)
    a.al('/yonetim/gib?ay=' + ay); ok('GİB listesini satıcı göremez', F(1)['vergi_no'] not in a.t and (a.kod == 404 or '/giris' in a.url))
    # Denetim bulguları
    z.al('/ilanlar?q=K-1'); ok('stok kodu aramada çıkmaz', '>0 ilan<' in z.t)
    z.al('/ilanlar?cap_min=' + '9' * 400); ok('aşırı uzun sayı hata vermez', z.kod == 200)
    yuk(B + S1.replace('Carbide end mill 12', '')); ok('ihracatta İngilizce başlık gerekir', y.kod == 422 and 'baslik_en' in y.t)
    z.al('/%09/evil.example/?dil=tr'); ok('boşluklu adres dışarı yönlendirmez', z.url.startswith(U + '/evil')); z.jar.clear('127.0.0.1', '/', 'dil')
    # Ülkeye göre açılış
    def yer(ip, yol='/', ua='Mozilla/5.0', k=None): k = k or z; k.al(yol, baslik={'X-Deneme-Ip': ip, 'User-Agent': ua}); return k.url[len(U):]
    for ad, ip, h in [('Türkiye', '88.255.1.1', '/'), ('Fas', '105.128.0.1', '/fr'), ('Suudi Arabistan', '212.118.128.1', '/ar'), ('ABD', '8.8.8.8', '/en'), ('bilinmeyen', '192.168.1.1', '/')]: ok(f'açılış: {ad}', yer(ip) == h)
    ok('arama botu yönlendirilmez', yer('8.8.8.8', ua='Mozilla/5.0 (compatible; Googlebot/2.1)') == '/')
    k = z; ok('dil seçimi adresi temizler', yer('8.8.8.8', '/?dil=tr', k=k) == '/'); ok('elle seçilen dil hatırlanır', yer('8.8.8.8', k=k) == '/')
    z.jar.clear('127.0.0.1', '/', 'dil'); ok('Türkçe iç sayfa yönlendirilmez, öneri çıkar', yer('105.128.0.1', '/ilanlar', k=k) == '/ilanlar' and 'Voir les prix export' in k.t); yer('88.255.1.1', '/ilanlar', k=k); ok('Türkiye öneri görmez', 'class="serit"' not in k.t)
    ok('oturum açmış kullanıcı yönlendirilmez', yer('8.8.8.8', k=y) == '/')
    k.al('//example.com/?dil=tr'); ok('seçim dış siteye yönlendirmez', k.url.startswith(U))
    for _ in range(9): c.post('/giris', {'eposta': 'f2@example.com', 'sifre': 'x'})
    ok('şifre deneme sınırı', c.kod == 429)
    z.al('/yok'); ok('404 sayfası', z.kod == 404)
    for s in ('nasil', 'kosullar', 'kvkk'): z.al('/' + s); ok(s, z.kod == 200)
    ok('sunucu hatası yok', not re.search(r'Warning|Fatal|Exception|Deprecated', open(f'{tmp}/log').read()))
finally:
    srv.terminate()
if kalan: print(open(f'{tmp}/log').read()[-1500:])
print(f'{gecen} geçti, {len(kalan)} kaldı'); sys.exit(bool(kalan))
