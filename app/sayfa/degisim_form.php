<?php
/** A4 Nöbet Değişim Formu — $d: degisim_getir() sonucu */
$durumYazi = DEGISIM_DURUM[$d['durum']];
$onayli = $d['durum'] === 'onaylandi';
?><!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Nöbet Değişim Formu #<?= $d['id'] ?></title>
<style>
@page{size:A4 portrait;margin:14mm 16mm}
*{box-sizing:border-box}
body{font:11pt/1.45 Arial,Helvetica,sans-serif;color:#111;margin:0;background:#e9eef3}
.sayfa{background:#fff;width:210mm;min-height:297mm;margin:12px auto;padding:14mm 16mm;position:relative;box-shadow:0 4px 20px rgba(0,0,0,.15)}
.ust{display:flex;align-items:center;justify-content:space-between;border-bottom:2.5px solid #c8102e;padding-bottom:8px;margin-bottom:14px}
.ust img{width:22mm;height:22mm}.ust .orta{text-align:center;flex:1}
.ust .orta small{display:block;font-size:9pt;letter-spacing:.06em}.ust h1{font-size:15pt;margin:4px 0 0;letter-spacing:.04em}
.no{text-align:right;font-size:9.5pt;margin-bottom:10px}
table{width:100%;border-collapse:collapse;margin-bottom:12px}
th,td{border:1px solid #333;padding:6px 8px;text-align:left;vertical-align:top;font-size:10.5pt}
th{background:#eef2f6;width:34%;font-weight:700}
.baslik{background:#0a4f8f;color:#fff;font-weight:700;text-align:center;letter-spacing:.05em}
.sonuc{font-size:13pt;font-weight:800;text-align:center;padding:10px;border:2px solid;margin:10px 0}
.sonuc.ok{color:#0f7a37;border-color:#0f7a37}.sonuc.red{color:#b91c1c;border-color:#b91c1c}.sonuc.bek{color:#9a5800;border-color:#9a5800}
.imzalar{display:grid;grid-template-columns:repeat(3,1fr);gap:10mm;margin-top:18mm;text-align:center;font-size:10pt}
.imzalar div{border-top:1px solid #333;padding-top:4px}
.dip{position:absolute;bottom:10mm;left:16mm;right:16mm;font-size:8pt;color:#555;text-align:center}
.filigran{position:absolute;left:50%;top:52%;width:120mm;transform:translate(-50%,-50%);opacity:.06;pointer-events:none}
.yaz{display:block;margin:12px auto;padding:10px 22px;font:700 12pt Arial;background:#0a4f8f;color:#fff;border:0;border-radius:10px;cursor:pointer}
@media print{body{background:#fff}.sayfa{margin:0;box-shadow:none;width:auto;min-height:0;padding:0}.yaz{display:none}.dip{position:fixed}}
@media (max-width:820px){.sayfa{width:auto;min-height:0;margin:0;padding:16px}}
</style></head><body>
<button class="yaz" onclick="window.print()">🖨️ Yazdır / PDF kaydet</button>
<div class="sayfa">
  <img class="filigran" src="<?= BASE ?>/assets/ikon.svg" alt="">
  <div class="ust">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu">
    <div class="orta"><small>T.C. SAĞLIK BAKANLIĞI</small><small>ÖRNEK DEVLET HASTANESİ</small><h1>NÖBET DEĞİŞİM FORMU</h1></div>
    <img src="<?= BASE ?>/assets/ikon.svg" alt="">
  </div>
  <div class="no">Form No: <b>ND-<?= str_pad((string)$d['id'], 5, '0', STR_PAD_LEFT) ?></b> · Talep tarihi: <?= date('d.m.Y H:i', strtotime($d['olusturma'])) ?></div>

  <table>
    <tr><td colspan="2" class="baslik">NÖBETİNİ DEVREDEN (TALEP EDEN)</td></tr>
    <tr><th>Adı Soyadı</th><td><?= e($d['talep_ad']) ?></td></tr>
    <tr><th>Görevi</th><td><?= e(gorunen_unvan_metin($d['talep_unvan'])) ?></td></tr>
    <tr><th>Devredilen nöbet</th><td><?= tarih($d['tarih']) ?> <?= GUN_ADI[(int)date('w', strtotime($d['tarih']))] ?> · <?= e(nobet_etiket($d['sayfa'], (int)$d['sutun'])) ?></td></tr>
  </table>
  <table>
    <tr><td colspan="2" class="baslik">NÖBETİ DEVRALAN</td></tr>
    <tr><th>Adı Soyadı</th><td><?= e($d['karsi_ad']) ?></td></tr>
    <tr><th>Görevi</th><td><?= e(gorunen_unvan_metin($d['karsi_unvan'])) ?></td></tr>
    <tr><th>Karşılığında verilen nöbet</th><td><?= $d['k_tarih'] ? tarih($d['k_tarih']) . ' ' . GUN_ADI[(int)date('w', strtotime($d['k_tarih']))] . ' · ' . e(nobet_etiket($d['k_sayfa'], (int)$d['k_sutun'])) : 'Yok (nöbet devri)' ?></td></tr>
    <tr><th>Kabul</th><td><?= $d['karsi_zaman'] ? 'Elektronik olarak kabul edildi · ' . date('d.m.Y H:i', strtotime($d['karsi_zaman'])) : ($d['durum'] === 'karsi_reddetti' ? 'Kabul edilmedi' : 'Bekleniyor') ?></td></tr>
  </table>
  <table>
    <tr><td colspan="2" class="baslik">MAZERET</td></tr>
    <tr><td colspan="2" style="min-height:22mm;height:22mm"><?= nl2br(e($d['mazeret'])) ?></td></tr>
  </table>
  <table>
    <tr><td colspan="2" class="baslik">BAŞŞOFÖR ONAYI</td></tr>
    <tr><th>Karar</th><td><b><?= e($durumYazi) ?></b></td></tr>
    <tr><th>Karar veren</th><td><?= e($d['onaylayan'] ?: '—') ?></td></tr>
    <tr><th>Karar tarihi</th><td><?= $d['karar_zaman'] ? date('d.m.Y H:i', strtotime($d['karar_zaman'])) : '—' ?></td></tr>
    <?php if ($d['karar_not']): ?><tr><th>Not</th><td><?= e($d['karar_not']) ?></td></tr><?php endif; ?>
  </table>
  <div class="sonuc <?= $onayli ? 'ok' : (in_array($d['durum'], ['reddedildi', 'karsi_reddetti', 'iptal'], true) ? 'red' : 'bek') ?>"><?= e($durumYazi) ?></div>

  <div class="imzalar">
    <div>Nöbetini devreden<br><b><?= e($d['talep_ad']) ?></b><br>İmza</div>
    <div>Nöbeti devralan<br><b><?= e($d['karsi_ad']) ?></b><br>İmza</div>
    <div>Başşoför<br><b><?= e($d['onaylayan'] ?: 'Ahmet Yılmaz') ?></b><br>İmza</div>
  </div>
  <div class="dip">Bu form DDH Nakil Şoför ve Araç Otomasyonu üzerinden elektronik olarak oluşturulmuştur · <?= date('d.m.Y H:i') ?></div>
</div>
</body></html>
