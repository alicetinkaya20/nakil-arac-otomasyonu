<?php
giris_gerek();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && yetki_vekalet()) {
    $id = (int)$_POST['id'];
    $tar = fn($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST[$k] ?? '') ? $_POST[$k] : null;
    $durum = isset(ARIZA_DURUM[$_POST['durum'] ?? '']) ? $_POST['durum'] : 'acik';
    $giris = $tar('servise_giris') ?: (val('SELECT substr(olusturma,1,10) FROM ariza WHERE id=?', [$id]) ?: date('Y-m-d'));
    q('UPDATE ariza SET firma_id=?, kayit_no=?, servise_giris=?, tahmini_cikis=?, gercek_cikis=?, durum=?, yonetici_not=? WHERE id=?', [
        ((int)$_POST['firma']) ?: null, trim($_POST['kayit_no'] ?? '') ?: null, $giris, $tar('tahmini_cikis'),
        $tar('gercek_cikis'), $durum, trim($_POST['yonetici_not'] ?? '') ?: null, $id]);
    if (!empty($_POST['arac_durum']) && isset(DURUM[$_POST['arac_durum']])) {
        q('UPDATE arac SET durum=?, guncelleme=? WHERE id=(SELECT arac_id FROM ariza WHERE id=?)', [$_POST['arac_durum'], date('Y-m-d H:i:s'), $id]);
    }
    logla("Arıza #$id güncellendi ($durum)");
    flash('Arıza kaydı güncellendi.');
    git('arizalar', array_filter(['arac' => $_GET['arac'] ?? null, 'd' => $_GET['d'] ?? null]));
}
$w = []; $p = [];
if (!empty($_GET['arac'])) { $w[] = 'z.arac_id=?'; $p[] = (int)$_GET['arac']; }
$d = $_GET['d'] ?? 'acik';
if ($d === 'acik') $w[] = "z.durum<>'kapandi'"; elseif ($d === 'kapandi') $w[] = "z.durum='kapandi'";
if (!empty($_GET['id'])) { $w = ['z.id=?']; $p = [(int)$_GET['id']]; }
$liste = all('SELECT z.*, a.plaka, k.ad_soyad AS bildiren, f.ad AS firma FROM ariza z JOIN arac a ON a.id=z.arac_id
    LEFT JOIN kullanici k ON k.id=z.bildiren_id LEFT JOIN firma f ON f.id=z.firma_id'
    . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY z.id DESC LIMIT 200', $p);
$firmalar = array_column(all('SELECT id, ad FROM firma ORDER BY id'), 'ad', 'id');
$bugun = date('Y-m-d');
ust('Arızalar', 'arizalar');
?>
<h1>🔧 Arıza Kayıtları</h1>
<form class="filtre" method="get">
  <input type="hidden" name="p" value="arizalar">
  <select name="arac" onchange="this.form.submit()"><option value="">Tüm araçlar</option><?= secenek(arac_listesi(), $_GET['arac'] ?? '') ?></select>
  <select name="d" onchange="this.form.submit()"><?= secenek(['acik' => 'Açık olanlar', 'kapandi' => 'Kapananlar', 'hepsi' => 'Hepsi'], $d) ?></select>
  <?php if (yetki_surucu_islem()): ?><a class="btn kucuk kirmizi-btn" href="<?= url('ariza') ?>">+ Arıza bildir</a><?php endif; ?>
</form>
<?php if (!$liste): ?><p class="kutu">Kayıt yok.</p><?php endif; ?>
<div class="liste">
<?php foreach ($liste as $z):
    $girisTarih = $z['servise_giris'] ?: substr($z['olusturma'], 0, 10);
    $gun = max(0, (int)round((strtotime($z['gercek_cikis'] ?: $bugun) - strtotime($girisTarih)) / 86400));
    $gecikti = $z['durum'] !== 'kapandi' && $z['tahmini_cikis'] && $z['tahmini_cikis'] < $bugun; ?>
  <article class="kutu ariza a-<?= e($z['durum']) ?>">
    <header><b><?= e($z['plaka']) ?></b><span class="etiket e-<?= e($z['durum']) ?>"><?= e(ARIZA_DURUM[$z['durum']]) ?></span><small>#<?= $z['id'] ?> · <?= date('d.m.Y H:i', strtotime($z['olusturma'])) ?></small></header>
    <p><?= nl2br(e($z['aciklama'])) ?></p>
    <p class="mini">Bildiren: <?= e($z['bildiren'] ?? '—') ?> · KM: <?= $z['km'] ? sayi($z['km']) : '—' ?>
      <?php if ($z['firma']): ?> · Firma: <b><?= e($z['firma']) ?></b><?php endif; ?>
      <?php if ($z['kayit_no']): ?> · Kayıt no: <?= e($z['kayit_no']) ?><?php endif; ?>
      <br>Servise giriş: <?= tarih($girisTarih) ?><?php if ($z['tahmini_cikis']): ?> · Tahmini çıkış: <span class="<?= $gecikti ? 'kirmizi' : '' ?>"><?= tarih($z['tahmini_cikis']) ?></span><?php endif; ?>
      <?php if ($z['gercek_cikis']): ?> · Çıkış: <?= tarih($z['gercek_cikis']) ?><?php endif; ?>
      <?php if ($z['durum'] !== 'acik' || $z['gercek_cikis']): ?> · <b><?= $gun ?> gün</b> serviste<?php endif; ?></p>
    <?php if ($z['yonetici_not']): ?><p class="not">📝 <?= e($z['yonetici_not']) ?></p><?php endif; ?>
    <?php if ($z['foto']): ?><a href="<?= url('foto', ['f' => $z['foto']]) ?>" target="_blank"><img class="foto-kucuk" src="<?= url('foto', ['f' => $z['foto']]) ?>" alt="Arıza fotoğrafı" loading="lazy"></a><?php endif; ?>
    <?php if (yetki_vekalet()): ?>
    <details><summary>Servis bilgisi gir / güncelle</summary>
      <form method="post" class="izgara">
        <?= csrf_input() ?><input type="hidden" name="id" value="<?= $z['id'] ?>">
        <label>Durum<select name="durum"><?= secenek(ARIZA_DURUM, $z['durum']) ?></select></label>
        <label>Servis firması<select name="firma"><?= secenek($firmalar, $z['firma_id'], true) ?></select></label>
        <label>Arıza kayıt no<input name="kayit_no" value="<?= e($z['kayit_no']) ?>"></label>
        <label>Servise giriş<input type="date" name="servise_giris" value="<?= e($girisTarih) ?>"></label>
        <label>Tahmini çıkış<input type="date" name="tahmini_cikis" value="<?= e($z['tahmini_cikis']) ?>"></label>
        <label>Servisten çıkış<input type="date" name="gercek_cikis" value="<?= e($z['gercek_cikis']) ?>"></label>
        <label>Aracın durumu<select name="arac_durum"><option value="">Değiştirme</option><?= secenek(DURUM, '') ?></select></label>
        <label class="genis">Not<input name="yonetici_not" value="<?= e($z['yonetici_not']) ?>"></label>
        <button class="btn">Kaydet</button>
      </form>
    </details>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>
<?php alt();
