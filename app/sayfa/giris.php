<?php
if (ben()) git('durum');
$hata = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    q('DELETE FROM giris_deneme WHERE zaman < ?', [time() - 900]);
    if ((int)val('SELECT COUNT(*) FROM giris_deneme WHERE ip=?', [$ip]) >= 5) {
        $hata = 'Çok fazla hatalı deneme. 15 dakika sonra tekrar deneyin.';
    } else {
        $kim = trim($_POST['kim'] ?? '');
        $u = preg_match('/^\d{11}$/', $kim)
            ? one('SELECT * FROM kullanici WHERE tc_hash=? AND aktif=1', [tc_hash($kim)])
            : one('SELECT * FROM kullanici WHERE kullanici_adi=? AND aktif=1', [kadi($kim)]);
        if ($u && password_verify($_POST['sifre'] ?? '', $u['sifre_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = $u['id'];
            q('UPDATE kullanici SET son_giris=? WHERE id=?', [date('Y-m-d H:i:s'), $u['id']]);
            q('DELETE FROM giris_deneme WHERE ip=?', [$ip]);
            logla('Sisteme giriş yaptı', (int)$u['id']);
            git('durum');
        }
        q('INSERT INTO giris_deneme(ip,zaman) VALUES(?,?)', [$ip, time()]);
        $hata = 'Kullanıcı adı / TC veya şifre hatalı.';
    }
}
ust('Giriş');
?>
<section class="giris-kart">
  <div class="giris-bas">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu">
    <small>T.C. SAĞLIK BAKANLIĞI<br>ÖRNEK DEVLET HASTANESİ</small>
    <h1>DDH NAKİL ŞOFÖR<br>VE ARAÇ OTOMASYONU</h1>
    <div class="surum-rozet"><span>BETA SÜRÜM</span><b><?= SURUM ?></b></div>
  </div>
  <?php if ($hata): ?><div class="flash hata"><?= e($hata) ?></div><?php endif; ?>
  <form method="post" autocomplete="on">
    <?= csrf_input() ?>
    <label>Kullanıcı adı veya TC Kimlik No<input name="kim" required autocapitalize="none" autocomplete="username" value="<?= e($_POST['kim'] ?? '') ?>"></label>
    <label>Şifre<input type="password" name="sifre" required autocomplete="current-password"></label>
    <button class="btn">Giriş yap</button>
  </form>
  <p class="orta">Hesabınız yok mu? <a href="<?= url('kayit') ?>">Üye olun</a></p>
  <div class="beta-not">Sistem şu anda <b>Beta (<?= SURUM ?>)</b> aşamasındadır. Kullanım sırasındaki görüş ve önerilerinizi Başşoförlüğe iletebilirsiniz.</div>
</section>
<?php alt();
