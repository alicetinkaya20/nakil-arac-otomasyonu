<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Istanbul');
define('ROOT', dirname(__DIR__));
$CFG = is_file(ROOT . '/config/config.php') ? require ROOT . '/config/config.php' : require ROOT . '/config/config.example.php';
define('BASE', rtrim($CFG['base'] ?? '/ddh', '/'));
require __DIR__ . '/nobet_tanim.php';
require __DIR__ . '/whatsapp.php';
require __DIR__ . '/nobet_saat.php';
require __DIR__ . '/degisim.php';

function cfg(string $k, $d = null) { global $CFG; return $CFG[$k] ?? $d; }

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $file = ROOT . '/storage/ddh.sqlite';
        $yeni = !is_file($file);
        $pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=4000;');
        if ($yeni) { $pdo->exec(file_get_contents(ROOT . '/sql/schema.sql')); require ROOT . '/sql/seed.php'; seed($pdo); }
        guncelle_sema($pdo);
    }
    return $pdo;
}
/** Sıralı şema güncellemeleri (PRAGMA user_version) */
function guncelle_sema(PDO $db): void {
    $v = (int)$db->query('PRAGMA user_version')->fetchColumn();
    if ($v < 1) {
        $db->exec("CREATE TABLE IF NOT EXISTS izin (id INTEGER PRIMARY KEY, kisa TEXT NOT NULL, bas TEXT NOT NULL, bit TEXT NOT NULL, aciklama TEXT);
            CREATE TABLE IF NOT EXISTS tatil (tarih TEXT PRIMARY KEY, ad TEXT);
            CREATE TABLE IF NOT EXISTS ayar (anahtar TEXT PRIMARY KEY, deger TEXT);");
        if (!$db->query('SELECT COUNT(*) FROM izin')->fetchColumn()) {
            $db->exec("INSERT INTO izin(kisa,bas,bit,aciklama) VALUES('E.ŞAHİN','2026-11-16','2026-11-22','Yıllık izin'),('H.DOĞAN','2026-12-12','2026-12-20','Yıllık izin')");
        }
        $t = $db->prepare('INSERT OR IGNORE INTO tatil(tarih,ad) VALUES(?,?)');
        foreach (['2027-01-01' => 'Yılbaşı', '2027-04-23' => 'Ulusal Egemenlik ve Çocuk Bayramı', '2027-05-01' => 'Emek ve Dayanışma Günü',
                  '2027-05-19' => 'Gençlik ve Spor Bayramı', '2027-07-15' => 'Demokrasi ve Milli Birlik Günü', '2027-08-30' => 'Zafer Bayramı',
                  '2027-10-29' => 'Cumhuriyet Bayramı'] as $d => $ad) $t->execute([$d, $ad]);
        // İzin notları ve saat tablosu artık otomatik; elle girilen özet kaldırıldı
        $db->exec("UPDATE nobet_meta SET ozet=NULL, notlar='NOT: NÖBET ÇİZELGESİ BİRİMLER ARASI, YILLIK VE RAPOR İZİNLERİNE GÖRE DEĞİŞİKLİK GÖSTEREBİLİR.' WHERE donem='2026-11' AND sayfa='ambulans'");
        $db->exec('PRAGMA user_version=1');
    }
    if ($v < 2) {
        // Mesai usulü (Başşoför), evde sağlık ABC 104 ve Mesai artık ambulans çizelgesinden gelir
        $db->exec("ALTER TABLE personel ADD COLUMN mesai_usulu INTEGER NOT NULL DEFAULT 0");
        $db->exec("UPDATE personel SET mesai_usulu=1 WHERE kisa='A.YILMAZ'");
        $db->exec("DELETE FROM nobet_hucre WHERE sayfa='evde' AND sutun IN (0,3)");
        $db->exec("DELETE FROM ayar WHERE anahtar='ara_dus'");
        $db->exec('PRAGMA user_version=2');
    }
    if ($v < 3) {
        // Çalışma türü: isci (TİS, 7,5 saat, Pzt–Cmt), mesai (mesai usulü), memur (657 DMK: haftada 40 saat, günde 8, hafta sonu tatil)
        $db->exec("ALTER TABLE personel ADD COLUMN calisma_turu TEXT NOT NULL DEFAULT 'isci'");
        $db->exec("UPDATE personel SET calisma_turu='mesai' WHERE mesai_usulu=1");
        $db->exec("UPDATE personel SET calisma_turu='memur' WHERE kisa IN ('S.KURT','T.KOÇ')");
        $db->exec("UPDATE personel SET ad_soyad='Selim Kurt' WHERE kisa='S.KURT'");
        $db->exec('PRAGMA user_version=3');
    }
    if ($v < 4) {
        $db->exec("ALTER TABLE personel ADD COLUMN telefon TEXT");
        $db->exec('PRAGMA user_version=4');
    }
    if ($v < 5) {
        // Sürücü grubu: ambulans (Ambulans Sürücüsü) | surucu (ambulans kullanamaz: sadece ABC 105, ilçe, Mesai)
        $db->exec("ALTER TABLE personel ADD COLUMN grup TEXT NOT NULL DEFAULT 'ambulans'");
        $db->exec("UPDATE personel SET grup='surucu' WHERE kisa='E.YILDIZ'");
        $db->exec("UPDATE kullanici SET unvan='Ambulans Sürücüsü' WHERE rol='uye' AND (unvan IS NULL OR unvan='' OR unvan='Sürücü')");
        $db->exec('PRAGMA user_version=5');
    }
    if ($v < 6) {
        $db->exec("UPDATE personel SET calisma_turu='memur_mesai' WHERE kisa='S.KURT'");
        $db->exec('PRAGMA user_version=6');
    }
    if ($v < 7) {
        // Periyodik bakım tarihi kaldırıldı; bakıma girdiği KM (son_km) ve tekrar bakıma gideceği KM (hedef_km)
        $db->exec("ALTER TABLE belge ADD COLUMN son_km INTEGER");
        $db->exec("UPDATE belge SET son_tarih=NULL WHERE tur='bakim'");
        $db->exec('PRAGMA user_version=7');
    }
    if ($v < 8) {
        // Kullanıcı adları isim+soyisim (bkz. kadi()), eski kullanıcı adları yeni biçime taşınır
        foreach (['ahmet' => 'ahmetyilmaz', 'mehmet' => 'mehmetdemir', 'can' => 'cankaya', 'hakan' => 'hakandogan'] as $eski => $yeni) $db->prepare('UPDATE kullanici SET kullanici_adi=? WHERE kullanici_adi=?')->execute([$yeni, $eski]);
        $db->exec("UPDATE kullanici SET ad_soyad='Mehmet Demir' WHERE kullanici_adi='mehmetdemir'");
        $db->exec("UPDATE personel SET ad_soyad='Mehmet Demir' WHERE kisa='M.DEMİR'");
        $db->exec('PRAGMA user_version=8');
    }
    if ($v < 9) {
        // Nöbet değişim istekleri: talep eden → karşı taraf kabul → başşoför onay/ret → listeye işlenir
        $db->exec("CREATE TABLE IF NOT EXISTS nobet_degisim (
            id INTEGER PRIMARY KEY, talep_eden_id INTEGER NOT NULL, karsi_id INTEGER NOT NULL,
            talep_kisa TEXT NOT NULL, karsi_kisa TEXT NOT NULL,
            sayfa TEXT NOT NULL, tarih TEXT NOT NULL, sutun INTEGER NOT NULL,
            k_sayfa TEXT, k_tarih TEXT, k_sutun INTEGER,
            mazeret TEXT NOT NULL, durum TEXT NOT NULL DEFAULT 'karsi_bekliyor',
            karsi_zaman TEXT, karar_veren_id INTEGER, karar_zaman TEXT, karar_not TEXT, olusturma TEXT NOT NULL)");
        $db->exec('PRAGMA user_version=9');
    }
    if ($v < 10) {
        // Eksik KM kaydı: 1 = tamamlanmadı, 2 = sonradan tamamlandı
        $db->exec("ALTER TABLE gorev ADD COLUMN eksik INTEGER NOT NULL DEFAULT 0");
        $db->exec('PRAGMA user_version=10');
    }
    if ($v < 11) {
        // Mevcut arızalarda servise_giris boşsa arızanın açıldığı gün otomatik yazılsın
        $db->exec("UPDATE ariza SET servise_giris=substr(olusturma,1,10) WHERE servise_giris IS NULL OR servise_giris=''");
        $db->exec('PRAGMA user_version=11');
    }
    if ($v < 12) {
        $db->exec("UPDATE kullanici SET unvan='Ambulans Sürücüsü' WHERE kullanici_adi IN ('cankaya','can') OR unvan='Site Yöneticisi'");
        $db->exec('PRAGMA user_version=12');
    }
    if ($v < 13) {
        $db->exec("UPDATE nobet_meta SET guncelleyen='Ahmet Yılmaz' WHERE guncelleyen IS NOT NULL AND guncelleyen<>''");
        $db->exec('PRAGMA user_version=13');
    }
    if ($v < 14) {
        // Yrd. Ambulans Sürücüsü (Mehmet Demir) ve Üst Yönetim izleyici rolleri (Hastane Yöneticisi / Başhekim Yardımcısı)
        $db->exec("UPDATE kullanici SET rol='yardimci', unvan='Yrd. Ambulans Sürücüsü' WHERE kullanici_adi IN ('mehmetdemir','mehmet') OR unvan='Yardımcı Başşoför'");
        $db->exec("UPDATE kullanici SET rol='izleyici' WHERE kullanici_adi='yonetici1' OR unvan IN ('Hastane Yöneticisi','Başhekim Yardımcısı')");
        $db->exec('PRAGMA user_version=14');
    }
    if ($v < 15) {
        // Aylık Defter Kapatma arşivi ve log dizini
        $db->exec("CREATE TABLE IF NOT EXISTS defter_kapatma (
            id INTEGER PRIMARY KEY,
            donem TEXT UNIQUE NOT NULL,
            bas TEXT NOT NULL,
            bit TEXT NOT NULL,
            toplam_km INTEGER NOT NULL DEFAULT 0,
            toplam_litre REAL NOT NULL DEFAULT 0,
            toplam_tutar REAL NOT NULL DEFAULT 0,
            arac_sayisi INTEGER NOT NULL DEFAULT 0,
            veri_json TEXT NOT NULL,
            notlar TEXT,
            onaylayan_id INTEGER REFERENCES kullanici(id),
            onaylayan_ad TEXT NOT NULL,
            olusturma TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS ix_log_zaman ON islem_log(id DESC);");
        $db->exec('PRAGMA user_version=15');
    }
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { return q($sql, $p)->fetch(); }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $p = '', array $q = []): string { $q = $p ? ['p' => $p] + $q : $q; return BASE . '/' . ($q ? '?' . http_build_query($q) : ''); }
function git(string $p, array $q = []): never { header('Location: ' . url($p, $q)); exit; }
function tarih(?string $d): string { return $d ? date('d.m.Y', strtotime($d)) : '—'; }
function para($n): string { return number_format((float)$n, 2, ',', '.'); }
function sayi($n): string { return number_format((float)$n, 0, ',', '.'); }
/** Telefon numarasını tel: bağlantısı için +90... biçimine çevirir */
function tel_href(?string $tel): string {
    $t = preg_replace('/[^\d+]/', '', (string)$tel);
    if (preg_match('/^0(\d{10})$/', $t, $m)) return '+90' . $m[1];
    if (preg_match('/^([2-5]\d{9})$/', $t, $m)) return '+90' . $m[1];
    return $t;
}
/** Kullanıcı adı: isim soyisim; büyük/küçük harf, boşluk ve Türkçe karakter (ç ğ ı i ö ş ü) farkı yok → "ugurkutlu" */
function kadi(string $s): string {
    $s = str_replace(['Ç','ç','Ğ','ğ','İ','I','ı','Ö','ö','Ş','ş','Ü','ü','Â','â','Î','î','Û','û'], ['c','c','g','g','i','i','i','o','o','s','s','u','u','a','a','i','i','u','u'], $s);
    return preg_replace('/[^a-z0-9]/', '', strtolower($s));
}
function tr_buyuk(string $s): string { return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $s), 'UTF-8'); }
/** "1.250,50" / "1250.5" / "1250" -> 1250.5 */
function tr_sayi($s): float {
    $s = preg_replace('/[^\d,.]/', '', (string)$s);
    if (str_contains($s, ',')) $s = str_replace(['.', ','], ['', '.'], $s);
    elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) $s = str_replace('.', '', $s);
    return (float)$s;
}
function tc_hash(string $tc): string { return hash_hmac('sha256', $tc, cfg('tc_pepper')); }
function tc_gecerli(string $tc): bool {
    if (!preg_match('/^[1-9]\d{10}$/', $tc)) return false;
    $d = array_map('intval', str_split($tc));
    $t = ($d[0] + $d[2] + $d[4] + $d[6] + $d[8]) * 7 - ($d[1] + $d[3] + $d[5] + $d[7]);
    return (($t % 10 + 10) % 10) === $d[9] && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
}
function logla(string $islem, ?int $uid = null): void {
    q('INSERT INTO islem_log(kullanici_id,islem,zaman) VALUES(?,?,?)', [$uid ?? (ben()['id'] ?? null), $islem, date('Y-m-d H:i:s')]);
}

