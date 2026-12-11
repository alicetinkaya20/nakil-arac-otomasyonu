<?php
giris_gerek();
$hata = '';
$num = fn($k) => tr_sayi($_POST[$k] ?? '0');
$harfVar = fn(array $alanlar) => (bool)array_filter($alanlar, fn($k) => isset($_POST[$k]) && $_POST[$k] !== '' && preg_match('/[^\d.,\s]/u', (string)$_POST[$k]));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (admin() && !empty($_POST['sil'])) {
        $g = one('SELECT * FROM gorev WHERE id=?', [(int)$_POST['sil']]);
        if ($g) {
            q('DELETE FROM gorev WHERE id=?', [$g['id']]);
            $son = val('SELECT MAX(donus_km) FROM gorev WHERE arac_id=?', [$g['arac_id']]);
            q('UPDATE arac SET guncel_km=? WHERE id=?', [(int)($son ?: $g['cikis_km']), $g['arac_id']]);
            logla("Görev kaydı silindi #{$g['id']}");
            flash('Kayıt silindi.');
        }
        git('gorev');
    }
    if (($_POST['islem'] ?? '') === 'duzenle') {
        $g = one('SELECT g.*, a.plaka FROM gorev g JOIN arac a ON a.id=g.arac_id WHERE g.id=?', [(int)($_POST['id'] ?? 0)]);
        if (!$g || (!admin() && ($g['sofor_id'] != ben()['id'] || (int)$g['eksik'] === 1))) {
            flash('Bu kaydı düzenleme yetkiniz yok.', 'hata');
            git('gorev');
        }
        if ($harfVar(['cikis_km', 'donus_km', 'yakit_litre', 'yakit_tutar'])) {
            flash('KM, litre (LT) ve tutar (TL) alanlarına yazı/harf girilemez; sadece rakam yazın.', 'hata');
            git('gorev');
        }
        $cikis = (int)$num('cikis_km');
        $donus = (int)$num('donus_km');
        $litre = $num('yakit_litre');
        $tutar = $num('yakit_tutar');
        $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tarih'] ?? '') ? $_POST['tarih'] : $g['tarih'];
        $oncekiMax = (int)val('SELECT COALESCE(MAX(donus_km),0) FROM gorev WHERE arac_id=? AND id<?', [$g['arac_id'], $g['id']]);
        $sonrakiMin = val('SELECT MIN(cikis_km) FROM gorev WHERE arac_id=? AND id>?', [$g['arac_id'], $g['id']]);
        if ($cikis <= 0 || $donus < $cikis) {
            flash('Son KM, ilk çıkış KM\'sinden küçük olamaz.', 'hata');
        } elseif ($donus - $cikis > 3000) {
            flash('Bir kayıtta 3.000 km\'den fazla fark olamaz. KM\'yi kontrol edin.', 'hata');
        } elseif ($oncekiMax > 0 && $cikis < $oncekiMax) {
            flash('İlk çıkış KM, bir önceki kaydın son KM\'sinden (' . sayi($oncekiMax) . ') küçük olamaz.', 'hata');
        } elseif ($sonrakiMin !== false && $sonrakiMin !== null && $donus > (int)$sonrakiMin) {
            flash('Son KM, sonraki kaydın çıkış KM\'sinden (' . sayi((int)$sonrakiMin) . ') büyük olamaz.', 'hata');
        } else {
            q('UPDATE gorev SET tarih=?, cikis_km=?, donus_km=?, yakit_litre=?, yakit_tutar=?, aciklama=? WHERE id=?',
                [$tarih, $cikis, $donus, $litre, $tutar, trim($_POST['aciklama'] ?? '') ?: null, $g['id']]);
            $yeniGuncel = (int)val('SELECT COALESCE(MAX(donus_km),0) FROM gorev WHERE arac_id=?', [$g['arac_id']]);
            if ($yeniGuncel > 0) q('UPDATE arac SET guncel_km=? WHERE id=?', [$yeniGuncel, $g['arac_id']]);
            logla("Görev kaydı düzenlendi #{$g['id']} ({$g['plaka']}: $cikis → $donus km)");
            flash("Kayıt güncellendi: {$g['plaka']} · " . sayi($cikis) . ' → ' . sayi($donus) . ' km.');
        }
        git('gorev');
    }
    if (($_POST['islem'] ?? '') === 'mazot') {
        if ($harfVar(['km', 'yakit_litre', 'yakit_tutar'])) {
            flash('KM, litre (LT) ve tutar (TL) alanlarına yazı/harf girilemez; sadece rakam yazın.', 'hata');
            git('gorev');
        }
        $arac = one('SELECT * FROM arac WHERE id=?', [(int)($_POST['arac'] ?? 0)]);
        $son = $arac ? (int)$arac['guncel_km'] : 0;
        $km = trim($_POST['km'] ?? '') !== '' ? (int)$num('km') : $son;
        $litre = $num('yakit_litre'); $tutar = $num('yakit_tutar');
        $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tarih'] ?? '') ? $_POST['tarih'] : date('Y-m-d');
        if (!$arac) flash('Araç seçin.', 'hata');
        elseif ($litre <= 0 && $tutar <= 0) flash('Litre (LT) veya tutar (TL) yazın.', 'hata');
        elseif ($km < $son) flash('Geriye dönük KM girilemez. Sistemdeki son KM: ' . sayi($son), 'hata');
        elseif ($km - $son > 300) flash('Mazot için ' . sayi($km - $son) . ' km fazla görünüyor. KM\'yi kontrol edin ya da görev kaydı girin.', 'hata');
        else {
            q('INSERT INTO gorev(arac_id,sofor_id,tarih,cikis_km,donus_km,yakit_litre,yakit_tutar,aciklama,olusturma) VALUES(?,?,?,?,?,?,?,?,?)',
                [$arac['id'], ben()['id'], $tarih, $son, $km, $litre, $tutar, '⛽ Mazot alımı' . (trim($_POST['aciklama'] ?? '') ? ': ' . trim($_POST['aciklama']) : ''), date('Y-m-d H:i:s')]);
            if ($km > $son) q('UPDATE arac SET guncel_km=? WHERE id=?', [$km, $arac['id']]);
            logla("Mazot: {$arac['plaka']} $litre LT / $tutar TL");
            flash('⛽ Mazot kaydedildi: ' . $arac['plaka'] . ' · ' . para($litre) . ' LT · ' . para($tutar) . ' TL');
        }
        git('gorev');
    }
    if (($_POST['islem'] ?? '') === 'eksik_tamamla') {
        if ($harfVar(['yakit_litre', 'yakit_tutar'])) {
            flash('Litre (LT) ve tutar (TL) alanlarına yazı/harf girilemez; sadece rakam yazın.', 'hata');
            git('gorev');
        }
        $g = one('SELECT * FROM gorev WHERE id=? AND eksik=1', [(int)$_POST['id']]);
        if ($g && (admin() || $g['sofor_id'] == ben()['id'])) {
            $sofor = admin() && (int)($_POST['sofor'] ?? 0) ? (int)$_POST['sofor'] : $g['sofor_id'];
            q('UPDATE gorev SET eksik=2, sofor_id=?, tarih=?, yakit_litre=?, yakit_tutar=?, aciklama=? WHERE id=?', [$sofor,
                preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tarih'] ?? '') ? $_POST['tarih'] : $g['tarih'],
                $num('yakit_litre'), $num('yakit_tutar'), 'Eksik kayıt tamamlandı: ' . (trim($_POST['aciklama'] ?? '') ?: '-'), $g['id']]);
            logla("Eksik kayıt tamamlandı #{$g['id']}");
            flash('Eksik kayıt tamamlandı.');
        }
        git('gorev');
    }
    if ($harfVar(['cikis_km', 'donus_km', 'yakit_litre', 'yakit_tutar'])) {
        $hata = 'KM, litre (LT) ve tutar (TL) alanlarına yazı veya harf girilemez; lütfen sadece rakam girin.';
    } else {
        $arac = one('SELECT * FROM arac WHERE id=?', [(int)($_POST['arac'] ?? 0)]);
        $son = $arac ? (int)$arac['guncel_km'] : 0;
        $cikis = $arac ? ($_POST['cikis_km'] !== '' ? (int)$num('cikis_km') : $son) : 0;
        $donus = (int)$num('donus_km');
        $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tarih'] ?? '') ? $_POST['tarih'] : date('Y-m-d');
        if (!$arac) $hata = 'Araç seçin.';
        elseif ($cikis < $son) $hata = 'Geriye dönük KM girilemez. Bu aracın sistemdeki son KM\'si ' . sayi($son) . '. Göstergedeki KM daha düşükse yöneticiye bildirin.';
        elseif ($donus < $cikis) $hata = 'Son KM, çıkış KM\'sinden (' . sayi($cikis) . ') küçük olamaz.';
        elseif ($donus - $cikis > 3000 || $cikis - $son > 3000) $hata = 'Bir kayıtta 3000 km\'den fazla fark olamaz. KM\'yi kontrol edin.';
        else {
            if ($son > 0 && $cikis > $son) {
                $tahmin = onceki_sofor($arac, $tarih, ben()['id']);
                q('INSERT INTO gorev(arac_id,sofor_id,tarih,cikis_km,donus_km,yakit_litre,yakit_tutar,aciklama,eksik,olusturma) VALUES(?,?,?,?,?,0,0,?,1,?)',
                    [$arac['id'], $tahmin['id'] ?? null, $tarih, $son, $cikis, 'EKSİK KAYIT: ' . sayi($cikis - $son) . ' km kayıtsız (' . ben()['ad_soyad'] . ' fark etti)', date('Y-m-d H:i:s')]);
                logla("Eksik kayıt açıldı: {$arac['plaka']} $son → $cikis");
                wa_gonder("⚠️ DDH EKSİK KM KAYDI\nAraç: {$arac['plaka']}\nSon kayıt: " . sayi($son) . ' km, ' . ben()['ad_soyad'] . ' aracı ' . sayi($cikis) . " km'de teslim aldı.\n" . sayi($cikis - $son) . ' km kayıtsız.' . (!empty($tahmin['ad']) ? "\nTahmini sürücü (nöbet listesinden): {$tahmin['ad']}" : ''), 'eksik-' . $arac['id'] . '-' . $cikis);
            }
            q('INSERT INTO gorev(arac_id,sofor_id,tarih,cikis_km,donus_km,yakit_litre,yakit_tutar,aciklama,olusturma) VALUES(?,?,?,?,?,?,?,?,?)',
                [$arac['id'], ben()['id'], $tarih, $cikis, $donus, $num('yakit_litre'), $num('yakit_tutar'), trim($_POST['aciklama'] ?? '') ?: null, date('Y-m-d H:i:s')]);
            q('UPDATE arac SET guncel_km=? WHERE id=?', [$donus, $arac['id']]);
            logla("Görev kaydı: {$arac['plaka']} $cikis → $donus km");
            $bk = bakim_bilgisi((int)$arac['id']); $not = '';
            $kmKalan = $bk['km'] ? $bk['km'] - $donus : null;
            $gunKalan = $bk['tarih'] ? (int)floor((strtotime($bk['tarih']) - strtotime(date('Y-m-d'))) / 86400) : null;
            if (($kmKalan !== null && $kmKalan <= 1000) || ($gunKalan !== null && $gunKalan <= 15)) {
                $not = ' ⚠️ BAKIM YAKLAŞIYOR' . ($kmKalan !== null ? ($kmKalan > 0 ? ' (' . sayi($kmKalan) . ' km kaldı)' : ' (bakım KM\'si geçti)') : '')
                     . '. Lütfen aracı ' . servis_adi($arac['marka']) . "'ne götürün ve Ahmet Bey'e bilgi verin.";
            }
            if ($son > 0 && $cikis > $son) $not .= ' Aradaki ' . sayi($cikis - $son) . ' km önceki kayıt girilmediği için "eksik kayıt" olarak yöneticilere bildirildi.';
            flash('Kaydedildi: ' . $arac['plaka'] . ' · ' . sayi($donus - $cikis) . ' km.' . $not, $not ? 'hata' : 'ok');
            git('gorev');
        }
    }
}
$araclar = all('SELECT id, plaka, marka, gorev_yeri, guncel_km FROM arac ORDER BY sira');
$liste = all('SELECT g.*, a.plaka, k.ad_soyad FROM gorev g JOIN arac a ON a.id=g.arac_id LEFT JOIN kullanici k ON k.id=g.sofor_id'
    . (admin() ? '' : ' WHERE g.sofor_id=' . (int)ben()['id']) . ' ORDER BY g.id DESC LIMIT 40');
