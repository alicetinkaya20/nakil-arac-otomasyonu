<?php
giris_gerek();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && yetki_vekalet()) {
    $d = $_POST['durum'] ?? '';
    if (isset(DURUM[$d])) {
        q('UPDATE arac SET durum=?, durum_not=?, guncelleme=? WHERE id=?', [$d, trim($_POST['not'] ?? '') ?: null, date('Y-m-d H:i:s'), (int)$_POST['arac']]);
        logla('Araç durumu: #' . (int)$_POST['arac'] . " → $d");
    }
    git('durum');
}
$araclar = all("SELECT a.*,
    (SELECT COUNT(*) FROM ariza z WHERE z.arac_id=a.id AND z.durum<>'kapandi') AS acik,
    (SELECT z.id FROM ariza z WHERE z.arac_id=a.id AND z.durum IN ('serviste','parca_bekliyor') ORDER BY z.id DESC LIMIT 1) AS servis_id
    FROM arac a ORDER BY a.sira");
$sayac = array_count_values(array_column($araclar, 'durum'));
$bugun = date('Y-m-d');
ust('Araç Durumu', 'durum');
?>
<div class="ozet-bant">
  <div class="d-aktif"><b><?= $sayac['aktif'] ?? 0 ?></b>Aktif</div>
  <div class="d-yedekte"><b><?= $sayac['yedekte'] ?? 0 ?></b>Yedekte</div>
  <div class="d-arizali"><b><?= $sayac['arizali'] ?? 0 ?></b>Arızalı</div>
</div>
<?php
// Bugünkü nöbetçiler (bağlı sütunlar ikinci kez yazılmaz), isim + ARA düğmesi
$kisi = []; foreach (all('SELECT kisa, ad_soyad, telefon FROM personel') as $p) $kisi[$p['kisa']] = $p;
$nb = [];
foreach (SAYFALAR as $sy => $tn) foreach (nobet_hucreler($sy, [$bugun]) as $k => $v) {
    $s = $tn['sutunlar'][(int)explode('|', $k)[1]];
    if (isset($s[4]) || $v === '' || $v === BOS) continue;
    $nb[] = [$s, explode('/', $v)];
}
if ($nb): ?>
<section class="bugun-nobet">
  <h2>🟢 Bugünkü nöbetçiler <small><?= tarih($bugun) ?> · <?= GUN_ADI[(int)date('w')] ?></small></h2>
  <div class="bn-liste">
  <?php foreach ($nb as [$s, $kisiler]): foreach ($kisiler as $ks): $p = $kisi[$ks] ?? ['ad_soyad' => $ks, 'telefon' => '']; $tel = preg_replace('/[^\d+]/', '', (string)$p['telefon']); ?>
    <div class="bn">
      <div class="bn-yer"><b><?= e($s[0]) ?></b><span>🕘 <?= e($s[1]) ?></span></div>
      <div class="bn-kisi"><i><?= e(mb_substr($p['ad_soyad'], 0, 1)) ?></i><span><?= e($p['ad_soyad']) ?></span></div>
      <?php if ($tel): ?><a class="bn-ara" href="tel:<?= e($tel) ?>">📞 ARA</a><?php elseif (yetki_nobet()): ?><a class="bn-tel-yok" href="<?= url('nobet') ?>#personel">Tel. ekle</a><?php endif; ?>
    </div>
  <?php endforeach; endforeach; ?>
  </div>
</section>
<?php endif; ?>
<h1>Araç Durum Ekranı <small class="yenile" data-yenile="30">Otomatik yenilenir</small></h1>
<div class="kartlar">
<?php foreach ($araclar as $a):
    $s = $a['servis_id'] ? one('SELECT z.*, f.ad AS firma FROM ariza z LEFT JOIN firma f ON f.id=z.firma_id WHERE z.id=?', [$a['servis_id']]) : null; ?>
  <article class="arac-kart k-<?= e($a['durum']) ?>">
    <div class="plaka"><?= e($a['plaka']) ?></div>
    <div class="model"><?= e($a['marka'] . ' ' . $a['model']) ?> · <?= e($a['gorev_yeri']) ?></div>
    <?= rozet($a['durum']) ?>
    <?php if ($uy = arac_uyarilari($a, yetki_vekalet())): ?><ul class="uyarilar"><?php foreach ($uy as [$sv, $m]): ?><li class="u-<?= $sv ?>"><?= $sv === 'gri' ? 'ⓘ' : '⚠️' ?> <?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($a['durum_not']): ?><p class="not"><?= e($a['durum_not']) ?></p><?php endif; ?>
    <?php if ($s):
        $gun = (int)((strtotime($s['gercek_cikis'] ?: $bugun) - strtotime($s['servise_giris'] ?: substr($s['olusturma'], 0, 10))) / 86400);
        $gecikti = $s['tahmini_cikis'] && $s['tahmini_cikis'] < $bugun; ?>
      <p class="servis">🔧 <?= e($s['firma'] ?: 'Serviste') ?> · <b><?= $gun ?> gündür</b><br>
        Tahmini çıkış: <span class="<?= $gecikti ? 'kirmizi' : '' ?>"><?= tarih($s['tahmini_cikis']) ?><?= $gecikti ? ' (gecikti)' : '' ?></span></p>
    <?php endif; ?>
    <p class="mini">KM: <?= sayi($a['guncel_km']) ?><?php if ($a['acik']): ?> · <a href="<?= url('arizalar', ['arac' => $a['id']]) ?>" class="kirmizi"><?= $a['acik'] ?> açık arıza</a><?php endif; ?></p>
    <?php if (yetki_vekalet()): ?>
      <form method="post" class="durum-sec">
        <?= csrf_input() ?><input type="hidden" name="arac" value="<?= $a['id'] ?>">
        <input name="not" placeholder="Not (isteğe bağlı)" value="<?= e($a['durum_not']) ?>" maxlength="120">
        <div class="ucbuton">
          <?php foreach (DURUM as $k => $ad): ?><button name="durum" value="<?= $k ?>" class="b-<?= $k ?><?= $a['durum'] === $k ? ' secili' : '' ?>"><?= ['aktif' => 'Aktif', 'yedekte' => 'Yedekte', 'arizali' => 'Arızalı'][$k] ?></button><?php endforeach; ?>
        </div>
      </form>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>

<?php
$servisNumaralari = all("SELECT ad, telefon FROM firma WHERE telefon IS NOT NULL AND trim(telefon)<>'' ORDER BY id");
if ($servisNumaralari): ?>
<h2>📞 Acil Durum ve Anlaşmalı Servis Numaraları</h2>
<div class="servis-rehber">
  <?php foreach ($servisNumaralari as $sn): $shref = tel_href($sn['telefon']); ?>
  <div class="sr-kart">
    <div class="sr-bilgi">
      <b><?= e($sn['ad']) ?></b>
      <span><?= e($sn['telefon']) ?></span>
    </div>
    <a class="bn-ara" href="tel:<?= e($shref) ?>">📞 ARA</a>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php

if (yetki_vekalet() || izleyici()):
    $yakin = all("SELECT b.*, a.plaka FROM belge b JOIN arac a ON a.id=b.arac_id
        WHERE b.son_tarih IS NOT NULL AND b.son_tarih <= date('now','localtime','+30 day') ORDER BY b.son_tarih");
    if ($yakin): ?>
<h2>Süresi yaklaşan / geçen belgeler</h2>
<div class="kutu"><table class="tablo">
  <tr><th>Araç</th><th>Belge</th><th>Son tarih</th><th>Kalan</th></tr>
  <?php foreach ($yakin as $b): $k = (int)floor((strtotime($b['son_tarih']) - strtotime($bugun)) / 86400); ?>
  <tr class="<?= $k < 0 ? 'satir-kirmizi' : ($k <= 7 ? 'satir-turuncu' : '') ?>"><td><?= e($b['plaka']) ?></td><td><?= e(BELGE[$b['tur']] ?? $b['tur']) ?></td><td><?= tarih($b['son_tarih']) ?></td><td><?= $k < 0 ? (-$k) . ' gün geçti' : "$k gün" ?></td></tr>
  <?php endforeach; ?>
</table></div>
<?php endif; endif;
alt();
