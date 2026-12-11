<?php
// Kapatma: Yönetici + Yrd. Ambulans Sürücüsü · Salt okuma (arşiv inceleme): Hastane Yöneticisi / Başhekim Yardımcısı
giris_gerek();
if (!yetki_defter() && !izleyici()) { http_response_code(403); exit('Bu sayfa için yetkiniz bulunmuyor.'); }
const DEFTER_AY = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
const DEFTER_KAPATANLAR = [
    'Mehmet Demir' => 'Mehmet Demir',
    'Ahmet Yılmaz' => 'Ahmet Yılmaz',
    'Emre Şahin' => 'Emre Şahin',
    'Can Kaya' => 'Can Kaya',
];
function defter_donem_baslik(string $donem): string {
    $g = donem_gunler($donem);
    [$y1, $a1] = [(int)date('Y', strtotime($g[0])), (int)date('n', strtotime($g[0]))];
    [$y2, $a2] = [(int)date('Y', strtotime(end($g))), (int)date('n', strtotime(end($g)))];
    return DEFTER_AY[$a1] . ($y1 !== $y2 ? " $y1" : '') . ' – ' . DEFTER_AY[$a2] . " $y2 Dönemi";
}
function defter_tutar($n): string {
    $f = round((float)$n, 2);
    return ($f == (int)$f) ? sayi($f) : para($f);
}
function defter_arac_cumle(array $a): string {
    $tip = (($a['tur'] ?? '') === 'ambulans' || stripos((string)($a['gorev_yeri'] ?? ''), 'ambulans') !== false) ? 'ambulans' : 'hizmet aracı';
    return $a['plaka'] . " plakalı $tip, 1 ayda " . sayi($a['km']) . ' KM yol gidip, ' . defter_tutar($a['tutar']) . ' TL yakıt sarf etmiştir.';
}

