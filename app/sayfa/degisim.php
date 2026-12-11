<?php
giris_gerek();
$ben = ben();
$benKisa = kullanici_kisa($ben);
$simdi = date('Y-m-d H:i:s');

function degisim_getir(int $id): ?array {
    return one('SELECT d.*, t.ad_soyad AS talep_ad, t.unvan AS talep_unvan, k.ad_soyad AS karsi_ad, k.unvan AS karsi_unvan, o.ad_soyad AS onaylayan
        FROM nobet_degisim d JOIN kullanici t ON t.id=d.talep_eden_id JOIN kullanici k ON k.id=d.karsi_id LEFT JOIN kullanici o ON o.id=d.karar_veren_id WHERE d.id=?', [$id]) ?: null;
}
function goruntuleyebilir(array $d): bool { $u = ben(); return yetki_degisim_tumunu_gor() || $u['id'] == $d['talep_eden_id'] || $u['id'] == $d['karsi_id']; }

// ---- A4 form (yazdır) ----
if (isset($_GET['form'])) {
    $d = degisim_getir((int)$_GET['form']);
    if (!$d || !goruntuleyebilir($d)) { http_response_code(404); exit('Form bulunamadı.'); }
    require ROOT . '/app/sayfa/degisim_form.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? '';
    if ($islem === 'yeni') {
        if (izleyici()) git('degisim');
        $benim = $benKisa ? gelecek_nobetler($benKisa) : [];
        $karsi = one('SELECT * FROM kullanici WHERE id=? AND aktif=1', [(int)($_POST['karsi'] ?? 0)]);
        $karsiKisa = $karsi ? kullanici_kisa($karsi) : null;
        $mazeret = trim($_POST['mazeret'] ?? '');
        $n = $_POST['nobet'] ?? ''; $kn = $_POST['karsi_nobet'] ?? '';
        if (!$benKisa) flash('Adınız nöbet listesinde bulunamadı. Yöneticiye başvurun.', 'hata');
        elseif (!isset($benim[$n])) flash('Değiştirmek istediğiniz nöbeti seçin.', 'hata');
        elseif (!$karsi || !$karsiKisa || $karsi['id'] == $ben['id']) flash('Nöbeti değişeceğiniz kişiyi seçin.', 'hata');
        elseif (mb_strlen($mazeret) < 5) flash('Mazeretinizi yazın.', 'hata');
        elseif ($kn !== '' && !isset(gelecek_nobetler($karsiKisa)[$kn])) flash('Karşı tarafın nöbeti geçersiz.', 'hata');
        else {
            [$sy, $t, $s] = explode('|', $n);
            $k = $kn !== '' ? explode('|', $kn) : [null, null, null];
            if (!birime_uygun($karsiKisa, $sy, (int)$s) || ($k[0] && !birime_uygun($benKisa, $k[0], (int)$k[2]))) flash('Bu kişi o birimde (ambulans) nöbet tutamaz.', 'hata');
            else {
                q('INSERT INTO nobet_degisim(talep_eden_id,karsi_id,talep_kisa,karsi_kisa,sayfa,tarih,sutun,k_sayfa,k_tarih,k_sutun,mazeret,olusturma) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$ben['id'], $karsi['id'], $benKisa, $karsiKisa, $sy, $t, (int)$s, $k[0], $k[1], $k[2] === null ? null : (int)$k[2], mb_substr($mazeret, 0, 1000), $simdi]);
                $yeniId = (int)db()->lastInsertId();
                logla("Nöbet değişim talebi gönderdi #$yeniId → {$karsi['ad_soyad']} (" . tarih($t) . ')');
                flash($karsi['ad_soyad'] . ' kişisine istek gönderildi. Kabul ederse Başşoför onayına düşecek.');
            }
        }
        git('degisim');
    }
    $d = degisim_getir((int)($_POST['id'] ?? 0));
    if (!$d) git('degisim');
    if ($islem === 'karsi' && $d['durum'] === 'karsi_bekliyor' && $d['karsi_id'] == $ben['id']) {
        $kabul = ($_POST['karar'] ?? '') === 'kabul';
        q('UPDATE nobet_degisim SET durum=?, karsi_zaman=? WHERE id=?', [$kabul ? 'onay_bekliyor' : 'karsi_reddetti', $simdi, $d['id']]);
        logla($kabul ? "Nöbet değişim talebini kabul etti (#{$d['id']} · {$d['talep_ad']})" : "Nöbet değişim talebini reddetti (#{$d['id']} · {$d['talep_ad']})");
        if ($kabul) wa_gonder("🔁 NÖBET DEĞİŞİM İSTEĞİ #{$d['id']}\n{$d['talep_ad']} ⇄ {$d['karsi_ad']}\n" . tarih($d['tarih']) . ' · ' . nobet_etiket($d['sayfa'], (int)$d['sutun']) . "\nMazeret: {$d['mazeret']}\nOnayınız bekleniyor.", "degisim-{$d['id']}");
        flash($kabul ? 'Kabul ettiniz. Başşoför onayına gönderildi.' : 'İsteği kabul etmediniz.');
    }
    if ($islem === 'iptal' && $d['talep_eden_id'] == $ben['id'] && in_array($d['durum'], ['karsi_bekliyor', 'onay_bekliyor'], true)) {
        q("UPDATE nobet_degisim SET durum='iptal' WHERE id=?", [$d['id']]);
        logla("Nöbet değişim talebini geri çekti / iptal etti (#{$d['id']} → {$d['karsi_ad']})");
        flash('İstek iptal edildi.');
    }
    if ($islem === 'karar' && yetki_vekalet() && $d['durum'] === 'onay_bekliyor') {
        $onay = ($_POST['karar'] ?? '') === 'onay';
        $not = mb_substr(trim($_POST['not'] ?? ''), 0, 500) ?: null;
        if ($onay) {
            db()->beginTransaction();
            $ok = hucre_degistir($d['sayfa'], $d['tarih'], (int)$d['sutun'], $d['talep_kisa'], $d['karsi_kisa']);
            if ($ok && $d['k_sayfa']) $ok = hucre_degistir($d['k_sayfa'], $d['k_tarih'], (int)$d['k_sutun'], $d['karsi_kisa'], $d['talep_kisa']);
            if (!$ok) { db()->rollBack(); flash('Nöbet listesi bu arada değişmiş; değişim uygulanamadı. Listeyi kontrol edin.', 'hata'); git('degisim'); }
            q('UPDATE nobet_degisim SET durum=?, karar_veren_id=?, karar_zaman=?, karar_not=? WHERE id=?', ['onaylandi', $ben['id'], $simdi, $not, $d['id']]);
            foreach (array_unique([donem_of($d['tarih']), $d['k_tarih'] ? donem_of($d['k_tarih']) : donem_of($d['tarih'])]) as $dn)
                q('UPDATE nobet_meta SET surum=surum+1, guncelleyen=?, guncelleme=? WHERE donem=?', ['Ahmet Yılmaz', $simdi, $dn]);
            db()->commit();
            logla("Nöbet değişimi onaylandı #{$d['id']}");
            flash('Onaylandı. Nöbet listesi güncellendi.');
        } else {
            q('UPDATE nobet_degisim SET durum=?, karar_veren_id=?, karar_zaman=?, karar_not=? WHERE id=?', ['reddedildi', $ben['id'], $simdi, $not, $d['id']]);
            logla("Nöbet değişimi reddedildi #{$d['id']}");
            flash('Reddedildi.');
        }
    }
    git('degisim');
}

$liste = all('SELECT d.*, t.ad_soyad AS talep_ad, k.ad_soyad AS karsi_ad, o.ad_soyad AS onaylayan FROM nobet_degisim d
    JOIN kullanici t ON t.id=d.talep_eden_id JOIN kullanici k ON k.id=d.karsi_id LEFT JOIN kullanici o ON o.id=d.karar_veren_id'
    . (yetki_degisim_tumunu_gor() ? '' : ' WHERE d.talep_eden_id=' . (int)$ben['id'] . ' OR d.karsi_id=' . (int)$ben['id']) . ' ORDER BY d.id DESC LIMIT 100');
$benimNobet = $benKisa ? gelecek_nobetler($benKisa) : [];
$kisiler = [];
foreach (all('SELECT id, ad_soyad FROM kullanici WHERE aktif=1 AND id<>? ORDER BY ad_soyad', [$ben['id']]) as $k) {
    if ($ks = kullanici_kisa($k)) $kisiler[$k['id']] = ['ad' => $k['ad_soyad'], 'kisa' => $ks, 'nobet' => gelecek_nobetler($ks)];
}
ust('Nöbet Değişim Formu', 'degisim');

function degisim_kart(array $d): void {
    $u = ben(); ?>
  <article class="kutu degisim dg-<?= e($d['durum']) ?>">
    <header><b>#<?= $d['id'] ?></b> <span class="etiket e-<?= ['onaylandi' => 'kapandi', 'reddedildi' => 'kirmizi', 'karsi_reddetti' => 'kirmizi', 'iptal' => 'gri'][$d['durum']] ?? 'turuncu' ?>"><?= e(DEGISIM_DURUM[$d['durum']]) ?></span><small><?= date('d.m.Y H:i', strtotime($d['olusturma'])) ?></small></header>
    <div class="dg-iki">
      <div><small>Talep eden</small><b><?= e($d['talep_ad']) ?></b><span><?= tarih($d['tarih']) ?> · <?= e(nobet_etiket($d['sayfa'], (int)$d['sutun'])) ?></span></div>
      <div class="dg-ok">⇄</div>
      <div><small>Nöbeti devralan</small><b><?= e($d['karsi_ad']) ?></b><span><?= $d['k_tarih'] ? tarih($d['k_tarih']) . ' · ' . e(nobet_etiket($d['k_sayfa'], (int)$d['k_sutun'])) . ' (karşılığında)' : 'Karşılık nöbet yok (devir)' ?></span></div>
    </div>
    <p class="not">📝 <b>Mazeret:</b> <?= nl2br(e($d['mazeret'])) ?></p>
    <?php if ($d['karar_zaman']): ?><p class="mini">Karar: <?= e($d['onaylayan']) ?> · <?= date('d.m.Y H:i', strtotime($d['karar_zaman'])) ?><?= $d['karar_not'] ? ' · ' . e($d['karar_not']) : '' ?></p><?php endif; ?>
    <div class="dg-eylem">
      <?php if ($d['durum'] === 'karsi_bekliyor' && $d['karsi_id'] == $u['id']): ?>
        <form method="post" class="satir-ici"><?= csrf_input() ?><input type="hidden" name="islem" value="karsi"><input type="hidden" name="id" value="<?= $d['id'] ?>">
          <button name="karar" value="kabul" class="btn kucuk">✓ Kabul ediyorum</button><button name="karar" value="red" class="btn kucuk ikincil">Kabul etmiyorum</button></form>
      <?php endif; ?>
      <?php if ($d['durum'] === 'onay_bekliyor' && yetki_vekalet()): ?>
        <form method="post" class="dg-karar"><?= csrf_input() ?><input type="hidden" name="islem" value="karar"><input type="hidden" name="id" value="<?= $d['id'] ?>">
          <input name="not" placeholder="Not (isteğe bağlı)" maxlength="500">
          <div class="satir-ici"><button name="karar" value="onay" class="btn kucuk yesil-btn">✓ Onayla</button><button name="karar" value="red" class="btn kucuk kirmizi-btn" onclick="return confirm('Reddedilsin mi?')">✕ Reddet</button></div></form>
      <?php endif; ?>
      <?php if ($d['talep_eden_id'] == $u['id'] && in_array($d['durum'], ['karsi_bekliyor', 'onay_bekliyor'], true)): ?>
        <form method="post" class="satir-ici" onsubmit="return confirm('İstek iptal edilsin mi?')"><?= csrf_input() ?><input type="hidden" name="islem" value="iptal"><input type="hidden" name="id" value="<?= $d['id'] ?>"><button class="btn kucuk ikincil">İptal et</button></form>
      <?php endif; ?>
      <a class="btn kucuk ikincil" href="<?= url('degisim', ['form' => $d['id']]) ?>" target="_blank">🖨️ Değişim formu</a>
    </div>
  </article>
<?php }
$bana = array_filter($liste, fn($d) => $d['durum'] === 'karsi_bekliyor' && $d['karsi_id'] == $ben['id']);
$onayda = yetki_vekalet() ? array_filter($liste, fn($d) => $d['durum'] === 'onay_bekliyor') : [];
?>
<h1>🔁 Nöbet Değişim Formu</h1>

<?php if ($onayda): ?><h2>⏳ Onayınızı bekleyenler (<?= count($onayda) ?>)</h2><?php foreach ($onayda as $d) degisim_kart($d); endif; ?>
<?php if ($bana): ?><h2>📨 Size gelen istekler (<?= count($bana) ?>)</h2><?php foreach ($bana as $d) degisim_kart($d); endif; ?>

<?php if (!izleyici()): ?>
<details class="kutu" <?= !$bana && !$onayda ? 'open' : '' ?>><summary>➕ Yeni değişim isteği</summary>
<?php if (!$benKisa): ?>
  <p class="bilgi">Adınız nöbet listesinde bulunamadı, istek gönderemezsiniz.</p>
<?php elseif (!$benimNobet): ?>
  <p class="bilgi">Önümüzdeki 60 günde nöbetiniz görünmüyor.</p>
<?php else: ?>
  <form method="post" id="degisimForm"><?= csrf_input() ?><input type="hidden" name="islem" value="yeni">
    <label>Değiştirmek istediğim nöbetim<select name="nobet" required><option value="">— Seçin —</option><?= secenek($benimNobet, '') ?></select></label>
    <label>Nöbeti devralacak kişi<select name="karsi" required id="karsiSec"><option value="">— Seçin —</option>
      <?php foreach ($kisiler as $id => $k): ?><option value="<?= $id ?>" data-nobet='<?= e(json_encode($k['nobet'], JSON_UNESCAPED_UNICODE)) ?>'><?= e($k['ad']) ?></option><?php endforeach; ?></select></label>
    <label>Karşılığında onun nöbetini alıyorum (isteğe bağlı)<select name="karsi_nobet" id="karsiNobet"><option value="">Yok, sadece devir</option></select></label>
    <label>Mazeret<textarea name="mazeret" rows="3" required maxlength="1000" placeholder="Örn. Çocuğum hasta, o gün evde olmam gerekiyor."></textarea></label>
    <p class="bilgi">Önce seçtiğiniz kişi kabul eder, sonra Başşoför onaylar. Onaylanınca nöbet listesi otomatik değişir.</p>
    <button class="btn">İsteği gönder</button>
  </form>
<?php endif; ?>
</details>
<?php endif; ?>

<h2>Geçmiş istekler</h2>
<?php $gecmis = array_filter($liste, fn($d) => !in_array($d, $onayda, true) && !in_array($d, $bana, true));
if (!$gecmis): ?><p class="kutu">Henüz istek yok.</p><?php endif; foreach ($gecmis as $d) degisim_kart($d); ?>
<?php alt();
