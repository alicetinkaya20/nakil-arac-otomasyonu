<?php
require dirname(__DIR__) . '/app/boot.php';
require ROOT . '/app/layout.php';
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$sayfalar = ['giris', 'kayit', 'cikis', 'sifre', 'durum', 'ariza', 'arizalar', 'gorev', 'nobet', 'araclar', 'rapor', 'defter', 'kullanicilar', 'loglar', 'degisim', 'surum', 'foto', 'api'];
$p = $_GET['p'] ?? (ben() ? 'durum' : 'giris');
if (!in_array($p, $sayfalar, true)) { http_response_code(404); $p = 'durum'; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_kontrol();
$u = ben();
if ($u) {
    $ilkEksik = izleyici() ? !$u['sifre_degisti'] : (!$u['sifre_degisti'] || !$u['tc_hash'] || !$u['telefon']);
    if ($ilkEksik && !in_array($p, ['sifre', 'cikis', 'foto', 'api'], true)) git('sifre');
    if (izleyici() && in_array($p, ['ariza', 'gorev'], true)) git('durum');
    // Kendisine atanmış eksik KM kaydı olan sürücü, tamamlayana kadar Görev sayfasına yönlendirilir
    if (!admin() && !izleyici() && !yetki_vekalet() && !in_array($p, ['gorev', 'sifre', 'cikis', 'foto', 'api'], true) && eksik_kayit_sayisi() > 0) git('gorev', ['eksik' => 1]);

    // Sayfa geçiş / tıklama kaydı (tekrarlı yenilemeleri ve arka plan isteklerini yazmaz)
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && !in_array($p, ['api', 'foto', 'giris', 'cikis'], true)) {
        $gizliAdminSayfa = ($u['kullanici_adi'] ?? '') === 'cankaya' && in_array($p, ['kullanicilar', 'loglar', 'defter'], true);
        if (!$gizliAdminSayfa) {
            $sayfaAdlari = [
                'durum' => 'Araç Durum Ekranı', 'ariza' => 'Arıza Bildir', 'gorev' => 'Görev / KM',
                'nobet' => 'Nöbet Listesi', 'degisim' => isset($_GET['form']) ? 'Nöbet Değişim Formu #' . (int)$_GET['form'] : 'Nöbet Değişim',
                'arizalar' => 'Arızalar', 'araclar' => 'Araçlar', 'rapor' => 'Raporlar', 'defter' => 'Defter Kapatma',
                'kullanicilar' => 'Kullanıcılar', 'loglar' => 'Sistem Kayıtları', 'sifre' => 'Profil ve Şifre', 'surum' => 'Sürüm Notları',
            ];
            $hedef = $sayfaAdlari[$p] ?? $p;
            if (($_SESSION['son_sayfa'] ?? '') !== $hedef) {
                $_SESSION['son_sayfa'] = $hedef;
                logla("Sayfaya geçti: $hedef");
            }
        }
    }
}
require ROOT . "/app/sayfa/$p.php";