ust('Görev Kaydı', 'gorev');
?>
<section class="kutu dar">
  <h1>🛣️ Görev / KM Kaydı</h1>
  <p class="bilgi">Aracı teslim aldığınızda göstergedeki KM'yi "İlk çıkış KM"ye, nöbet sonunda son KM'yi yazın. Sistemdeki son KM'den düşük yazılamaz. Yanlış girdiğinizi fark ederseniz aşağıdaki tablodan <b>Düzenle</b> diyerek düzeltebilirsiniz.</p>
  <?php
  $eksikler = all('SELECT g.*, a.plaka, k.ad_soyad FROM gorev g JOIN arac a ON a.id=g.arac_id LEFT JOIN kullanici k ON k.id=g.sofor_id WHERE g.eksik=1'
      . (admin() ? '' : ' AND g.sofor_id=' . (int)ben()['id']) . ' ORDER BY g.id DESC');
  if ($eksikler): $soforler = array_column(all("SELECT id, ad_soyad FROM kullanici WHERE aktif=1 ORDER BY ad_soyad"), 'ad_soyad', 'id');
    $benimEksik = array_filter($eksikler, fn($g) => $g['sofor_id'] == ben()['id']);
    if ($benimEksik && !admin()): $g0 = reset($benimEksik); ?>
  <div class="popup-zemin" id="eksikPopup" role="dialog" aria-modal="true" aria-labelledby="eksikBaslik">
    <div class="popup">
      <div class="popup-ikon">⚠️</div>
      <h2 id="eksikBaslik">Eksik KM kaydınız var</h2>
      <p><b><?= e($g0['plaka']) ?></b> aracında <b><?= sayi($g0['donus_km'] - $g0['cikis_km']) ?> km</b> kayıtsız kalmış (<?= sayi($g0['cikis_km']) ?> → <?= sayi($g0['donus_km']) ?>). Nöbet listesine göre bu kayıt size ait görünüyor.</p>
      <p>Lütfen mazot bilgisini ve açıklamayı girip kaydı tamamlayın. Tamamlanana kadar diğer sayfalar açılmaz.<?= count($benimEksik) > 1 ? ' (Toplam ' . count($benimEksik) . ' eksik kayıt)' : '' ?></p>
      <button class="btn" onclick="document.getElementById('eksikPopup').remove();document.getElementById('eksik').scrollIntoView({behavior:'smooth'});">Şimdi tamamla</button>
      <p class="mini">Bu kayıt size ait değilse açıklamaya yazın; Başşoför düzeltir.</p>
    </div>
  </div>
  <?php endif; ?>
  <div class="eksik-kutu" id="eksik">
    <b>⚠️ Tamamlanmamış eksik kayıtlar (<?= count($eksikler) ?>)</b>
    <?php foreach ($eksikler as $g): ?>
    <form method="post" class="eksik"><?= csrf_input() ?><input type="hidden" name="islem" value="eksik_tamamla"><input type="hidden" name="id" value="<?= $g['id'] ?>">
      <p><b><?= e($g['plaka']) ?></b> · <?= sayi($g['cikis_km']) ?> → <?= sayi($g['donus_km']) ?> km (<b><?= sayi($g['donus_km'] - $g['cikis_km']) ?> km kayıtsız</b>)<br><small><?= e($g['aciklama']) ?> · Tahmini sürücü: <?= e($g['ad_soyad'] ?: 'bilinmiyor') ?></small></p>
      <div class="izgara">
        <?php if (admin()): ?><label>Sürücü<select name="sofor"><?= secenek($soforler, $g['sofor_id'], true) ?></select></label><?php endif; ?>
        <label>Tarih<input type="date" name="tarih" value="<?= e($g['tarih']) ?>" max="<?= date('Y-m-d') ?>"></label>
        <label>Mazot miktarı<div class="birim-kutu"><input name="yakit_litre" inputmode="decimal" data-sayi="ondalik" placeholder="0"><span>LT</span></div></label>
        <label>Mazot ücreti<div class="birim-kutu"><input name="yakit_tutar" inputmode="decimal" data-sayi="ondalik" placeholder="0"><span>TL</span></div></label>
        <label class="genis">Açıklama<input name="aciklama" maxlength="200" placeholder="Örn. Kaydı girmeyi unuttum, şehir içi görev"></label>
        <button class="btn kucuk">Eksik kaydı tamamla</button>
      </div>
    </form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($hata): ?><div class="flash hata"><?= e($hata) ?></div><?php endif; ?>
  <form method="post" id="gorevForm">
    <?= csrf_input() ?>
    <label>Araç<select name="arac" required id="gorevArac"><option value="">— Plaka seçin —</option>
      <?php foreach ($araclar as $a): $bk = bakim_bilgisi((int)$a['id']); ?><option value="<?= $a['id'] ?>" data-km="<?= $a['guncel_km'] ?>" data-bakimkm="<?= $bk['km'] ?>" data-bakimtarih="<?= e($bk['tarih']) ?>" data-servis="<?= e(servis_adi((string)$a['marka'])) ?>" <?=($_POST['arac'] ?? '') == $a['id'] ? 'selected' : '' ?>><?= e($a['plaka'] . ' · ' . $a['gorev_yeri']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Tarih<input type="date" name="tarih" value="<?= e($_POST['tarih'] ?? date('Y-m-d')) ?>" max="<?= date('Y-m-d') ?>"></label>
    <div class="iki">
      <label>İlk çıkış KM<div class="birim-kutu"><input name="cikis_km" id="cikisKm" inputmode="numeric" data-sayi="tam" required><span>KM</span></div></label>
      <label>Son bırakılan KM<div class="birim-kutu"><input name="donus_km" id="donusKm" inputmode="numeric" data-sayi="tam" required><span>KM</span></div></label>
    </div>
    <p class="mini" id="kmFark"></p>
    <div class="bakim-uyari" id="bakimUyari" hidden></div>
    <div class="iki">
      <label>Mazot miktarı <small>isteğe bağlı</small><div class="birim-kutu"><input name="yakit_litre" inputmode="decimal" data-sayi="ondalik" placeholder="Alınmadıysa boş"><span>LT</span></div></label>
      <label>Mazot ücreti <small>isteğe bağlı</small><div class="birim-kutu"><input name="yakit_tutar" inputmode="decimal" data-sayi="ondalik" placeholder="Alınmadıysa boş"><span>TL</span></div></label>
    </div>
    <label>Açıklama (isteğe bağlı)<input name="aciklama" maxlength="200" placeholder="Örn. Şehir içi–şehirler arası hasta nakli"></label>
    <button class="btn">Kaydet</button>
  </form>
</section>

<details class="kutu dar mazot-kutu" id="mazot"><summary>⛽ Sadece mazot ekle (görevden bağımsız)</summary>
  <p class="bilgi">Göreve çıkmadan önce veya nöbet dışında mazot alındıysa buradan girin. KM'yi yazarsanız istasyona gidiş yolu da kayda geçer.</p>
  <form method="post"><?= csrf_input() ?><input type="hidden" name="islem" value="mazot">
    <label>Araç<select name="arac" required><option value="">— Plaka seçin —</option>
      <?php foreach ($araclar as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['plaka'] . ' · ' . $a['gorev_yeri']) ?> (son KM <?= sayi($a['guncel_km']) ?>)</option><?php endforeach; ?></select></label>
    <div class="iki">
      <label>Tarih<input type="date" name="tarih" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
      <label>Mazot alınırken KM <small>isteğe bağlı</small><div class="birim-kutu"><input name="km" inputmode="numeric" data-sayi="tam" placeholder="Göstergedeki KM"><span>KM</span></div></label>
    </div>
    <div class="iki">
      <label>Mazot miktarı<div class="birim-kutu"><input name="yakit_litre" inputmode="decimal" data-sayi="ondalik" required placeholder="Örn. 45"><span>LT</span></div></label>
      <label>Mazot ücreti<div class="birim-kutu"><input name="yakit_tutar" inputmode="decimal" data-sayi="ondalik" required placeholder="Örn. 2150"><span>TL</span></div></label>
    </div>
    <label>Not (isteğe bağlı)<input name="aciklama" maxlength="150" placeholder="Örn. Hastane karşısı istasyon"></label>
    <button class="btn">⛽ Mazotu kaydet</button>
  </form>
</details>

<h2><?= admin() ? 'Son kayıtlar' : 'Kayıtlarım' ?></h2>
<div class="kutu kaydir"><table class="tablo">
  <tr><th>Tarih</th><th>Araç</th><?= admin() ? '<th>Şoför</th>' : '' ?><th>Çıkış</th><th>Son</th><th>KM</th><th>LT</th><th>TL</th><th>İşlem</th></tr>
  <?php foreach ($liste as $g):
    $duzenlenebilir = admin() || ($g['sofor_id'] == ben()['id'] && (int)$g['eksik'] !== 1); ?>
  <tr class="<?= $g['eksik'] == 1 ? 'satir-turuncu' : '' ?>">
    <td><?= tarih($g['tarih']) ?><?= $g['eksik'] ? '<br><small>' . ($g['eksik'] == 1 ? 'EKSİK KAYIT' : 'sonradan girildi') . '</small>' : '' ?></td>
    <td><b><?= e($g['plaka']) ?></b></td>
    <?= admin() ? '<td>' . e($g['ad_soyad']) . '</td>' : '' ?>
    <td><?= sayi($g['cikis_km']) ?></td>
    <td><?= sayi($g['donus_km']) ?></td>
    <td><b><?= sayi($g['donus_km'] - $g['cikis_km']) ?></b></td>
    <td><?= $g['yakit_litre'] > 0 ? para($g['yakit_litre']) . ' LT' : '—' ?></td>
    <td><?= $g['yakit_tutar'] > 0 ? para($g['yakit_tutar']) . ' TL' : '—' ?></td>
    <td style="white-space:nowrap">
      <?php if ($duzenlenebilir): ?>
        <button type="button" class="btn kucuk ikincil" style="padding:5px 9px;font-size:.78rem" onclick="document.getElementById('duz<?= $g['id'] ?>').hidden^=1">✏️ Düzenle</button>
      <?php endif; ?>
      <?php if (admin()): ?>
        <form method="post" class="satir-ici" onsubmit="return confirm('Bu kayıt silinsin mi?')"><?= csrf_input() ?><button name="sil" value="<?= $g['id'] ?>" class="sil" title="Sil">✕</button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php if ($duzenlenebilir): ?>
  <tr id="duz<?= $g['id'] ?>" class="duzenle-satir" hidden>
    <td colspan="<?= admin() ? 9 : 8 ?>">
      <form method="post" class="gorev-duzenle">
        <?= csrf_input() ?><input type="hidden" name="islem" value="duzenle"><input type="hidden" name="id" value="<?= $g['id'] ?>">
        <label>Tarih<input type="date" name="tarih" value="<?= e($g['tarih']) ?>" max="<?= date('Y-m-d') ?>" required></label>
        <label>İlk çıkış KM<div class="birim-kutu"><input name="cikis_km" inputmode="numeric" data-sayi="tam" value="<?= (int)$g['cikis_km'] ?>" required><span>KM</span></div></label>
        <label>Son KM<div class="birim-kutu"><input name="donus_km" inputmode="numeric" data-sayi="tam" value="<?= (int)$g['donus_km'] ?>" required><span>KM</span></div></label>
        <label>Mazot<div class="birim-kutu"><input name="yakit_litre" inputmode="decimal" data-sayi="ondalik" value="<?= $g['yakit_litre'] > 0 ? e(str_replace('.', ',', (string)(float)$g['yakit_litre'])) : '' ?>" placeholder="0"><span>LT</span></div></label>
        <label>Ücret<div class="birim-kutu"><input name="yakit_tutar" inputmode="decimal" data-sayi="ondalik" value="<?= $g['yakit_tutar'] > 0 ? e(str_replace('.', ',', (string)(float)$g['yakit_tutar'])) : '' ?>" placeholder="0"><span>TL</span></div></label>
        <label class="genis-not">Açıklama<input name="aciklama" maxlength="200" value="<?= e($g['aciklama']) ?>"></label>
        <div class="duz-eylem">
          <button class="btn kucuk">💾 Düzeltmeyi Kaydet</button>
          <button type="button" class="btn kucuk ikincil" onclick="document.getElementById('duz<?= $g['id'] ?>').hidden=true">Vazgeç</button>
        </div>
      </form>
    </td>
  </tr>
  <?php endif; ?>
  <?php endforeach; ?>
  <?php if (!$liste): ?><tr><td colspan="9">Henüz kayıt yok.</td></tr><?php endif; ?>
</table></div>
<?php alt();
