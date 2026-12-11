<?php
vekalet_gerek();
$tar = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? '';
    if ($islem === 'arac') {
        $id = (int)$_POST['id'];
        $alan = [mb_strtoupper(trim($_POST['plaka']), 'UTF-8'), $_POST['tur'] === 'hizmet' ? 'hizmet' : 'ambulans', trim($_POST['marka']), trim($_POST['model']), trim($_POST['gorev_yeri']), (int)preg_replace('/\D/', '', $_POST['guncel_km'])];
        // KM geriye alınamaz: kayıtlı KM'den düşük değer yazılırsa eski KM korunur
        if ($id) { $eskiKm = (int)val('SELECT guncel_km FROM arac WHERE id=?', [$id]); if ($alan[5] < $eskiKm) { $alan[5] = $eskiKm; flash('Güncel KM geriye alınamaz; ' . sayi($eskiKm) . ' km olarak kaldı.', 'hata'); } }
        if ($id) q('UPDATE arac SET plaka=?,tur=?,marka=?,model=?,gorev_yeri=?,guncel_km=? WHERE id=?', [...$alan, $id]);
        else { q('INSERT INTO arac(plaka,tur,marka,model,gorev_yeri,guncel_km,sira) VALUES(?,?,?,?,?,?,99)', $alan); $id = (int)db()->lastInsertId(); }
        foreach (array_keys(BELGE) as $b) {
            q('INSERT INTO belge(arac_id,tur,son_tarih) VALUES(?,?,?) ON CONFLICT(arac_id,tur) DO UPDATE SET son_tarih=excluded.son_tarih',
                [$id, $b, $tar($_POST["b_$b"] ?? '')]);
        }
        $km = fn($k) => ((int)preg_replace('/\D/', '', $_POST[$k] ?? '')) ?: null;
        q("INSERT INTO belge(arac_id,tur,son_km,hedef_km) VALUES(?,'bakim',?,?) ON CONFLICT(arac_id,tur) DO UPDATE SET son_km=excluded.son_km, hedef_km=excluded.hedef_km, son_tarih=NULL",
            [$id, $km('bakim_son_km'), $km('bakim_km')]);
        logla("Araç bilgisi güncellendi #$id");
        flash('Araç bilgileri kaydedildi.');
    }
    if ($islem === 'firma' && trim($_POST['ad'] ?? '') !== '') {
        $ad = trim($_POST['ad']);
        q('INSERT INTO firma(ad,telefon) VALUES(?,?)', [$ad, trim($_POST['telefon'] ?? '')]);
        logla("Firma eklendi: $ad");
        flash('Firma eklendi.');
    }
    if ($islem === 'firma_guncelle') {
        $fid = (int)($_POST['id'] ?? 0);
        $ad = trim($_POST['ad'] ?? '');
        if ($fid && $ad !== '') {
            q('UPDATE firma SET ad=?, telefon=? WHERE id=?', [$ad, trim($_POST['telefon'] ?? ''), $fid]);
            logla("Firma güncellendi #$fid ($ad)");
            flash('Firma bilgileri güncellendi.');
        }
    }
    if ($islem === 'firma_sil') {
        $fid = (int)($_POST['id'] ?? 0);
        $f = one('SELECT * FROM firma WHERE id=?', [$fid]);
        if ($f) {
            db()->beginTransaction();
            q('UPDATE ariza SET firma_id=NULL WHERE firma_id=?', [$fid]);
            q('DELETE FROM firma WHERE id=?', [$fid]);
            db()->commit();
            logla("Firma silindi #$fid ({$f['ad']})");
            flash($f['ad'] . ' silindi.');
        }
    }
    git('araclar');
}
$araclar = all('SELECT * FROM arac ORDER BY sira');
$belge = [];
foreach (all('SELECT * FROM belge') as $b) $belge[$b['arac_id']][$b['tur']] = $b;
$bugun = date('Y-m-d');
ust('Araçlar', 'araclar');
?>
<h1>🚐 Araçlar, vize ve sigortalar</h1>
<p class="bilgi">Tarihleri girin; bitişe 30, 15, 7 ve 1 gün kala başşoföre WhatsApp bildirimi gider. Bakım KM ile takip edilir: bakım yapılınca "bakıma girdiği KM" ve "tekrar bakıma gideceği KM"yi yazın; 1.000 km kala uyarı verilir.</p>
<?php foreach ([...$araclar, ['id' => 0, 'plaka' => '', 'tur' => 'ambulans', 'marka' => '', 'model' => '', 'gorev_yeri' => '', 'guncel_km' => 0]] as $a): ?>
<details class="kutu" <?= $a['id'] ? '' : '' ?>>
  <summary><?php if ($a['id']): ?><b><?= e($a['plaka']) ?></b> · <?= e($a['marka'] . ' ' . $a['model']) ?> <?= rozet($a['durum']) ?>
    <?php foreach (arac_uyarilari($a, true) as [$sv, $m]): ?><span class="etiket e-<?= $sv ?>"><?= e($m) ?></span><?php endforeach; ?>
    <?php else: ?>+ Yeni araç ekle<?php endif; ?></summary>
  <form method="post" class="izgara"><?= csrf_input() ?><input type="hidden" name="islem" value="arac"><input type="hidden" name="id" value="<?= $a['id'] ?>">
    <label>Plaka<input name="plaka" value="<?= e($a['plaka']) ?>" required></label>
    <label>Tür<select name="tur"><?= secenek(['ambulans' => 'Ambulans', 'hizmet' => 'Hizmet aracı'], $a['tur']) ?></select></label>
    <label>Marka<input name="marka" value="<?= e($a['marka']) ?>"></label>
    <label>Model<input name="model" value="<?= e($a['model']) ?>"></label>
    <label>Görev yeri<input name="gorev_yeri" value="<?= e($a['gorev_yeri']) ?>"></label>
    <label>Güncel KM<input name="guncel_km" inputmode="numeric" value="<?= (int)$a['guncel_km'] ?>"></label>
    <?php foreach (BELGE as $k => $ad): ?>
      <label><?= e($ad) ?> bitiş<input type="date" name="b_<?= $k ?>" value="<?= e($belge[$a['id']][$k]['son_tarih'] ?? '') ?>"></label>
    <?php endforeach; ?>
    <label>Bakıma girdiği KM<input name="bakim_son_km" inputmode="numeric" value="<?= e($belge[$a['id']]['bakim']['son_km'] ?? '') ?>" placeholder="Örn. 145000"></label>
    <label>Tekrar bakıma gideceği KM<input name="bakim_km" inputmode="numeric" value="<?= e($belge[$a['id']]['bakim']['hedef_km'] ?? '') ?>" placeholder="Örn. 160000"></label>
    <button class="btn">Kaydet</button>
  </form>
