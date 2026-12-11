<?php
// Her sabah 08:00 (cron): yaklaşan vize/muayene/sigorta/kasko/bakım ve geciken servis çıkışları için başşoföre WhatsApp.
if (PHP_SAPI !== 'cli') exit;
$_SERVER['REMOTE_ADDR'] = 'cron';
session_save_path(sys_get_temp_dir());
require dirname(__DIR__) . '/app/boot.php';

$bugun = date('Y-m-d');
vekalet_bilgi();   // Başşoför izni bugün başladıysa otomatik vekâlet bildirimi gönderir
$satirlar = [];
foreach (all('SELECT b.*, a.plaka, a.guncel_km FROM belge b JOIN arac a ON a.id=b.arac_id') as $b) {
    if ($b['son_tarih']) {
        $kalan = (int)floor((strtotime($b['son_tarih']) - strtotime($bugun)) / 86400);
        if (in_array($kalan, [30, 15, 7, 1, 0], true) || ($kalan < 0 && $kalan % 7 === 0)) {
            $ad = BELGE[$b['tur']] ?? $b['tur'];
            $m = $kalan > 0 ? "$kalan gün kaldı" : ($kalan === 0 ? 'BUGÜN bitiyor' : (-$kalan) . ' gün GEÇTİ');
            $satirlar["belge-{$b['id']}-{$b['son_tarih']}-$kalan"] = "• {$b['plaka']} – $ad: " . tarih($b['son_tarih']) . " ($m)";
        }
    }
    if ($b['tur'] === 'bakim' && $b['hedef_km'] && $b['guncel_km'] >= $b['hedef_km'] - 1000) {
        $k = $b['hedef_km'] - $b['guncel_km'];
        $satirlar["bakimkm-{$b['id']}-{$b['hedef_km']}-" . ($k <= 0 ? 'gecti' : 'yakin')] = "• {$b['plaka']} – Bakım KM'si: " . sayi($b['hedef_km']) . ' (' . ($k > 0 ? sayi($k) . ' km kaldı' : 'aşıldı') . ')';
    }
}
foreach (all("SELECT z.*, a.plaka, f.ad AS firma FROM ariza z JOIN arac a ON a.id=z.arac_id LEFT JOIN firma f ON f.id=z.firma_id
    WHERE z.durum IN ('serviste','parca_bekliyor') AND z.tahmini_cikis < ?", [$bugun]) as $z) {
    $satirlar["gecikme-{$z['id']}-$bugun"] = "• {$z['plaka']} – servisten çıkış gecikti (" . ($z['firma'] ?: 'servis') . ', tahmini ' . tarih($z['tahmini_cikis']) . ')';
}
// Daha önce gönderilenleri ayıkla
$yeni = array_filter($satirlar, fn($k) => !val('SELECT 1 FROM bildirim_log WHERE anahtar=? AND durum=?', [$k, 'gonderildi']), ARRAY_FILTER_USE_KEY);
if (!$yeni) exit;
$ok = wa_gonder("🚑 DDH ARAÇ HATIRLATMA (" . date('d.m.Y') . ")\n" . implode("\n", $yeni), 'gunluk-' . $bugun);
foreach ($yeni as $k => $m) q('INSERT OR REPLACE INTO bildirim_log(anahtar,mesaj,durum,zaman) VALUES(?,?,?,?)', [$k, $m, $ok ? 'gonderildi' : 'hata', date('Y-m-d H:i:s')]);
echo count($yeni) . " hatırlatma, gönderim: " . ($ok ? 'OK' : 'yapılamadı') . "\n";
