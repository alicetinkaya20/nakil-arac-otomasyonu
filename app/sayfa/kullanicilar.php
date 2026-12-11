<?php
admin_gerek();
/** Görev adından yetki rolünü otomatik belirler */
function gorevden_rol(string $unvan): string {
    return match ($unvan) {
        'Başşoför' => 'admin',
        'Yrd. Ambulans Sürücüsü' => 'yardimci',
        'Hastane Yöneticisi', 'Başhekim Yardımcısı' => 'izleyici',
        default => 'uye',
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'vekil_sec') {
    $vAd = $_POST['vekil'] ?? '';
    if (in_array($vAd, VEKIL_ADAYLARI, true)) {
        if (!val('SELECT 1 FROM kullanici WHERE ad_soyad=? AND aktif=1', [$vAd])) {
            flash("$vAd adına aktif bir kullanıcı hesabı bulunamadı; önce hesabı açın.", 'hata');
        } else {
            q("INSERT OR REPLACE INTO ayar(anahtar,deger) VALUES('vekil_ad',?)", [$vAd]);
            logla("Başşoför vekili değiştirildi: $vAd");
            flash("Vekil olarak $vAd seçildi. Vekâlet aktif olduğunda yetkiler bu kişiye açılır.");
        }
    }
    git('kullanicilar');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'vekalet') {
    $ac = ($_POST['durum'] ?? '') === 'ac';
    if ($ac) {
        $no = ((int)val("SELECT deger FROM ayar WHERE anahtar='vekalet_no'")) + 1;
        q("INSERT OR REPLACE INTO ayar(anahtar,deger) VALUES('vekalet_no',?),('vekalet_manuel','1')", [(string)$no]);
        logla('Manuel vekâlet aktif edildi');
        flash('Vekâlet yetkisi aktif edildi. Yrd. Ambulans Sürücüsü yetkileri devreye alındı ve bildirim gönderildi.');
    } else {
        q("INSERT OR REPLACE INTO ayar(anahtar,deger) VALUES('vekalet_manuel','0')");
        logla('Manuel vekâlet kapatıldı');
        flash('Manuel vekâlet yetkisi kapatıldı.');
    }
    git('kullanicilar');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'yeni') {
    // Yeni hesap: kullanıcı adı isim+soyisim, ilk şifre rastgele 6 rakam
    $ad = trim(preg_replace('/\s+/', ' ', $_POST['ad'] ?? ''));
    $k = kadi($ad);
    $unvan = in_array($_POST['unvan'] ?? '', GOREVLER, true) ? $_POST['unvan'] : 'Ambulans Sürücüsü';
    $rol = gorevden_rol($unvan);
    if (mb_strlen($ad) < 5 || !str_contains($ad, ' ')) flash('Ad ve soyadı yazın.', 'hata');
    elseif (val('SELECT 1 FROM kullanici WHERE kullanici_adi=?', [$k])) flash("\"$k\" kullanıcı adı zaten var.", 'hata');
    else {
        $sifre = (string)random_int(100000, 999999);
        q('INSERT INTO kullanici(ad_soyad,kullanici_adi,sifre_hash,rol,unvan,olusturma) VALUES(?,?,?,?,?,?)',
            [$ad, $k, password_hash($sifre, PASSWORD_DEFAULT), $rol, $unvan, date('Y-m-d H:i:s')]);
        logla("Yeni kullanıcı: $k ($rol)");
        $ekNot = $rol === 'izleyici' ? 'ilk girişte sadece yeni şifresini belirleyecek' : 'ilk girişte kendi şifresini, TC ve telefonunu girecek';
        flash("$ad eklendi. Kullanıcı adı: $k · İlk şifre: $sifre (kişiye iletin; $ekNot)");
    }
    git('kullanicilar');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = one('SELECT * FROM kullanici WHERE id=?', [(int)($_POST['id'] ?? 0)]);
    $korunuyor = $u && ($u['kullanici_adi'] ?? '') === 'cankaya';
    if ($u && $u['id'] != ben()['id'] && !$korunuyor) {
        switch ($_POST['islem'] ?? '') {
            case 'aktif': q('UPDATE kullanici SET aktif=1-aktif WHERE id=?', [$u['id']]); flash($u['ad_soyad'] . ($u['aktif'] ? ' pasif yapıldı.' : ' aktif yapıldı.')); break;
            case 'sifre':
                $yeni = (string)random_int(100000, 999999);
                q('UPDATE kullanici SET sifre_hash=?, sifre_degisti=0 WHERE id=?', [password_hash($yeni, PASSWORD_DEFAULT), $u['id']]);
                flash($u['ad_soyad'] . " için geçici şifre: $yeni (kişiye iletin, girişten sonra değiştirsin)");
                break;
        }
        logla(($_POST['islem'] ?? '') . " kullanıcı #{$u['id']}");
    }
    if (($_POST['islem'] ?? '') === 'telefon' && $u) {
        $tel = preg_replace('/\D/', '', $_POST['telefon'] ?? '');
        if (preg_match('/^(?:90|0)?(5\d{9})$/', $tel, $m)) $tel = '+90' . $m[1];
        elseif ($tel !== '') { flash('Telefonu 05xx xxx xx xx şeklinde yazın.', 'hata'); git('kullanicilar'); }
        if ($korunuyor) {
            q('UPDATE kullanici SET telefon=?, unvan=? WHERE id=?', [$tel ?: null, 'Ambulans Sürücüsü', $u['id']]);
        } else {
            $unvan = in_array($_POST['unvan'] ?? '', GOREVLER, true) ? $_POST['unvan'] : 'Ambulans Sürücüsü';
            $rol = gorevden_rol($unvan);
            q('UPDATE kullanici SET telefon=?, unvan=?, rol=? WHERE id=?', [$tel ?: null, $unvan, $rol, $u['id']]);
        }
        if ($tel) q('UPDATE personel SET telefon=? WHERE ad_soyad=? COLLATE NOCASE', [$tel, $u['ad_soyad']]);
        logla("Kullanıcı bilgisi güncellendi #{$u['id']}");
        flash($u['ad_soyad'] . ': bilgiler kaydedildi.');
    }
    git('kullanicilar');
}
$liste = all("SELECT k.*, (SELECT COUNT(*) FROM gorev g WHERE g.sofor_id=k.id) AS gorev, (SELECT COUNT(*) FROM ariza z WHERE z.bildiren_id=k.id) AS ariza
    FROM kullanici k ORDER BY CASE
        WHEN k.kullanici_adi='cankaya' THEN 4
        WHEN k.rol='admin' THEN 1
        WHEN k.rol='yardimci' THEN 2
        WHEN k.rol='izleyici' THEN 3
        ELSE 4 END, k.ad_soyad");
$vk = vekalet_bilgi();
$manuelAcik = val("SELECT deger FROM ayar WHERE anahtar='vekalet_manuel'") === '1';
ust('Kullanıcılar', 'kullanicilar');
?>
<h1>👥 Kullanıcılar ve Yetkiler</h1>
<p class="bilgi">TC numaraları sistemde şifrelenmiş tutulur, hiçbir ekranda görünmez. Kullanıcı adı isim+soyisimdir; girişte büyük/küçük harf, boşluk ve Türkçe karakter farkı yoktur.</p>

<section class="kutu vekalet-kutu <?= $vk['aktif'] ? 'vk-aktif' : '' ?>">
  <div class="vk-sol">
    <div class="vk-bas">
      <span class="etiket <?= $vk['aktif'] ? 'e-kapandi' : 'e-gri' ?>"><?= $vk['aktif'] ? '🟢 VEKÂLET AKTİF' : '⚪ NORMAL DÜZEN' ?></span>
      <b>Başşoför Vekâlet Yetkisi</b>
    </div>
    <p class="mini" style="margin:.35rem 0 0">
      <?php if ($vk['yardimci']): ?>
        Vekil: <b><?= e($vk['yardimci']['ad_soyad']) ?></b> ·
        <?php if ($vk['izin']): ?>
          Başşoför izinde olduğu için (<b><?= tarih($vk['izin']['bas']) ?> – <?= tarih($vk['izin']['bit']) ?></b>) otomatik aktiftir.
        <?php elseif ($vk['aktif']): ?>
          Manuel anahtar ile aktiftir (Nöbet, Değişim Onayı, Arızalar, Araçlar ve Raporlar açık).
        <?php else: ?>
          Başşoför izne çıktığında veya sağdaki butonla vekâlet yetkileri (Nöbet, Değişim Onayı, Arızalar, Araçlar, Raporlar) bu kişiye açılır.
        <?php endif; ?>
      <?php else: ?>
        Henüz "Yrd. Ambulans Sürücüsü" görevinde aktif kullanıcı tanımlanmamış.
      <?php endif; ?>
    </p>
  </div>
  <div class="vk-sag-grup">
  <form method="post" class="vk-sec">
    <?= csrf_input() ?><input type="hidden" name="islem" value="vekil_sec">
    <label>Vekil
      <select name="vekil" onchange="this.form.submit()"><?= secenek(array_combine(VEKIL_ADAYLARI, VEKIL_ADAYLARI), $vk['yardimci']['ad_soyad'] ?? 'Mehmet Demir') ?></select>
    </label>
  </form>
  <form method="post" class="vk-sag">
    <?= csrf_input() ?><input type="hidden" name="islem" value="vekalet">
    <?php if ($manuelAcik): ?>
      <button name="durum" value="kapat" class="btn kucuk ikincil">Manuel Vekâleti Kapat</button>
    <?php else: ?>
      <button name="durum" value="ac" class="btn kucuk <?= $vk['izin'] ? 'ikincil' : '' ?>">⚡ Vekâleti Şimdi Aktif Et</button>
    <?php endif; ?>
  </form>
  </div>
</section>

<details class="kutu"><summary>➕ Yeni kullanıcı ekle</summary>
  <form method="post" class="izgara"><?= csrf_input() ?><input type="hidden" name="islem" value="yeni">
    <label>Ad Soyad<input name="ad" required placeholder="Örn. Kerem Öztürk"></label>
    <label>Görev (yetkisi otomatik atanır)<select name="unvan"><?= secenek(array_combine(GOREVLER, GOREVLER), 'Ambulans Sürücüsü') ?></select></label>
    <button class="btn">Ekle (6 haneli ilk şifre üretilir)</button>
  </form>
</details>
<div class="kul-liste">
  <?php
  $rolEtiket = ['admin' => ['Yönetici', 'e-turuncu'], 'yardimci' => ['Vekil / Nöbet', 'e-serviste'], 'izleyici' => ['İzleme Yetkisi', 'e-kapandi'], 'uye' => ['Üye', '']];
  foreach ($liste as $u):
    $gizli = ($u['kullanici_adi'] ?? '') === 'cankaya';
    $gorunenRol = $gizli ? 'uye' : $u['rol'];
    [$rYazi, $rSinif] = $rolEtiket[$gorunenRol] ?? ['Üye', ''];
    $gv = array_combine(GOREVLER, GOREVLER);
    $uUnvan = $gizli ? 'Ambulans Sürücüsü' : ($u['unvan'] ?? 'Ambulans Sürücüsü');
    if ($uUnvan && !isset($gv[$uUnvan])) $gv[$uUnvan] = $uUnvan; ?>
  <article class="kutu kul <?= $u['aktif'] ? '' : 'soluk' ?>" id="k<?= $u['id'] ?>">
    <header><i><?= e(mb_substr($u['ad_soyad'], 0, 1)) ?></i><div><b><?= e($u['ad_soyad']) ?></b><small><?= e($u['kullanici_adi'] ?: 'TC ile giriş') ?></small></div>
      <span class="etiket <?= $rSinif ?>"><?= e($rYazi) ?></span></header>
    <form method="post" action="<?= e(url('kullanicilar')) ?>#k<?= $u['id'] ?>" class="kul-form"><?= csrf_input() ?><input type="hidden" name="islem" value="telefon"><input type="hidden" name="id" value="<?= $u['id'] ?>">
      <label>Görev<select name="unvan"><?= secenek($gv, $uUnvan) ?></select></label>
      <label>Cep telefonu<input name="telefon" type="tel" inputmode="tel" value="<?= e($u['telefon'] ? '0' . substr($u['telefon'], 3) : '') ?>" placeholder="05xx xxx xx xx"></label>
      <button class="btn kucuk">💾 Kaydet</button>
    </form>
    <p class="mini">Görev kaydı: <?= $u['gorev'] ?> · Arıza: <?= $u['ariza'] ?> · Son giriş: <?= $u['son_giris'] ? date('d.m.Y H:i', strtotime($u['son_giris'])) : '—' ?><?= !$u['sifre_degisti'] ? ' · <b class="kirmizi">ilk girişini yapmadı</b>' : '' ?></p>
    <?php if ($u['id'] != ben()['id'] && !$gizli): ?>
    <form method="post" action="<?= e(url('kullanicilar')) ?>#k<?= $u['id'] ?>" class="satir-ici"><?= csrf_input() ?><input type="hidden" name="id" value="<?= $u['id'] ?>">
      <button name="islem" value="aktif" class="btn kucuk ikincil"><?= $u['aktif'] ? 'Pasif yap' : 'Aktif yap' ?></button>
      <button name="islem" value="sifre" class="btn kucuk ikincil" onclick="return confirm('Yeni 6 haneli geçici şifre üretilsin mi?')">Şifre sıfırla</button>
    </form>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<?php
$wl = all('SELECT * FROM bildirim_log ORDER BY id DESC LIMIT 10');
if ($wl): ?>
<h2>Son WhatsApp bildirimleri</h2>
<div class="kutu kaydir"><table class="tablo"><tr><th>Zaman</th><th>Durum</th><th>Mesaj</th></tr>
<?php foreach ($wl as $b): ?><tr><td><?= date('d.m H:i', strtotime($b['zaman'])) ?></td><td><?= e(['gonderildi' => '✅ Gönderildi', 'hata' => '❌ Hata', 'ayar_yok' => '⚙️ WhatsApp ayarı yok'][$b['durum']] ?? $b['durum']) ?></td><td><?= e(mb_strimwidth($b['mesaj'], 0, 90, '…')) ?></td></tr><?php endforeach; ?>
</table></div>
<?php endif;
alt();
