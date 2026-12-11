<?php
rapor_gerek();
$donemler = ['gun' => ['Günlük', 0], 'hafta' => ['Haftalık', 6], 'ay' => ['Aylık', 29], '3ay' => ['3 Aylık', 89], '6ay' => ['6 Aylık', 181], 'yil' => ['Yıllık', 364], 'ozel' => ['Tarih seç', null]];
$sec = isset($donemler[$_GET['r'] ?? '']) ? $_GET['r'] : 'ay';
$bit = date('Y-m-d'); $bas = date('Y-m-d', strtotime("-{$donemler[$sec][1]} day"));
if ($sec === 'ozel') {
    $bas = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['bas'] ?? '') ? $_GET['bas'] : date('Y-m-01');
    $bit = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['bit'] ?? '') ? $_GET['bit'] : date('Y-m-d');
}

$tumAraclar = all('SELECT id, plaka, marka, model, gorev_yeri, durum, guncel_km FROM arac ORDER BY sira');
$aracHarita = array_column($tumAraclar, null, 'id');
$aracId = isset($aracHarita[(int)($_GET['arac'] ?? 0)]) ? (int)$_GET['arac'] : 0;
$seciliArac = $aracId ? $aracHarita[$aracId] : null;

$raporUrl = function (array $ek = []) use ($sec, $bas, $bit, $aracId): string {
    $q = ['r' => $sec];
    if ($sec === 'ozel') { $q['bas'] = $bas; $q['bit'] = $bit; }
    if ($aracId) $q['arac'] = $aracId;
    foreach ($ek as $k => $v) {
        if ($v === null || $v === 0 || $v === '') unset($q[$k]);
        else $q[$k] = $v;
    }
    return url('rapor', $q);
};