</details>
<?php endforeach; ?>

<h2 id="servisler">📞 Acil Durum ve Servis Firmaları</h2>
<p class="bilgi">Buraya eklediğiniz firma ve numaralar tüm sürücülerin sağ üstteki <b>Acil & Servisler</b> menüsünde ve <b>Durum</b> ekranında otomatik görünür.</p>
<div class="kutu">
  <?php $firmalar = all('SELECT * FROM firma ORDER BY id'); if ($firmalar): ?>
  <div class="firma-liste">
    <?php foreach ($firmalar as $f): $telTemiz = tel_href($f['telefon']); ?>
    <form method="post" class="firma-satir">
      <?= csrf_input() ?><input type="hidden" name="id" value="<?= $f['id'] ?>">
      <input name="ad" value="<?= e($f['ad']) ?>" required placeholder="Firma adı" aria-label="Firma adı">
      <div class="firma-tel">
        <input name="telefon" type="tel" inputmode="tel" value="<?= e($f['telefon']) ?>" placeholder="Telefon (isteğe bağlı)" aria-label="Telefon">
        <?php if ($telTemiz): ?><a class="tel-ikon" href="tel:<?= e($telTemiz) ?>" title="<?= e($f['telefon']) ?> ara">📞</a><?php endif; ?>
      </div>
      <div class="firma-eylem">
        <button name="islem" value="firma_guncelle" class="btn kucuk ikincil">Kaydet</button>
        <button name="islem" value="firma_sil" class="btn kucuk sil-btn" formnovalidate data-onay="<?= e($f['ad']) ?> listeden silinsin mi?" onclick="return confirm(this.dataset.onay)">✕ Sil</button>
      </div>
    </form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <form method="post" class="iki firma-ekle"><?= csrf_input() ?><input type="hidden" name="islem" value="firma">
    <label>Yeni firma adı<input name="ad" required placeholder="Örn. Örnek Ford Servisi"></label>
    <label>Telefon<input name="telefon" type="tel" inputmode="tel" placeholder="Örn. +90 530 000 00 00"></label>
    <button class="btn">+ Firma ekle</button>
  </form>
</div>
<?php alt();
