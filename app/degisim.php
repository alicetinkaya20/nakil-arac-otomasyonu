<?php
/** Nöbet değişim yardımcıları */
const DEGISIM_DURUM = [
    'karsi_bekliyor' => 'Karşı tarafın kabulü bekleniyor',
    'onay_bekliyor'  => 'Başşoför onayı bekleniyor',
    'onaylandi'      => 'ONAYLANDI',
    'reddedildi'     => 'REDDEDİLDİ (Başşoför)',
    'karsi_reddetti' => 'Karşı taraf kabul etmedi',
    'iptal'          => 'İptal edildi',
];

/** Kullanıcının nöbet listesindeki kısa adı (personel.ad_soyad ile isim eşleşmesi) */
function kullanici_kisa(array $u): ?string {
    static $harita;
    if ($harita === null) { $harita = []; foreach (all('SELECT kisa, ad_soyad FROM personel WHERE aktif=1') as $p) $harita[kadi($p['ad_soyad'])] = $p['kisa']; }
    return $harita[kadi($u['ad_soyad'])] ?? null;
}
function nobet_etiket(string $sayfa, int $sutun): string {
    $s = SAYFALAR[$sayfa]['sutunlar'][$sutun] ?? null;
    return $s ? "{$s[0]} · {$s[1]}" : '?';
}
/** Kişinin bugünden sonraki (60 gün) nöbetleri: [sayfa|tarih|sutun => etiket] */
function gelecek_nobetler(string $kisa): array {
    $o = [];
    foreach (all("SELECT sayfa, tarih, sutun, deger FROM nobet_hucre WHERE tarih >= date('now','localtime') AND tarih <= date('now','localtime','+60 day') ORDER BY tarih, sayfa, sutun") as $r) {
        if (!in_array($kisa, explode('/', $r['deger']), true)) continue;
        $o["{$r['sayfa']}|{$r['tarih']}|{$r['sutun']}"] = date('d.m.Y', strtotime($r['tarih'])) . ' ' . GUN_ADI[(int)date('w', strtotime($r['tarih']))] . ' · ' . nobet_etiket($r['sayfa'], (int)$r['sutun']);
    }
    return $o;
}
function kisi_grup(string $kisa): string { return (string)(val('SELECT grup FROM personel WHERE kisa=?', [$kisa]) ?: 'ambulans'); }
/** "Sürücü" grubundaki kişi ambulans birimine yazılamaz */
function birime_uygun(string $kisa, string $sayfa, int $sutun): bool {
    $birim = SAYFALAR[$sayfa]['sutunlar'][$sutun][3] ?? '';
    return !in_array($birim, AMBULANS_BIRIM, true) || kisi_grup($kisa) === 'ambulans';
}
/** Hücredeki isimlerden birini değiştir (Mesai gibi "A/B" hücreler dahil) */
function hucre_degistir(string $sayfa, string $tarih, int $sutun, string $eski, string $yeni): bool {
    $v = (string)val('SELECT deger FROM nobet_hucre WHERE sayfa=? AND tarih=? AND sutun=?', [$sayfa, $tarih, $sutun]);
    $p = explode('/', $v);
    $i = array_search($eski, $p, true);
    if ($i === false) return false;
    $p[$i] = $yeni;
    q('UPDATE nobet_hucre SET deger=? WHERE sayfa=? AND tarih=? AND sutun=?', [implode('/', $p), $sayfa, $tarih, $sutun]);
    return true;
}
function donem_of(string $tarih): string { return (int)date('j', strtotime($tarih)) >= 15 ? date('Y-m', strtotime($tarih)) : date('Y-m', strtotime(date('Y-m-01', strtotime($tarih)) . ' -1 month')); }
/** Menü rozeti: bana düşen işlem sayısı */
function degisim_bekleyen(): int {
    $u = ben(); if (!$u || izleyici()) return 0;
    $n = (int)val("SELECT COUNT(*) FROM nobet_degisim WHERE durum='karsi_bekliyor' AND karsi_id=?", [$u['id']]);
    if (yetki_vekalet()) $n += (int)val("SELECT COUNT(*) FROM nobet_degisim WHERE durum='onay_bekliyor'");
    return $n;
}

/** Aracı nöbet listesine göre en son kullanan kişi (bugün ve önceki 7 gün; şimdiki kullanıcı hariç): ['id','ad'] */
function onceki_sofor(array $arac, string $tarih, int $haric): array {
    $plaka = kadi($arac['plaka']);
    $sutunlar = [];
    foreach (SAYFALAR as $sy => $tn) foreach ($tn['sutunlar'] as $si => $s) if (!isset($s[4]) && str_contains(kadi($s[0]), $plaka)) $sutunlar[] = [$sy, $si];
    if (!$sutunlar) return [];
    $kisiKul = [];
    foreach (all('SELECT * FROM kullanici WHERE aktif=1') as $u) if ($k = kullanici_kisa($u)) $kisiKul[$k] = $u;
    $haricKisa = array_search($haric, array_map(fn($u) => (int)$u['id'], $kisiKul), true);
    for ($i = 0; $i <= 7; $i++) {
        $t = date('Y-m-d', strtotime("$tarih -$i day"));
        foreach (array_reverse($sutunlar) as [$sy, $si]) {
            $v = (string)val('SELECT deger FROM nobet_hucre WHERE sayfa=? AND tarih=? AND sutun=?', [$sy, $t, $si]);
            foreach (explode('/', $v) as $k) if ($k !== '' && $k !== BOS && $k !== $haricKisa && isset($kisiKul[$k])) return ['id' => (int)$kisiKul[$k]['id'], 'ad' => $kisiKul[$k]['ad_soyad']];
        }
    }
    return [];
}
function eksik_kayit_sayisi(): int {
    $u = ben(); if (!$u || izleyici()) return 0;
    return (int)val('SELECT COUNT(*) FROM gorev WHERE eksik=1' . (admin() ? '' : ' AND sofor_id=' . (int)$u['id']));
}