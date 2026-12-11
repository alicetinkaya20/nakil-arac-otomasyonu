<?php
giris_gerek();
$u = ben();
$iz = izleyici();
$ilk = $iz ? !$u['sifre_degisti'] : (!$u['sifre_degisti'] || !$u['tc_hash'] || !$u['telefon']);
$sekme = ($_GET['sekme'] ?? '') === 'sifre' ? 'sifre' : 'profil';
$hata = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? 'ilk';
    $telNorm = function (string $ham): string {
        $t = preg_replace('/\D/', '', $ham);
        if (preg_match('/^0?(5\d{9})$/', $t, $m)) return '+90' . $m[1];
        if (preg_match('/^90(5\d{9})$/', $t, $m)) return '+90' . $m[1];
        return '';
    };

    if (!$ilk && $islem === 'profil') {
        $sekme = 'profil';
        $hamTel = trim($_POST['telefon'] ?? '');
        $tel = $hamTel !== '' ? $telNorm($hamTel) : '';
        if (!$iz && !$tel) $hata = 'Cep telefonunu 05xx xxx xx xx şeklinde yazın.';
        elseif ($hamTel !== '' && !$tel) $hata = 'Cep telefonunu 05xx xxx xx xx şeklinde yazın.';
        else {
            q('UPDATE kullanici SET telefon=? WHERE id=?', [$tel ?: null, $u['id']]);
            if ($tel) q('UPDATE personel SET telefon=? WHERE ad_soyad=? COLLATE NOCASE', [$tel, $u['ad_soyad']]);
            logla('Profil bilgileri güncellendi');
            flash('Profil bilgileriniz kaydedildi.');
            git('sifre', ['sekme' => 'profil']);
        }
    } elseif (!$ilk && $islem === 'sifre_degistir') {
        $sekme = 'sifre';
        $yeni = $_POST['yeni'] ?? '';
        if (!password_verify($_POST['eski'] ?? '', $u['sifre_hash'])) $hata = 'Mevcut şifre yanlış.';
        elseif (!preg_match('/^\d{6}$/', $yeni)) $hata = 'Yeni şifre 6 haneli rakam olmalı.';
        elseif ($yeni !== ($_POST['yeni2'] ?? '')) $hata = 'Yeni şifreler aynı değil.';
        else {
            q('UPDATE kullanici SET sifre_hash=?, sifre_degisti=1 WHERE id=?', [password_hash($yeni, PASSWORD_DEFAULT), $u['id']]);
            logla('Şifre güncellendi');
            flash('Şifreniz başarıyla değiştirildi.');
            git('sifre', ['sekme' => 'sifre']);
        }
    } elseif ($iz) {
        // Üst yönetim (Hastane Yöneticisi / Başhekim Yardımcısı) ilk girişte sadece yeni şifre belirler
        $yeni = $_POST['yeni'] ?? '';
        if (!password_verify($_POST['eski'] ?? '', $u['sifre_hash'])) $hata = 'Mevcut şifre yanlış.';
        elseif (!preg_match('/^\d{6}$/', $yeni)) $hata = 'Yeni şifre 6 haneli rakam olmalı.';
        elseif ($yeni !== ($_POST['yeni2'] ?? '')) $hata = 'Yeni şifreler aynı değil.';
        elseif (password_verify($yeni, $u['sifre_hash']) && !$u['sifre_degisti']) $hata = 'Size verilen ilk şifreden farklı bir şifre seçin.';
        else {
            q('UPDATE kullanici SET sifre_hash=?, sifre_degisti=1 WHERE id=?', [password_hash($yeni, PASSWORD_DEFAULT), $u['id']]);
            logla('İlk giriş şifresi belirlendi');
            flash('Şifreniz kaydedildi. Hoş geldiniz!');
            git('durum');
        }
    } else {
        $yeni = $_POST['yeni'] ?? '';
        $tc = preg_replace('/\D/', '', $_POST['tc'] ?? '');
        $tel = $telNorm($_POST['telefon'] ?? '');
        if (!password_verify($_POST['eski'] ?? '', $u['sifre_hash'])) $hata = 'Mevcut şifre yanlış.';
        elseif (!preg_match('/^\d{6}$/', $yeni)) $hata = 'Yeni şifre 6 haneli rakam olmalı.';
        elseif ($yeni !== ($_POST['yeni2'] ?? '')) $hata = 'Yeni şifreler aynı değil.';
        elseif (password_verify($yeni, $u['sifre_hash']) && !$u['sifre_degisti']) $hata = 'Size verilen ilk şifreden farklı bir şifre seçin.';
        elseif (!tc_gecerli($tc)) $hata = 'TC Kimlik No geçersiz.';
        elseif (val('SELECT 1 FROM kullanici WHERE tc_hash=? AND id<>?', [tc_hash($tc), $u['id']])) $hata = 'Bu TC başka bir hesapta kayıtlı. Yöneticiye başvurun.';
        elseif (!$tel) $hata = 'Cep telefonunu 05xx xxx xx xx şeklinde yazın.';
        else {
            q('UPDATE kullanici SET sifre_hash=?, sifre_degisti=1, tc_hash=?, telefon=? WHERE id=?', [password_hash($yeni, PASSWORD_DEFAULT), tc_hash($tc), $tel, $u['id']]);
            q('UPDATE personel SET telefon=? WHERE ad_soyad=? COLLATE NOCASE', [$tel, $u['ad_soyad']]);
            logla('Şifre, TC ve telefon güncellendi');
            flash('Bilgileriniz kaydedildi. Hoş geldiniz!');
            git('durum');
        }
    }
}
ust($ilk ? 'Şifre ve bilgiler' : 'Profil ve Şifre', 'sifre');
?>
<?php if ($ilk): ?>
<section class="kutu dar">
  <h1>👋 Hoş geldiniz</h1>
  <p class="bilgi"><?= $iz ? 'Devam etmeden önce 6 haneli yeni giriş şifrenizi belirleyin.' : 'Devam etmeden önce kendi şifrenizi belirleyin, TC kimlik numaranızı ve cep telefonunuzu girin. Bu bilgiler zorunludur.' ?></p>
  <?php if ($hata): ?><div class="flash hata"><?= e($hata) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_input() ?><input type="hidden" name="islem" value="ilk">
    <label>Mevcut şifre<input type="password" name="eski" required inputmode="numeric" autocomplete="current-password"></label>
    <div class="iki">
      <label>Yeni şifre (6 rakam)<input type="password" name="yeni" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"></label>
      <label>Yeni şifre (tekrar)<input type="password" name="yeni2" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"></label>
    </div>
    <?php if (!$iz): ?>
    <label>TC Kimlik No<input name="tc" required inputmode="numeric" pattern="\d{11}" maxlength="11" placeholder="11 haneli"></label>
    <p class="bilgi">🔒 TC kimlik numaranız kimseyle paylaşılmayacaktır. Açık olarak saklanmaz, şifrelenerek tutulur.</p>
    <label>Cep telefonu<input name="telefon" type="tel" required inputmode="tel" value="<?= e($u['telefon'] ? '0' . substr($u['telefon'], 3) : '') ?>" placeholder="05xx xxx xx xx"></label>
    <?php endif; ?>
    <button class="btn">Kaydet</button>
  </form>
