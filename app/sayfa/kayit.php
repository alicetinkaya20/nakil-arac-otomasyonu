<?php
if (ben()) git('durum');
$hata = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ad = trim(preg_replace('/\s+/', ' ', $_POST['ad'] ?? ''));
    $tc = preg_replace('/\D/', '', $_POST['tc'] ?? '');
    $s1 = $_POST['sifre'] ?? ''; $s2 = $_POST['sifre2'] ?? '';
    if (mb_strlen($ad) < 5 || !str_contains($ad, ' ')) $hata = 'Adınızı ve soyadınızı yazın.';
    elseif (!tc_gecerli($tc)) $hata = 'TC Kimlik No geçersiz.';
    elseif (!preg_match('/^\d{6}$/', $s1)) $hata = 'Şifre 6 haneli rakam olmalı.';
    elseif ($s1 !== $s2) $hata = 'Şifreler aynı değil.';
    elseif (val('SELECT 1 FROM kullanici WHERE tc_hash=?', [tc_hash($tc)])) $hata = 'Bu TC ile zaten kayıt var. Giriş yapın.';
    else {
        $kad = val('SELECT 1 FROM kullanici WHERE kullanici_adi=?', [kadi($ad)]) ? null : kadi($ad);
        q('INSERT INTO kullanici(ad_soyad,kullanici_adi,tc_hash,sifre_hash,rol,unvan,sifre_degisti,olusturma) VALUES(?,?,?,?,?,?,1,?)',
            [mb_convert_case($ad, MB_CASE_TITLE, 'UTF-8'), $kad, tc_hash($tc), password_hash($s1, PASSWORD_DEFAULT), 'uye', 'Ambulans Sürücüsü', date('Y-m-d H:i:s')]);
        session_regenerate_id(true);
        $yeniUid = (int)db()->lastInsertId();
        $_SESSION['uid'] = $yeniUid;
        logla('Yeni üye kaydı oluşturdu', $yeniUid);
        flash('Hoş geldiniz! Üyeliğiniz oluşturuldu.');
        git('durum');
    }
}
ust('Üye ol');
?>
<section class="giris-kart">
  <div class="giris-bas">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu">
    <small>DDH NAKİL ŞOFÖR VE ARAÇ OTOMASYONU</small>
    <h1>Üye ol</h1>
    <div class="surum-rozet"><span>BETA SÜRÜM</span><b><?= SURUM ?></b></div>
  </div>
  <?php if ($hata): ?><div class="flash hata"><?= e($hata) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_input() ?>
    <label>Ad Soyad<input name="ad" required autocomplete="name" value="<?= e($_POST['ad'] ?? '') ?>"></label>
    <label>TC Kimlik No<input name="tc" required inputmode="numeric" maxlength="11" pattern="\d{11}" autocomplete="off"></label>
    <p class="bilgi">🔒 TC kimlik numaranız kimseyle paylaşılmayacaktır. Numaranız sistemde açık olarak tutulmaz, şifrelenerek saklanır ve yalnızca giriş için kullanılır.</p>
    <label>Şifre (6 rakam)<input type="password" name="sifre" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"></label>
    <label>Şifre (tekrar)<input type="password" name="sifre2" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"></label>
    <button class="btn">Üye ol</button>
  </form>
  <p class="orta"><a href="<?= url('giris') ?>">Girişe dön</a></p>
</section>
<?php alt();
