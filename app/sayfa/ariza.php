<?php
giris_gerek();
$hata = '';

/** Fotoğrafı küçültüp (max 1280 px, JPEG %75) kaydeder; EXIF/konum bilgisi silinir. */
function foto_kaydet(): ?string {
    $ham = null;
    if (!empty($_POST['foto_data']) && preg_match('#^data:image/(jpeg|png|webp);base64,#', $_POST['foto_data'])) {
        $ham = base64_decode(substr($_POST['foto_data'], strpos($_POST['foto_data'], ',') + 1), true);
    } elseif (!empty($_FILES['foto']['tmp_name']) && is_uploaded_file($_FILES['foto']['tmp_name']) && $_FILES['foto']['size'] <= 12 * 1024 * 1024) {
        $ham = file_get_contents($_FILES['foto']['tmp_name']);
    }
    if (!$ham || !@getimagesizefromstring($ham)) return null;
    $img = @imagecreatefromstring($ham);
    if (!$img) return null;
    [$w, $h] = [imagesx($img), imagesy($img)];
    $o = min(1, 1280 / max($w, $h));
    if ($o < 1) { $img = imagescale($img, (int)round($w * $o), (int)round($h * $o)); }
    $dir = ROOT . '/storage/foto';
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    $ad = date('Ym') . '-' . bin2hex(random_bytes(8)) . '.jpg';
    imagejpeg($img, "$dir/$ad", 75);
    return $ad;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $arac = one('SELECT * FROM arac WHERE id=?', [(int)($_POST['arac'] ?? 0)]);
    $km = (int)preg_replace('/\D/', '', $_POST['km'] ?? '');
    $acik = trim($_POST['aciklama'] ?? '');
    if (!$arac) $hata = 'Araç seçin.';
    elseif (mb_strlen($acik) < 3) $hata = 'Arızayı kısaca yazın.';
    else {
        $foto = foto_kaydet();
        $simdi = date('Y-m-d H:i:s');
        q('INSERT INTO ariza(arac_id,bildiren_id,km,aciklama,foto,servise_giris,olusturma) VALUES(?,?,?,?,?,?,?)',
            [$arac['id'], ben()['id'], $km ?: null, $acik, $foto, substr($simdi, 0, 10), $simdi]);
        $id = (int)db()->lastInsertId();
        if ($km > $arac['guncel_km']) q('UPDATE arac SET guncel_km=? WHERE id=?', [$km, $arac['id']]);
        logla("Arıza bildirdi #$id ({$arac['plaka']})");
        $link = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'example.com') . url('arizalar', ['id' => $id]);
        wa_gonder("🚑 DDH ARIZA BİLDİRİMİ\nAraç: {$arac['plaka']}\nBildiren: " . ben()['ad_soyad'] . "\nKM: " . ($km ? sayi($km) : '-') .
            "\nArıza: $acik" . ($foto ? "\n📷 Fotoğraf eklendi" : '') . "\n$link", "ariza-$id");
        flash('Arıza kaydı alındı. Başşoföre bildirim gönderildi.');
        git('arizalar');
    }
}
ust('Arıza Bildir', 'ariza');
$araclar = all('SELECT id, plaka, gorev_yeri, guncel_km FROM arac ORDER BY sira');
?>
<section class="kutu dar">
  <h1>⚠️ Arıza Bildir</h1>
  <?php if ($hata): ?><div class="flash hata"><?= e($hata) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" id="arizaForm">
    <?= csrf_input() ?>
    <label>Araç plakası
      <select name="arac" required id="aracSec"><option value="">— Plaka seçin —</option>
        <?php foreach ($araclar as $a): ?><option value="<?= $a['id'] ?>" data-km="<?= $a['guncel_km'] ?>"><?= e($a['plaka'] . ' · ' . $a['gorev_yeri']) ?></option><?php endforeach; ?>
      </select></label>
    <label>Aracın KM'si<div class="birim-kutu"><input name="km" inputmode="numeric" data-sayi="tam" id="kmAlan" placeholder="Örn. 154230"><span>KM</span></div></label>
    <label>Arıza nedir?<textarea name="aciklama" rows="4" required maxlength="1000" placeholder="Örn. Sol ön lastik patladı, motor arıza lambası yanıyor..."></textarea></label>
    <label>Fotoğraf (isteğe bağlı)<input type="file" name="foto" accept="image/*" id="fotoAlan"></label>
    <input type="hidden" name="foto_data" id="fotoData">
    <img id="fotoOn" class="foto-on" alt="" hidden>
    <p class="bilgi">Bildiren: <b><?= e(ben()['ad_soyad']) ?></b> · Fotoğraf otomatik küçültülerek yüklenir.</p>
    <button class="btn kirmizi-btn">Arızayı bildir</button>
  </form>
</section>
<?php alt();
