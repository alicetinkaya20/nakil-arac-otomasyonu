<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!ben()) { http_response_code(401); exit('{"hata":"giris"}'); }
$t = $_GET['t'] ?? '';
if ($t === 'nobet') {
    $sayfa = isset(SAYFALAR[$_GET['s'] ?? '']) ? $_GET['s'] : 'ambulans';
    $donem = donem_gecerli($_GET['d'] ?? '') ? $_GET['d'] : donem_simdi();
    // Sürüm tüm çizelgelerin toplamı: ambulans çizelgesi değişince bağlı evde sağlık sütunları da yenilenir
    $m = one('SELECT SUM(surum) AS surum, MAX(guncelleme) AS guncelleme, (SELECT guncelleyen FROM nobet_meta WHERE donem=? ORDER BY guncelleme DESC LIMIT 1) AS guncelleyen FROM nobet_meta WHERE donem=?', [$donem, $donem]);
    $out = ['surum' => (int)($m['surum'] ?? 0), 'kim' => 'Ahmet Yılmaz', 'zaman' => $m['guncelleme'] ? date('d.m.Y H:i', strtotime($m['guncelleme'])) : ''];
    if (($_GET['v'] ?? '') !== (string)$out['surum']) {
        $out['hucre'] = nobet_hucreler($sayfa, donem_gunler($donem));
    }
    exit(json_encode($out, JSON_UNESCAPED_UNICODE));
}
if ($t === 'log' && yetki_log()) {
    $son = (int)($_GET['son'] ?? 0);
    $filtre = $_GET['f'] ?? 'onemli';
    $kul = (int)($_GET['k'] ?? 0);
    $w = ['l.id > ?']; $p = [$son];
    if ($kul > 0) { $w[] = 'l.kullanici_id = ?'; $p[] = $kul; }
    if ($filtre === 'onemli') $w[] = "l.islem NOT LIKE 'Sayfaya geçti:%'";
    elseif ($filtre === 'giris') $w[] = "(l.islem LIKE 'Sisteme giriş%' OR l.islem LIKE 'Sistemden çıkış%' OR l.islem LIKE 'Yeni üye%')";
    elseif ($filtre === 'degisim') $w[] = "(l.islem LIKE 'Nöbet değişim%' OR l.islem LIKE 'Nöbet %')";
    elseif ($filtre === 'sayfa') $w[] = "l.islem LIKE 'Sayfaya geçti:%'";
    $rows = all('SELECT l.id, l.islem, l.zaman, k.ad_soyad, k.unvan, k.kullanici_adi FROM islem_log l LEFT JOIN kullanici k ON k.id=l.kullanici_id WHERE ' . implode(' AND ', $w) . ' ORDER BY l.id DESC LIMIT 60', $p);
    $bugun = date('Y-m-d');
    $out = array_map(function ($r) use ($bugun) {
        $m = $r['islem'];
        $tip = ['🔎', 'gri', 'Gezinme'];
        if (str_starts_with($m, 'Sisteme giriş')) $tip = ['🟢', 'yesil', 'Giriş'];
        elseif (str_starts_with($m, 'Sistemden çıkış')) $tip = ['⚪', 'gri', 'Çıkış'];
        elseif (str_contains($m, 'geri çekti') || str_contains($m, 'reddetti') || str_contains($m, 'silindi')) $tip = ['🔴', 'kirmizi', 'İptal / Ret'];
        elseif (str_starts_with($m, 'Nöbet değişim')) $tip = ['🔁', 'turkuaz', 'Nöbet Değişim'];
        elseif (str_starts_with($m, 'Arıza')) $tip = ['⚠️', 'turuncu', 'Arıza'];
        elseif (str_starts_with($m, 'Görev') || str_starts_with($m, 'Mazot') || str_starts_with($m, 'Eksik')) $tip = ['🛣️', 'mavi', 'Görev / KM'];
        elseif (str_starts_with($m, 'Defter')) $tip = ['📒', 'mor', 'Defter'];
        elseif (str_starts_with($m, 'Nöbet ') || str_starts_with($m, 'İzin')) $tip = ['📅', 'mor', 'Nöbet'];
        elseif (!str_starts_with($m, 'Sayfaya geçti:')) $tip = ['⚙️', 'mavi', 'İşlem'];
        $z = substr($r['zaman'], 0, 10) === $bugun ? 'Bugün ' . date('H:i:s', strtotime($r['zaman'])) : date('d.m.Y H:i:s', strtotime($r['zaman']));
        return [
            'id' => (int)$r['id'],
            'kim' => $r['ad_soyad'] ?: 'Sistem',
            'unvan' => gorunen_unvan_metin($r['unvan'] ?? ''),
            'islem' => $m,
            'zaman' => $z,
            'ikon' => $tip[0],
            'renk' => $tip[1],
            'kategori' => $tip[2],
        ];
    }, $rows);
    exit(json_encode(['kayitlar' => $out], JSON_UNESCAPED_UNICODE));
}
http_response_code(404);
echo '{}';