// ---- Kayıtlı defteri PDF / A4 Tutanak görünümünde aç ----
if (isset($_GET['incele'])) {
    $dk = one('SELECT * FROM defter_kapatma WHERE id=?', [(int)$_GET['incele']]);
    if (!$dk) { http_response_code(404); exit('Defter kaydı bulunamadı.'); }
    $veri = json_decode($dk['veri_json'], true) ?: [];
    $anaGrup = array_filter($veri, fn($x) => !empty($x['oncelikli']));
    $ekGrup = array_filter($veri, fn($x) => empty($x['oncelikli']));
    $otoYazdir = !empty($_GET['yazdir']);
    ?><!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Defter Kapatma Tutanağı · <?= e(defter_donem_baslik($dk['donem'])) ?></title>
<style>
@page{size:A4 portrait;margin:7.5mm 10mm}
*{box-sizing:border-box}
body{font:9.5pt/1.32 Inter,Arial,Helvetica,sans-serif;color:#0f172a;margin:0;background:#e2e8f0}
.ust-cubuk{max-width:210mm;margin:10px auto;display:flex;justify-content:space-between;align-items:center;gap:10px;padding:0 4px}
.ubtn{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:10px;font:700 9.5pt Inter,Arial,sans-serif;text-decoration:none;border:0;cursor:pointer}
.ubtn.ana{background:#0a4f8f;color:#fff}.ubtn.geri{background:#fff;color:#1e293b;border:1px solid #cbd5e1}
.sayfa{background:#fff;width:210mm;margin:0 auto 20px;padding:9mm 11mm;position:relative;box-shadow:0 8px 30px rgba(0,0,0,.15)}
.filigran{position:absolute;left:50%;top:52%;width:110mm;transform:translate(-50%,-50%);opacity:.05;pointer-events:none}
.antet{display:grid;grid-template-columns:17mm 1fr 46mm;align-items:center;gap:3mm;padding-bottom:2.2mm;margin-bottom:3mm;border-bottom:1.8pt solid #0a3d6b;box-shadow:0 1.6pt 0 #c8102e}
.antet img{width:16.5mm;height:16.5mm;object-fit:contain}
.antet-orta{text-align:center;line-height:1.2}
.antet-orta span{display:block;font-size:7.6pt;font-weight:700;letter-spacing:.05em;color:#1e293b}
.antet-orta h1{font-size:10.2pt;font-weight:800;color:#0a3d6b;margin:1mm 0 .4mm}
.antet-orta small{font-size:7.4pt;color:#475569;font-weight:600}
.meta{border:.6pt solid #cbd5e1;border-radius:1.8mm;padding:1.4mm 2mm;background:#f8fafc;font-size:6.9pt;display:grid;gap:.6mm}
.meta div{display:flex;justify-content:space-between;gap:2mm;border-bottom:.4pt dashed #e2e8f0;padding-bottom:.3mm}
.meta div:last-child{border-bottom:0;padding-bottom:0}.meta span{color:#64748b}
.ozet{display:grid;grid-template-columns:repeat(4,1fr);gap:2.5mm;margin-bottom:3mm}
.ozet div{border:.6pt solid #cbd5e1;border-top:2pt solid #0a4f8f;border-radius:1.8mm;padding:1.5mm 2.5mm;text-align:center;background:#f8fafc}
.ozet b{display:block;font-size:10.5pt;color:#0a3d6b;line-height:1.15}.ozet span{font-size:6.5pt;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.04em}
h2{font-size:8.2pt;text-transform:uppercase;letter-spacing:.05em;color:#0a3d6b;border-left:2.2pt solid #c8102e;padding-left:2mm;margin:2.8mm 0 1.4mm}
table{width:100%;border-collapse:collapse;margin-bottom:2mm;font-variant-numeric:tabular-nums}
th{background:#0a3d6b;color:#fff;font-size:6.9pt;font-weight:700;padding:1.1mm 1.5mm;border:.5pt solid #0a3d6b;text-align:left;white-space:nowrap}
td{font-size:7.4pt;padding:1mm 1.5mm;border:.5pt solid #cbd5e1;vertical-align:middle;line-height:1.2}
tr.veri-satir td{background:#fff;border-bottom:.4pt dashed #cbd5e1}
tr.yorum-satir td{background:#f4f8fc;color:#1e3a5f;font-size:7pt;padding:.7mm 2mm .85mm;border-top:0;border-bottom:.7pt solid #94a3b8;line-height:1.18}
tr.yorum-satir b{color:#0a3d6b}
tr.top td{background:#e8eff7;font-weight:800;color:#0a3d6b;border-top:1pt solid #0a3d6b;padding:1.1mm 1.5mm;font-size:7.3pt}
.sag{text-align:right}.orta{text-align:center}
.not-kutu{border:.6pt solid #cbd5e1;border-radius:1.8mm;padding:1.6mm 2.5mm;background:#f8fafc;font-size:7.4pt;margin-top:2mm}
.imzalar{display:grid;grid-template-columns:1fr 1fr;gap:12mm;margin-top:4mm;page-break-inside:avoid}
.imzalar div{border:.6pt solid #cbd5e1;border-radius:1.8mm;padding:1.8mm 3.5mm 2mm;text-align:center;background:rgba(255,255,255,.92)}
.imzalar span{display:block;font-size:6.9pt;font-weight:700;text-transform:uppercase;color:#334155;margin-bottom:.6mm}
.imzalar b{display:block;font-size:8.5pt;color:#0f172a}
.imzalar em{display:block;font-style:normal;font-size:7pt;color:#475569;margin-bottom:5.5mm}
.imzalar small{display:block;border-top:.6pt solid #64748b;padding-top:.8mm;font-size:6.6pt;color:#475569}
.dip{margin-top:3mm;padding-top:1.4mm;border-top:.5pt solid #cbd5e1;text-align:center;font-size:6.6pt;color:#64748b}
@media print{
  html,body{background:#fff;height:auto}
  .ust-cubuk{display:none!important}
  .sayfa{margin:0;padding:0;width:auto;box-shadow:none;page-break-inside:avoid;break-inside:avoid}
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
@media (max-width:820px){.sayfa{width:auto;margin:8px;padding:12px}.antet{grid-template-columns:1fr;text-align:center}.antet img{margin:0 auto}.ozet{grid-template-columns:1fr 1fr}}
</style></head><body>
<div class="ust-cubuk">
  <a class="ubtn geri" href="<?= e(url('defter', ['d' => $dk['donem']])) ?>">‹ Defter Kapatma'ya Dön</a>
  <button class="ubtn ana" onclick="window.print()">🖨️ Yazdır / PDF Olarak Kaydet</button>
</div>
<div class="sayfa">
  <img class="filigran" src="<?= BASE ?>/assets/ikon.svg" alt="">
  <header class="antet">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu">
    <div class="antet-orta">
      <span>T.C.</span><span>SAĞLIK BAKANLIĞI</span><span>ÖRNEK DEVLET HASTANESİ</span>
      <h1>AYLIK ARAÇ KM VE YAKIT DEFTER KAPATMA TUTANAĞI</h1>
      <small><?= e(defter_donem_baslik($dk['donem'])) ?> (<?= tarih($dk['bas']) ?> – <?= tarih($dk['bit']) ?>)</small>
    </div>
    <div class="meta">
      <div><span>Tutanak No</span><b>DK-<?= str_pad((string)$dk['id'], 4, '0', STR_PAD_LEFT) ?></b></div>
      <div><span>Dönem</span><b><?= tarih($dk['bas']) ?>–<?= tarih($dk['bit']) ?></b></div>
      <div><span>Kapanış</span><b><?= date('d.m.Y H:i', strtotime($dk['olusturma'])) ?></b></div>
      <div><span>Araç Sayısı</span><b><?= (int)$dk['arac_sayisi'] ?> Araç</b></div>
    </div>
  </header>

  <section class="ozet">
    <div><b><?= sayi($dk['toplam_km']) ?> KM</b><span>Toplam Yapılan Yol</span></div>
    <div><b><?= para($dk['toplam_litre']) ?> LT</b><span>Harcanan Yakıt</span></div>
    <div><b><?= para($dk['toplam_tutar']) ?> TL</b><span>Yakıt Tutarı</span></div>
    <div><b><?= $dk['toplam_km'] > 0 ? para($dk['toplam_litre'] / $dk['toplam_km'] * 100) : '0,00' ?> LT</b><span>100 KM Ortalama</span></div>
  </section>

  <?php foreach ([['1. Nakil Ambulansları ve Evde Bakım Araçları', $anaGrup], ['2. Diğer Hizmet Araçları', $ekGrup]] as [$baslik, $grup]): if (!$grup) continue; ?>
  <h2><?= e($baslik) ?></h2>
  <table>
    <thead>
      <tr><th>Plaka / Birim</th><th class="sag">İlk KM</th><th class="sag">Son KM</th><th class="sag">Yapılan KM</th><th class="orta">Görev</th><th class="sag">Yakıt (LT)</th><th class="sag">Tutar (TL)</th><th class="sag">LT/100km</th><th>Arıza / Servis</th></tr>
    </thead>
    <tbody>
      <?php $gKm = 0; $gLt = 0; $gTl = 0; $gGrv = 0; foreach ($grup as $a):
        $gKm += $a['km']; $gLt += $a['litre']; $gTl += $a['tutar']; $gGrv += $a['gorev']; ?>
      <tr class="veri-satir">
        <td><b><?= e($a['plaka']) ?></b> <small style="color:#475569">· <?= e($a['gorev_yeri'] . ' (' . $a['marka_model'] . ')') ?></small></td>
        <td class="sag"><?= $a['ilk_km'] ? sayi($a['ilk_km']) : '—' ?></td>
        <td class="sag"><?= $a['son_km'] ? sayi($a['son_km']) : '—' ?></td>
        <td class="sag"><b><?= sayi($a['km']) ?></b></td>
        <td class="orta"><?= (int)$a['gorev'] ?></td>
        <td class="sag"><?= para($a['litre']) ?></td>
        <td class="sag"><?= para($a['tutar']) ?></td>
        <td class="sag"><?= $a['km'] > 0 ? para($a['litre'] / $a['km'] * 100) : '—' ?></td>
        <td><?= $a['ariza_sayi'] > 0 ? ((int)$a['ariza_sayi'] . ' kayıt' . ($a['servis_gun'] > 0 ? ' (' . (int)$a['servis_gun'] . ' gün servis)' : '')) : 'Yok' ?></td>
      </tr>
      <tr class="yorum-satir">
        <td colspan="9">↳ <?= e(defter_arac_cumle($a)) ?></td>
      </tr>
      <?php endforeach; ?>
      <tr class="top">
        <td>ALT TOPLAM (<?= count($grup) ?> Araç)</td><td></td><td></td>
        <td class="sag"><?= sayi($gKm) ?> KM</td>
        <td class="orta"><?= $gGrv ?></td>
        <td class="sag"><?= para($gLt) ?> LT</td>
        <td class="sag"><?= para($gTl) ?> TL</td>
        <td class="sag"><?= $gKm > 0 ? para($gLt / $gKm * 100) : '—' ?></td>
        <td></td>
      </tr>
    </tbody>
  </table>
  <?php endforeach; ?>

  <?php if (!empty($dk['notlar'])): ?>
  <div class="not-kutu"><b>Dönem Kapanış Notu:</b> <?= nl2br(e($dk['notlar'])) ?></div>
  <?php endif; ?>

  <div class="imzalar">
    <div><span>Defteri Kontrol Eden ve Kapatan</span><b><?= e($dk['onaylayan_ad']) ?></b><em><?= $dk['onaylayan_ad'] === 'Ahmet Yılmaz' ? 'Başşoför' : 'Ambulans Sürücüsü' ?></em><small>İmza</small></div>
    <div><span>Kontrol Eden / Onaylayan</span><b>Ahmet Yılmaz</b><em>Başşoför</em><small>İmza</small></div>
  </div>
  <div class="dip">Bu tutanak <?= date('d.m.Y H:i', strtotime($dk['olusturma'])) ?> tarihinde elektronik ortamda onaylanarak kapatılmıştır. Dijital kopyası sistem arşivinde saklanmaktadır.</div>
</div>
<?php if ($otoYazdir): ?><script>window.addEventListener('load',()=>setTimeout(()=>window.print(),250));</script><?php endif; ?>
</body></html><?php
    exit;
}

// ---- Dönem Hesaplama ----
$donem = donem_gecerli($_GET['d'] ?? '') ? $_GET['d'] : donem_simdi();
$gunler = donem_gunler($donem);
[$bas, $bit] = [$gunler[0], end($gunler)];

$araclarHam = all('SELECT * FROM arac ORDER BY sira');
$gorevler = all('SELECT g.*, k.ad_soyad AS sofor FROM gorev g LEFT JOIN kullanici k ON k.id=g.sofor_id WHERE g.tarih BETWEEN ? AND ? ORDER BY g.tarih, g.id', [$bas, $bit]);
$arizalar = all("SELECT z.*, f.ad AS firma FROM ariza z LEFT JOIN firma f ON f.id=z.firma_id WHERE date(z.olusturma) BETWEEN ? AND ? ORDER BY z.olusturma", [$bas, $bit]);

$gorevByArac = []; foreach ($gorevler as $g) $gorevByArac[$g['arac_id']][] = $g;
$arizaByArac = []; foreach ($arizalar as $z) $arizaByArac[$z['arac_id']][] = $z;

$hesap = [];
$eksikSayisi = 0;
foreach ($araclarHam as $a) {
    $gl = $gorevByArac[$a['id']] ?? [];
    $zl = $arizaByArac[$a['id']] ?? [];
    $ilkKm = null; $sonKm = null; $topKm = 0; $topLt = 0.0; $topTl = 0.0; $grvSay = 0; $mztSay = 0;
    foreach ($gl as $g) {
        if ((int)$g['eksik'] === 1) $eksikSayisi++;
        if ($ilkKm === null || $g['cikis_km'] < $ilkKm) $ilkKm = (int)$g['cikis_km'];
        if ($sonKm === null || $g['donus_km'] > $sonKm) $sonKm = (int)$g['donus_km'];
        $topKm += max(0, (int)$g['donus_km'] - (int)$g['cikis_km']);
        $topLt += (float)$g['yakit_litre'];
        $topTl += (float)$g['yakit_tutar'];
        if (str_starts_with((string)$g['aciklama'], '⛽')) $mztSay++; else $grvSay++;
    }
    $srvGun = 0;
    foreach ($zl as $z) {
        if ($z['servise_giris'] && ($z['gercek_cikis'] || in_array($z['durum'], ['serviste', 'parca_bekliyor'], true))) {
            $srvGun += max(0, (int)round((strtotime($z['gercek_cikis'] ?: date('Y-m-d')) - strtotime($z['servise_giris'])) / 86400));
        }
    }
    $oncelikli = $a['tur'] === 'ambulans' || stripos((string)$a['gorev_yeri'], 'evde') !== false;
    $hesap[] = [
        'id' => (int)$a['id'],
        'plaka' => $a['plaka'],
        'tur' => $a['tur'],
        'marka_model' => trim($a['marka'] . ' ' . $a['model']),
        'gorev_yeri' => $a['gorev_yeri'] ?: '',
        'oncelikli' => $oncelikli,
        'ilk_km' => $ilkKm,
        'son_km' => $sonKm,
        'guncel_km' => (int)$a['guncel_km'],
        'km' => $topKm,
        'gorev' => $grvSay,
        'mazot_alim' => $mztSay,
        'litre' => round($topLt, 2),
        'tutar' => round($topTl, 2),
        'ariza_sayi' => count($zl),
        'servis_gun' => $srvGun,
        'hareketler' => $gl,
        'arizalar' => $zl,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'sil' && admin()) {
    $silId = (int)($_POST['id'] ?? 0);
    $dkSil = one('SELECT * FROM defter_kapatma WHERE id=?', [$silId]);
    if ($dkSil) {
        q('DELETE FROM defter_kapatma WHERE id=?', [$silId]);
        if ((ben()['kullanici_adi'] ?? '') !== 'cankaya') logla("Defter kapatma kaydı silindi: {$dkSil['donem']}");
        flash(defter_donem_baslik($dkSil['donem']) . ' defter kapatma kaydı silindi.');
    }
    git('defter', ['d' => $donem]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'kapat' && yetki_defter()) {
    if (empty($_POST['onay_kutusu'])) {
        flash('Defteri kapatmak için araç hesaplarını kontrol ettiğinizi onaylayın.', 'hata');
        git('defter', ['d' => $donem]);
    }
    $kayitVeri = array_map(function ($x) {
        unset($x['hareketler'], $x['arizalar']);
        return $x;
    }, $hesap);
    $topKm = array_sum(array_column($kayitVeri, 'km'));
    $topLt = array_sum(array_column($kayitVeri, 'litre'));
    $topTl = array_sum(array_column($kayitVeri, 'tutar'));
    $notlar = mb_substr(trim($_POST['notlar'] ?? ''), 0, 500) ?: null;
    $secilenKapatan = $_POST['kapatan'] ?? '';
    $onayAd = isset(DEFTER_KAPATANLAR[$secilenKapatan]) ? $secilenKapatan : 'Mehmet Demir';
    q('INSERT INTO defter_kapatma(donem,bas,bit,toplam_km,toplam_litre,toplam_tutar,arac_sayisi,veri_json,notlar,onaylayan_id,onaylayan_ad,olusturma)
       VALUES(?,?,?,?,?,?,?,?,?,?,?,?)
       ON CONFLICT(donem) DO UPDATE SET bas=excluded.bas, bit=excluded.bit, toplam_km=excluded.toplam_km, toplam_litre=excluded.toplam_litre,
       toplam_tutar=excluded.toplam_tutar, arac_sayisi=excluded.arac_sayisi, veri_json=excluded.veri_json, notlar=excluded.notlar,
       onaylayan_id=excluded.onaylayan_id, onaylayan_ad=excluded.onaylayan_ad, olusturma=excluded.olusturma',
       [$donem, $bas, $bit, $topKm, $topLt, $topTl, count($kayitVeri), json_encode($kayitVeri, JSON_UNESCAPED_UNICODE), $notlar, ben()['id'], $onayAd, date('Y-m-d H:i:s')]);
    $dkId = (int)val('SELECT id FROM defter_kapatma WHERE donem=?', [$donem]);
    if ((ben()['kullanici_adi'] ?? '') !== 'cankaya') logla("Defter kapatıldı: $donem ($onayAd · $topKm km / $topLt LT)");
    git('defter', ['d' => $donem, 'kapandi' => $dkId]);
}

$mevcutKapali = one('SELECT * FROM defter_kapatma WHERE donem=?', [$donem]);
$arsiv = all('SELECT id, donem, bas, bit, toplam_km, toplam_litre, toplam_tutar, arac_sayisi, onaylayan_ad, olusturma FROM defter_kapatma ORDER BY donem DESC');
$T = [
    'km' => array_sum(array_column($hesap, 'km')),
    'lt' => array_sum(array_column($hesap, 'litre')),
    'tl' => array_sum(array_column($hesap, 'tutar')),
    'grv' => array_sum(array_column($hesap, 'gorev')),
];
ust(izleyici() ? 'Kapatılan Defterler' : 'Defter Kapatma', 'defter');
?>
<?php if (izleyici()): ?>
<h1>📒 Kapatılan Dönem Defterleri</h1>
<p class="bilgi">Onaylanarak kapatılmış aylık araç KM ve yakıt defter tutanaklarını buradan inceleyebilir veya PDF / A4 olarak yazdırabilirsiniz.</p>
<?php else: ?>
<h1>📒 Aylık Defter Kapatma</h1>
<p class="bilgi">Nöbet döngüsü sonlarında (ayın 15'i – 14'ü arası 30 günlük dönem) her aracın yaptığı toplam KM, harcadığı yakıt (LT / TL) ve servis işlemlerini buradan kontrol edip dönem defterini kapatabilirsiniz. Kapatılan defterler aşağıda dijital PDF/tutanak arşivinde saklanır.</p>

<?php if (!empty($_GET['kapandi']) && $mevcutKapali): ?>
<div class="defter-uyari" role="alert">
  <div class="du-ikon">📕</div>
  <div class="du-metin">
    <strong>1 AYLIK DEFTER KAPATILDI. LÜTFEN YAZDIRIP DOSYAYA KOYUNUZ.</strong>
    <span><?= e(defter_donem_baslik($donem)) ?> (<?= tarih($bas) ?> – <?= tarih($bit) ?>) defteri onaylanarak arşive kaydedildi. Kağıt kullanmadan incelemek isterseniz dijital tutanak görünümünü açabilirsiniz.</span>
  </div>
  <div class="du-eylem">
    <a class="btn kirmizi-btn" href="<?= e(url('defter', ['incele' => $mevcutKapali['id'], 'yazdir' => 1])) ?>" target="_blank">🖨️ Defteri Yazdır / PDF Kaydet</a>
    <a class="btn ikincil" href="<?= e(url('defter', ['incele' => $mevcutKapali['id']])) ?>" target="_blank">📄 Dijital PDF İncele</a>
  </div>
</div>
<?php endif; ?>

<div class="donem-sec" style="margin-bottom:14px">
  <a class="btn kucuk ikincil" href="<?= e(url('defter', ['d' => donem_kaydir($donem, -1)])) ?>">‹ Önceki Dönem</a>
  <div>
    <b><?= e(defter_donem_baslik($donem)) ?></b>
    <small style="display:block;text-align:center"><?= tarih($bas) ?> – <?= tarih($bit) ?></small>
  </div>
  <a class="btn kucuk ikincil" href="<?= e(url('defter', ['d' => donem_kaydir($donem, 1)])) ?>">Sonraki Dönem ›</a>
</div>

<?php if ($mevcutKapali && empty($_GET['kapandi'])): ?>
<div class="vekalet-bant vb-yesil">
  ✅ <div style="flex:1">Bu dönemin defteri <b><?= date('d.m.Y H:i', strtotime($mevcutKapali['olusturma'])) ?></b> tarihinde <b><?= e($mevcutKapali['onaylayan_ad']) ?></b> tarafından kapatılmıştır.</div>
  <div class="satir-ici">
    <a class="btn kucuk" href="<?= e(url('defter', ['incele' => $mevcutKapali['id'], 'yazdir' => 1])) ?>" target="_blank">🖨️ Yazdır</a>
    <a class="btn kucuk ikincil" href="<?= e(url('defter', ['incele' => $mevcutKapali['id']])) ?>" target="_blank">📄 PDF Görünümü</a>
  </div>
</div>
<?php endif; ?>

<?php if ($eksikSayisi > 0): ?>
<div class="uyari">⚠️ Bu dönemde <b><?= $eksikSayisi ?> adet tamamlanmamış eksik KM kaydı</b> bulunuyor. Defteri kapatmadan önce <a href="<?= url('gorev') ?>">Görev / KM</a> sayfasından kontrol etmeniz önerilir.</div>
<?php endif; ?>

<section class="kpi" style="margin-bottom:18px">
  <div><b><?= sayi($T['km']) ?> KM</b>dönem toplam yol</div>
  <div><b><?= para($T['lt']) ?> LT</b>harcanan yakıt</div>
  <div><b><?= para($T['tl']) ?> TL</b>yakıt tutarı</div>
  <div><b><?= $T['grv'] ?></b>kayıtlı görev</div>
</section>

<?php
$anaAraclar = array_filter($hesap, fn($x) => $x['oncelikli']);
$digerAraclar = array_filter($hesap, fn($x) => !$x['oncelikli']);
foreach ([['🚑 Nakil Ambulansları ve Evde Bakım Araçları', $anaAraclar], ['🚐 Diğer Hizmet Araçları', $digerAraclar]] as [$grupBaslik, $grupListe]):
  if (!$grupListe) continue; ?>
<h2><?= e($grupBaslik) ?></h2>
<div class="defter-kartlar">
  <?php foreach ($grupListe as $a): ?>
  <article class="kutu defter-arac <?= $a['oncelikli'] ? 'da-oncelik' : '' ?>">
    <header class="da-ust">
      <div>
        <span class="plaka" style="font-size:1rem;padding:4px 8px"><?= e($a['plaka']) ?></span>
        <small style="display:block;margin-top:4px"><?= e($a['gorev_yeri'] . ' · ' . $a['marka_model']) ?></small>
      </div>
      <div class="da-km-etiket">
        <b><?= sayi($a['km']) ?> KM</b>
        <small><?= $a['ilk_km'] ? sayi($a['ilk_km']) . ' → ' . sayi($a['son_km']) : 'Kayıt yok (Güncel: ' . sayi($a['guncel_km']) . ')' ?></small>
      </div>
    </header>
    <div class="da-sayilar">
      <div><span>Görev</span><b><?= $a['gorev'] ?></b></div>
      <div><span>Harcanan Yakıt</span><b><?= para($a['litre']) ?> LT</b></div>
      <div><span>Yakıt Tutarı</span><b><?= para($a['tutar']) ?> TL</b></div>
      <div><span>100 km Ort.</span><b><?= $a['km'] > 0 ? para($a['litre'] / $a['km'] * 100) . ' LT' : '—' ?></b></div>
      <div><span>Arıza / Servis</span><b><?= $a['ariza_sayi'] ? $a['ariza_sayi'] . ' (' . $a['servis_gun'] . ' gün)' : 'Yok' ?></b></div>
    </div>
    <p class="da-cumle">📌 <?= e(defter_arac_cumle($a)) ?></p>
    <?php if ($a['hareketler'] || $a['arizalar']): ?>
    <details style="margin-top:8px"><summary style="font-size:.82rem;color:var(--ana)">Bu ayki hareket ve servis dökümünü gör (<?= count($a['hareketler']) ?> kayıt)</summary>
      <?php if ($a['hareketler']): ?>
      <div class="kaydir" style="margin-top:6px"><table class="tablo" style="font-size:.8rem">
        <tr><th>Tarih</th><th>Sürücü</th><th>KM Aralığı</th><th>Yol</th><th>Yakıt</th><th>Açıklama</th></tr>
        <?php foreach ($a['hareketler'] as $h): ?>
        <tr><td><?= tarih($h['tarih']) ?></td><td><?= e($h['sofor'] ?: '—') ?></td><td><?= sayi($h['cikis_km']) ?> → <?= sayi($h['donus_km']) ?></td><td><b><?= sayi($h['donus_km'] - $h['cikis_km']) ?> KM</b></td><td><?= $h['yakit_litre'] > 0 ? para($h['yakit_litre']) . ' LT (' . para($h['yakit_tutar']) . ' TL)' : '—' ?></td><td><?= e($h['aciklama'] ?: '—') ?></td></tr>
        <?php endforeach; ?>
      </table></div>
      <?php endif; ?>
      <?php if ($a['arizalar']): ?>
      <p class="mini" style="margin:.5rem 0 0"><b>Arızalar:</b> <?php foreach ($a['arizalar'] as $zi => $z) echo ($zi ? ' · ' : '') . tarih(substr($z['olusturma'], 0, 10)) . ': ' . e($z['aciklama']) . ($z['firma'] ? ' (' . e($z['firma']) . ')' : ''); ?></p>
      <?php endif; ?>
    </details>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>

<?php if (yetki_defter()): ?>
<section class="kutu defter-onay-kutu">
  <h2 style="margin-top:0">✅ Dönem Defteri Onayı (<?= e(defter_donem_baslik($donem)) ?>)</h2>
  <?php $varsayilanKapatan = $mevcutKapali['onaylayan_ad'] ?? (isset(DEFTER_KAPATANLAR[ben()['ad_soyad'] ?? '']) ? ben()['ad_soyad'] : 'Mehmet Demir'); ?>
  <form method="post">
    <?= csrf_input() ?><input type="hidden" name="islem" value="kapat">
    <div class="defter-ust-form">
      <label class="duf-kisi">Defteri kapatan
        <select name="kapatan" required><?= secenek(DEFTER_KAPATANLAR, $varsayilanKapatan) ?></select>
      </label>
      <label class="duf-not">Kapanış notu <small>(isteğe bağlı)</small>
        <input name="notlar" maxlength="300" placeholder="Örn. Kontrol edildi, mutabık kalındı." value="<?= e($mevcutKapali['notlar'] ?? '') ?>">
      </label>
    </div>
    <label class="onay-satir">
      <input type="checkbox" name="onay_kutusu" value="1" required>
      <span>Yukarıdaki tüm araçların <b><?= tarih($bas) ?> – <?= tarih($bit) ?></b> dönemine ait KM, yakıt (LT / TL) ve servis kayıtlarını inceledim; doğruluğunu onaylıyorum.</span>
    </label>
    <button class="btn yesil-btn"><?= $mevcutKapali ? '🔄 Güncel Verilerle Defter Kapatmasını Yenile' : '📕 Dönem Defterini Onayla ve Kapat' ?></button>
  </form>
</section>
<?php endif; ?>
<?php endif; ?>

<h2>📂 Geçmiş Dönem Defter Kapatmaları (Dijital PDF Arşivi)</h2>
<div class="kutu">
  <?php if (!$arsiv): ?>
    <p class="mini" style="margin:0">Henüz kapatılmış dönem defteri bulunmuyor. İlk defteri onayladığınızda PDF / tutanak görünümü burada listelenecektir.</p>
  <?php else: ?>
    <div class="arsiv-liste">
      <?php foreach ($arsiv as $ar): ?>
      <div class="arsiv-satir">
        <div class="arsiv-sol">
          <span class="pdf-ikon">PDF</span>
          <div>
            <b><?= e(defter_donem_baslik($ar['donem'])) ?></b>
            <small><?= tarih($ar['bas']) ?> – <?= tarih($ar['bit']) ?> · <strong><?= sayi($ar['toplam_km']) ?> KM</strong> · <strong><?= para($ar['toplam_litre']) ?> LT</strong> (<?= para($ar['toplam_tutar']) ?> TL) · Kapatan: <?= e($ar['onaylayan_ad']) ?> (<?= date('d.m.Y H:i', strtotime($ar['olusturma'])) ?>)</small>
          </div>
        </div>
        <div class="arsiv-eylem">
          <a class="btn kucuk ikincil" href="<?= e(url('defter', ['incele' => $ar['id']])) ?>" target="_blank">📄 Defteri İncele</a>
          <a class="btn kucuk" href="<?= e(url('defter', ['incele' => $ar['id'], 'yazdir' => 1])) ?>" target="_blank">🖨️ Yazdır / PDF</a>
          <?php if (admin()): ?>
          <form method="post" class="satir-ici" data-onay="<?= e(defter_donem_baslik($ar['donem'])) ?> defter kaydı sistemden kalıcı olarak silinsin mi?" onsubmit="return confirm(this.dataset.onay)">
            <?= csrf_input() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int)$ar['id'] ?>">
            <button class="btn kucuk sil-btn">✕ Sil</button>
          </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php alt();