// ---- oturum ----
session_name('ddhsid');
session_set_cookie_params(['lifetime' => 0, 'path' => BASE . '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
session_start();
function ben(): ?array {
    static $u = false;
    if ($u === false) { $u = !empty($_SESSION['uid']) ? (one('SELECT * FROM kullanici WHERE id=? AND aktif=1', [$_SESSION['uid']]) ?: null) : null; }
    return $u;
}
function admin(): bool { return (ben()['rol'] ?? '') === 'admin'; }
function yardimci(): bool { return (ben()['rol'] ?? '') === 'yardimci'; }
function izleyici(): bool { return (ben()['rol'] ?? '') === 'izleyici'; }

/** Ekranda ve formlarda görünen görev adı: Yrd. Ambulans Sürücüsü sadece yönetim panelinde görünür, dışarıda Ambulans Sürücüsü yazar */
function gorunen_unvan_metin(?string $unvan): string {
    $u = trim((string)$unvan);
    if ($u === '' || in_array($u, ['Yrd. Ambulans Sürücüsü', 'Yardımcı Başşoför', 'Site Yöneticisi'], true)) return 'Ambulans Sürücüsü';
    return $u;
}
function gorunen_unvan(?array $u = null): string {
    $u ??= ben() ?: [];
    return gorunen_unvan_metin($u['unvan'] ?? '');
}

/** Başşoför (A.YILMAZ) izinde mi veya manuel vekâlet açık mı? Aktifleştiğinde tek seferlik bildirim kaydı oluşturur. */
function vekalet_bilgi(): array {
    static $bilgi = null;
    if ($bilgi !== null) return $bilgi;
    $bugun = date('Y-m-d');
    $izin = one("SELECT * FROM izin WHERE kisa='A.YILMAZ' AND bas<=? AND bit>=? ORDER BY bit DESC LIMIT 1", [$bugun, $bugun]) ?: null;
    $manuel = val("SELECT deger FROM ayar WHERE anahtar='vekalet_manuel'") === '1';
    $yrd = vekil_kisi();
    $aktif = (bool)($izin || $manuel);
    $kaynak = $izin ? 'izin' : ($manuel ? 'manuel' : null);
    $anahtar = $izin ? ('vekalet-izin-' . $izin['id']) : ($manuel ? ('vekalet-manuel-' . (val("SELECT deger FROM ayar WHERE anahtar='vekalet_no'") ?: '1')) : null);
    if ($anahtar && $yrd) $anahtar .= '-v' . $yrd['id'];   // vekil değişirse yeni kişiye tekrar bildirim gider
    if ($aktif && $anahtar && $yrd && !val('SELECT 1 FROM ayar WHERE anahtar=?', ['bildirildi_' . $anahtar])) {
        q('INSERT OR REPLACE INTO ayar(anahtar,deger) VALUES(?,?)', ['bildirildi_' . $anahtar, date('Y-m-d H:i:s')]);
        $sureYazi = $izin ? (tarih($izin['bas']) . ' – ' . tarih($izin['bit']) . ' izin süresince') : 'vekâlet süresince';
        wa_gonder("🔔 DDH VEKÂLET BİLDİRİMİ\nSayın Ahmet Yılmaz, $sureYazi senin adına {$yrd['ad_soyad']} yetkili olarak atandı.\nAktif yetkiler: Nöbet, Nöbet Değişim Onayı, Arızalar, Araçlar ve Raporlar.", $anahtar);
        logla("Vekâlet otomatik aktifleşti ({$yrd['ad_soyad']} · $kaynak)");
    }
    return $bilgi = ['aktif' => $aktif, 'kaynak' => $kaynak, 'izin' => $izin, 'yardimci' => $yrd, 'anahtar' => $anahtar];
}
function vekalet_aktif(): bool { return vekalet_bilgi()['aktif']; }

/** Yetki kontrolleri */
/** Vekil olarak seçilebilecek kişiler (Kullanıcılar > Başşoför Vekâlet Yetkisi ve Defter Kapatma ile aynı liste) */
const VEKIL_ADAYLARI = ['Mehmet Demir', 'Ahmet Yılmaz', 'Emre Şahin', 'Can Kaya'];
/** Seçili vekil (ayar: vekil_ad); seçilmemişse Yrd. Ambulans Sürücüsü */
function vekil_kisi(): ?array {
    static $v = false;
    if ($v !== false) return $v;
    $ad = (string)val("SELECT deger FROM ayar WHERE anahtar='vekil_ad'");
    $k = $ad !== '' ? one('SELECT id, ad_soyad, telefon FROM kullanici WHERE ad_soyad=? AND aktif=1 LIMIT 1', [$ad]) : null;
    if (!$k) $k = one("SELECT id, ad_soyad, telefon FROM kullanici WHERE rol='yardimci' AND aktif=1 ORDER BY id LIMIT 1");
    return $v = $k ?: null;
}
/** Giriş yapan kişi şu an aktif vekil mi? */
function ben_vekil(): bool {
    $vk = vekalet_bilgi();
    return $vk['aktif'] && $vk['yardimci'] && (int)$vk['yardimci']['id'] === (int)(ben()['id'] ?? 0);
}

function yetki_nobet(): bool { return admin() || yardimci() || ben_vekil(); }
function yetki_vekalet(): bool { return admin() || ben_vekil(); }
function yetki_rapor(): bool { return admin() || izleyici() || ben_vekil(); }
function yetki_degisim_tumunu_gor(): bool { return yetki_vekalet() || izleyici(); }
function yetki_surucu_islem(): bool { return !izleyici(); }
function yetki_defter(): bool { return admin() || yardimci() || ben_vekil(); }
function yetki_log(): bool { return (ben()['kullanici_adi'] ?? '') === 'cankaya'; }

function giris_gerek(): void { if (!ben()) git('giris'); }
function admin_gerek(): void { giris_gerek(); if (!admin()) { http_response_code(403); exit('Bu sayfa yalnızca yöneticiler içindir.'); } }
function vekalet_gerek(): void { giris_gerek(); if (!yetki_vekalet()) { http_response_code(403); exit('Bu sayfa için yetkiniz bulunmuyor.'); } }
function rapor_gerek(): void { giris_gerek(); if (!yetki_rapor()) { http_response_code(403); exit('Bu sayfa için yetkiniz bulunmuyor.'); } }
function defter_gerek(): void { giris_gerek(); if (!yetki_defter()) { http_response_code(403); exit('Bu sayfa yalnızca Yrd. Ambulans Sürücüsü yetkisindedir.'); } }
function log_gerek(): void { giris_gerek(); if (!yetki_log()) { http_response_code(403); exit('Bu sayfa için yetkiniz bulunmuyor.'); } }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_input(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_kontrol(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!hash_equals(csrf(), (string)$t)) { http_response_code(400); exit('Oturum süresi doldu, sayfayı yenileyin.'); }
}
function flash(?string $m = null, string $tur = 'ok') {
    if ($m !== null) { $_SESSION['flash'] = [$m, $tur]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

// ---- sabitler ----
const SURUM = 'v1.0';
const SURUM_TARIH = '28.11.2026';
const DURUM = ['aktif' => 'AKTİF ÇALIŞIYOR', 'yedekte' => 'PASİF / YEDEKTE', 'arizali' => 'ARIZALI'];
const ARIZA_DURUM = ['acik' => 'Açık', 'serviste' => 'Serviste', 'parca_bekliyor' => 'Parça bekliyor', 'kapandi' => 'Kapandı'];
const BELGE = ['vize' => 'Vize', 'muayene' => 'Muayene', 'trafik' => 'Trafik sigortası', 'kasko' => 'Kasko'];   // bakım tarihle değil KM ile takip edilir (belge.tur='bakim': son_km, hedef_km)
const ROLLER = ['uye' => 'Üye (Sürücü)', 'yardimci' => 'Yrd. Ambulans Sürücüsü (Vekâlet)', 'izleyici' => 'Üst Yönetim (İzleme)', 'admin' => 'Yönetici'];
const GOREVLER = ['Ambulans Sürücüsü', 'Yrd. Ambulans Sürücüsü', 'Sürücü', 'Başşoför', 'Hastane Yöneticisi', 'Başhekim Yardımcısı'];
const ACIL_TEL = '+905000000000';