</section>
<?php else: ?>
<div class="dar">
  <div class="sekme" style="margin-bottom:14px">
    <a href="<?= url('sifre', ['sekme' => 'profil']) ?>" class="<?= $sekme === 'profil' ? 'on' : '' ?>">👤 Profil Ayarları</a>
    <a href="<?= url('sifre', ['sekme' => 'sifre']) ?>" class="<?= $sekme === 'sifre' ? 'on' : '' ?>">🔑 Şifre Değiştir</a>
  </div>
  <?php if ($hata): ?><div class="flash hata"><?= e($hata) ?></div><?php endif; ?>

  <?php if ($sekme === 'profil'): ?>
  <section class="kutu">
    <h1>👤 Profil Ayarları</h1>
    <div class="profil-ozet">
      <div><small>Adı Soyadı</small><b><?= e($u['ad_soyad']) ?></b></div>
      <div><small>Görevi</small><b><?= e(gorunen_unvan($u)) ?></b></div>
      <div><small>Kullanıcı Adı</small><b><?= e($u['kullanici_adi'] ?: 'TC ile giriş') ?></b></div>
      <?php if ($u['tc_hash']): ?><div><small>TC Kimlik No</small><b>🔒 Kayıtlı (şifreli)</b></div><?php endif; ?>
    </div>
    <form method="post" autocomplete="off">
      <?= csrf_input() ?><input type="hidden" name="islem" value="profil">
      <label>Cep telefonu<?= $iz ? ' <small>(isteğe bağlı)</small>' : '' ?><input name="telefon" type="tel" <?= $iz ? '' : 'required' ?> inputmode="tel" value="<?= e($u['telefon'] ? '0' . substr($u['telefon'], 3) : '') ?>" placeholder="05xx xxx xx xx"></label>
      <button class="btn">Bilgileri kaydet</button>
    </form>
  </section>
  <?php else: ?>
  <section class="kutu">
    <h1>🔑 Şifre Değiştir</h1>
    <p class="bilgi">Giriş şifreniz 6 haneli rakamdan oluşmalıdır.</p>
    <form method="post" autocomplete="off">
      <?= csrf_input() ?><input type="hidden" name="islem" value="sifre_degistir">
      <label>Mevcut şifre<input type="password" name="eski" required inputmode="numeric" autocomplete="current-password"></label>
      <div class="iki">
        <label>Yeni şifre (6 rakam)<input type="password" name="yeni" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"></label>
        <label>Yeni şifre (tekrar)<input type="password" name="yeni2" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"></label>
      </div>
      <button class="btn">Şifreyi güncelle</button>
    </form>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php alt();