$p = [$bas, $bit];
$aracSql = $aracId ? ' WHERE a.id=' . $aracId : '';
$araclar = all("SELECT a.id, a.plaka, a.marka, a.model, a.gorev_yeri, a.durum, a.guncel_km,
    COALESCE(SUM(g.donus_km-g.cikis_km),0) AS km, COALESCE(SUM(g.yakit_litre),0) AS litre, COALESCE(SUM(g.yakit_tutar),0) AS tutar, COUNT(CASE WHEN g.id IS NOT NULL AND COALESCE(g.aciklama,'') NOT LIKE '⛽%' THEN 1 END) AS gorev
    FROM arac a LEFT JOIN gorev g ON g.arac_id=a.id AND g.tarih BETWEEN ? AND ?$aracSql GROUP BY a.id ORDER BY a.sira", $p);
$ariza = [];
foreach (all("SELECT arac_id, COUNT(*) AS n,
    SUM(CASE WHEN servise_giris IS NOT NULL AND (gercek_cikis IS NOT NULL OR durum IN ('serviste','parca_bekliyor')) THEN MAX(0, julianday(COALESCE(gercek_cikis, date('now','localtime'))) - julianday(servise_giris)) ELSE 0 END) AS gun
    FROM ariza WHERE date(olusturma) BETWEEN ? AND ?" . ($aracId ? " AND arac_id=$aracId" : '') . " GROUP BY arac_id", $p) as $r) $ariza[$r['arac_id']] = $r;
$arizalar = all("SELECT z.*, a.plaka, k.ad_soyad AS bildiren, f.ad AS firma FROM ariza z JOIN arac a ON a.id=z.arac_id
    LEFT JOIN kullanici k ON k.id=z.bildiren_id LEFT JOIN firma f ON f.id=z.firma_id WHERE date(z.olusturma) BETWEEN ? AND ?" . ($aracId ? " AND z.arac_id=$aracId" : '') . " ORDER BY a.sira, z.olusturma", $p);
$soforler = all("SELECT k.ad_soyad, COUNT(CASE WHEN COALESCE(g.aciklama,'') NOT LIKE '⛽%' THEN 1 END) AS gorev, SUM(g.donus_km-g.cikis_km) AS km, SUM(g.yakit_litre) AS litre, SUM(g.yakit_tutar) AS tutar
    FROM gorev g JOIN kullanici k ON k.id=g.sofor_id WHERE g.tarih BETWEEN ? AND ?" . ($aracId ? " AND g.arac_id=$aracId" : '') . " GROUP BY k.id ORDER BY km DESC", $p);
$gorevDetay = $aracId ? all("SELECT g.*, k.ad_soyad AS sofor FROM gorev g LEFT JOIN kullanici k ON k.id=g.sofor_id WHERE g.arac_id=? AND g.tarih BETWEEN ? AND ? ORDER BY g.tarih DESC, g.id DESC LIMIT 100", [$aracId, $bas, $bit]) : [];
$T = ['km' => array_sum(array_column($araclar, 'km')), 'litre' => array_sum(array_column($araclar, 'litre')), 'tutar' => array_sum(array_column($araclar, 'tutar')),
      'ariza' => count($arizalar), 'gun' => (int)round(array_sum(array_column($ariza, 'gun')))];
$maxKm = max(1, ...(array_column($araclar, 'km') ?: [1]));
$baslikYazi = $seciliArac ? $seciliArac['plaka'] . ' Araç Faaliyet Raporu' : 'Nakil ve Hizmet Araçları Raporu';
ust('Raporlar', 'rapor');
?>
<style>@page { size: A4 portrait; margin: 11mm 13mm; }</style>
<form class="filtre ekranda" method="get">
  <input type="hidden" name="p" value="rapor">
  <?php if ($aracId): ?><input type="hidden" name="arac" value="<?= $aracId ?>"><?php endif; ?>
  <div class="sekme"><?php foreach ($donemler as $k => [$ad]): ?><a href="<?= e($raporUrl(['r' => $k, 'bas' => $k === 'ozel' ? $bas : null, 'bit' => $k === 'ozel' ? $bit : null])) ?>" class="<?= $k === $sec ? 'on' : '' ?>"><?= $ad ?></a><?php endforeach; ?></div>
  <?php if ($sec === 'ozel'): ?><input type="hidden" name="r" value="ozel"><input type="date" name="bas" value="<?= e($bas) ?>"><input type="date" name="bit" value="<?= e($bit) ?>"><button class="btn kucuk">Göster</button><?php endif; ?>
  <button type="button" class="btn kucuk" onclick="window.print()">🖨️ Yazdır / PDF</button>
  <button type="button" class="btn kucuk ikincil" onclick="document.body.classList.toggle('sunum');document.documentElement.requestFullscreen&&document.documentElement.requestFullscreen().catch(()=>{})">🖥️ Sunum</button>
</form>

<div class="rapor-duzen">
  <aside class="rapor-sol ekranda" aria-label="Raporlanacak araç seçimi">
    <div class="rsol-bas">🚐 Raporlanacak Araç</div>
    <a href="<?= e($raporUrl(['arac' => null])) ?>" class="rsol-oge <?= !$aracId ? 'on' : '' ?>">
      <span class="rsol-nokta tum"></span>
      <span><b>Tüm Araçlar</b><small><?= count($tumAraclar) ?> araç genel rapor</small></span>
    </a>
    <?php foreach ($tumAraclar as $ta): ?>
    <a href="<?= e($raporUrl(['arac' => $ta['id']])) ?>" class="rsol-oge <?= $aracId === (int)$ta['id'] ? 'on' : '' ?>">
      <span class="rsol-nokta d-<?= e($ta['durum']) ?>"></span>
      <span><b><?= e($ta['plaka']) ?></b><small><?= e($ta['gorev_yeri'] ?: ($ta['marka'] . ' ' . $ta['model'])) ?></small></span>
    </a>
    <?php endforeach; ?>
  </aside>

<article class="rapor">
  <img class="filigran" src="<?= BASE ?>/assets/ikon.svg" alt="">

  <!-- Ekranda standart başlık -->
  <header class="rapor-bas ekranda-rapor-bas">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu">
    <div><small>T.C. SAĞLIK BAKANLIĞI · ÖRNEK DEVLET HASTANESİ</small>
      <h1><?= e($baslikYazi) ?></h1>
      <p><?= $donemler[$sec][0] ?> · <?= tarih($bas) ?> – <?= tarih($bit) ?><?= $seciliArac ? ' · ' . e($seciliArac['marka'] . ' ' . $seciliArac['model'] . ' (' . $seciliArac['gorev_yeri'] . ') · Güncel KM: ' . sayi($seciliArac['guncel_km'])) : '' ?> · Hazırlanma: <?= date('d.m.Y H:i') ?></p></div>
  </header>

  <!-- Yazdırırken resmi kurumsal antet -->
  <header class="baski-rapor-bas">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu">
    <div class="baski-orta">
      <span>T.C.</span>
      <span>SAĞLIK BAKANLIĞI</span>
      <span>ÖRNEK DEVLET HASTANESİ</span>
      <h1><?= $seciliArac ? e($seciliArac['plaka']) . ' PLAKALI ARAÇ FAALİYET RAPORU' : 'NAKİL VE HİZMET ARAÇLARI FAALİYET RAPORU' ?></h1>
      <?php if ($seciliArac): ?><small><?= e($seciliArac['marka'] . ' ' . $seciliArac['model'] . ' · ' . $seciliArac['gorev_yeri'] . ' · Güncel KM: ' . sayi($seciliArac['guncel_km'])) ?></small><?php endif; ?>
    </div>
    <div class="baski-meta">
      <div><span>Dönem</span><b><?= e($donemler[$sec][0]) ?></b></div>
      <div><span>Tarih Aralığı</span><b><?= tarih($bas) ?> – <?= tarih($bit) ?></b></div>
      <div><span>Kapsam</span><b><?= $seciliArac ? e($seciliArac['plaka']) : 'Tüm Araçlar (' . count($tumAraclar) . ')' ?></b></div>
      <div><span>Düzenlenme</span><b><?= date('d.m.Y H:i') ?></b></div>
    </div>
  </header>

  <section class="kpi">
    <div><b><?= sayi($T['km']) ?></b>km yol</div>
    <div><b><?= para($T['litre']) ?></b>litre mazot</div>
    <div><b><?= para($T['tutar']) ?> ₺</b>mazot gideri</div>
    <div><b><?= $T['ariza'] ?></b>arıza kaydı</div>
  </section>

  <h2><?= $seciliArac ? 'Araç dönem özeti' : 'Araç bazında özet' ?></h2>
  <table class="tablo rtablo">
    <thead>
      <tr><th>Araç</th><th class="orta-h">Görev</th><th class="sag-h">KM</th><th class="sag-h">Litre</th><th class="sag-h">Mazot ₺</th><th class="sag-h">L/100km</th><th class="orta-h">Arıza</th><th class="orta-h">Serviste gün</th></tr>
    </thead>
    <tbody>
    <?php foreach ($araclar as $a): $z = $ariza[$a['id']] ?? ['n' => 0, 'gun' => 0]; ?>
    <tr><td><b><?= e($a['plaka']) ?></b><br><small><?= e($a['marka'] . ' ' . $a['model']) ?><?= $a['gorev_yeri'] ? ' · ' . e($a['gorev_yeri']) : '' ?></small></td>
      <td class="orta-h"><?= $a['gorev'] ?></td>
      <td class="sag-h"><?= sayi($a['km']) ?><span class="cubuk" style="--w:<?= round($a['km'] / $maxKm * 100) ?>%"></span></td>
      <td class="sag-h"><?= para($a['litre']) ?></td><td class="sag-h"><?= para($a['tutar']) ?></td>
      <td class="sag-h"><?= $a['km'] > 0 ? para($a['litre'] / $a['km'] * 100) : '—' ?></td>
      <td class="orta-h"><?= $z['n'] ?></td><td class="orta-h"><?= (int)round($z['gun']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (count($araclar) > 1): ?>
    <tr class="toplam"><td>TOPLAM (<?= count($araclar) ?> Araç)</td><td class="orta-h"><?= array_sum(array_column($araclar, 'gorev')) ?></td><td class="sag-h"><?= sayi($T['km']) ?></td><td class="sag-h"><?= para($T['litre']) ?></td><td class="sag-h"><?= para($T['tutar']) ?></td>
      <td class="sag-h"><?= $T['km'] > 0 ? para($T['litre'] / $T['km'] * 100) : '—' ?></td><td class="orta-h"><?= $T['ariza'] ?></td><td class="orta-h"><?= $T['gun'] ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <?php if ($seciliArac && $gorevDetay): ?>
  <h2>Görev ve mazot kayıtları</h2>
  <table class="tablo rtablo">
    <thead>
      <tr><th>Tarih</th><th>Şoför</th><th class="sag-h">Çıkış KM</th><th class="sag-h">Son KM</th><th class="sag-h">Yol (KM)</th><th class="sag-h">Litre</th><th class="sag-h">Mazot ₺</th><th>Açıklama</th></tr>
    </thead>
    <tbody>
      <?php foreach ($gorevDetay as $g): ?>
      <tr><td><?= tarih($g['tarih']) ?></td><td><?= e($g['sofor'] ?: '—') ?></td><td class="sag-h"><?= sayi($g['cikis_km']) ?></td><td class="sag-h"><?= sayi($g['donus_km']) ?></td>
        <td class="sag-h"><b><?= sayi($g['donus_km'] - $g['cikis_km']) ?></b></td>
        <td class="sag-h"><?= $g['yakit_litre'] > 0 ? para($g['yakit_litre']) : '—' ?></td><td class="sag-h"><?= $g['yakit_tutar'] > 0 ? para($g['yakit_tutar']) : '—' ?></td>
        <td><?= e($g['aciklama'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h2>Arıza listesi</h2>
  <?php if (!$arizalar): ?><p class="bos-not">Bu dönemde arıza kaydı bulunmamaktadır.</p><?php else: ?>
  <table class="tablo rtablo">
    <thead>
      <tr><th>Tarih</th><th>Araç</th><th>Arıza Açıklaması</th><th>Bildiren</th><th>Firma / Kayıt no</th><th>Servis Süreci</th><th>Durum</th></tr>
    </thead>
    <tbody>
    <?php foreach ($arizalar as $z): ?>
    <tr><td><?= tarih(substr($z['olusturma'], 0, 10)) ?></td><td><b><?= e($z['plaka']) ?></b></td><td><?= e($z['aciklama']) ?></td><td><?= e($z['bildiren'] ?: '—') ?></td>
      <td><?= e($z['firma'] ?: '—') ?><?= $z['kayit_no'] ? '<br><small>Kayıt: ' . e($z['kayit_no']) . '</small>' : '' ?></td>
      <td><?= $z['servise_giris'] ? tarih($z['servise_giris']) . ($z['gercek_cikis'] || $z['tahmini_cikis'] ? ' → ' . tarih($z['gercek_cikis'] ?: $z['tahmini_cikis']) : '') : '—' ?></td>
      <td><?= e(ARIZA_DURUM[$z['durum']]) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($soforler): ?>
  <h2><?= $seciliArac ? 'Bu aracı kullanan şoförler' : 'Şoför bazında özet' ?></h2>
  <table class="tablo rtablo">
    <thead>
      <tr><th>Şoför</th><th class="orta-h">Görev</th><th class="sag-h">KM</th><th class="sag-h">Litre</th><th class="sag-h">Mazot ₺</th></tr>
    </thead>
    <tbody>
    <?php foreach ($soforler as $s): ?><tr><td><?= e($s['ad_soyad']) ?></td><td class="orta-h"><?= $s['gorev'] ?></td><td class="sag-h"><?= sayi($s['km']) ?></td><td class="sag-h"><?= para((float)$s['litre']) ?></td><td class="sag-h"><?= para((float)$s['tutar']) ?></td></tr><?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <footer class="imza">
    <div><span>Kontrol Eden / Onaylayan</span><b>Ahmet Yılmaz</b><em>Başşoför</em><small>İmza</small></div>
  </footer>
  <div class="baski-dip">Bu rapor Örnek Devlet Hastanesi Nakil Şoför ve Araç Otomasyonu üzerinden <?= date('d.m.Y H:i') ?> tarihinde oluşturulmuştur.</div>
</article>
</div>
<?php alt();
