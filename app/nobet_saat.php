<?php
/**
 * Çalışma saati hesabı — resmi çizelgedeki yönteme göre. Kişinin çalışma türüne bakılır:
 *  İşçi (TİS)  : gereken = (Pazartesi–Cumartesi günleri − resmi tatil − izin) × 7,5 saat
 *                (15.11–14.12.2026: 25 × 7,5 = 187,5 · 6 gün izinli: 142,5 · 2 gün izinli: 172,5)
 *                Her vardiyadan 1 saat yemek molası düşülür: 12 saatlik nöbet 11, 8 saatlik 7 saat.
 *  Memur (657) : haftada 40 saat, günde 8 saat, hafta sonu tatil → gereken = (Pazartesi–Cuma − tatil − izin) × 8.
 *                08–16 günü 8 saat sayılır; 12 saatlik nöbetten 1 saat yemek molası düşülür (11).
 *  Mesai usulü : (Başşoför) normal mesaisi gereken saati karşılar; ayrıca tuttuğu nöbetler eklenir.
 *  Mesaiye (Başşoför'ün yanına) gelen sürücü için mesai 8 saat sayılır.
 *  Bir günlük çalışmanın altındaki farklar ay içinde denkleşmiş sayılır (çalışılan = gereken, fazla mesai 0);
 *  fark bir gün veya daha fazlaysa gerçek saat yazılır, fazlası fazla mesai olur.
 *  Aynı kişi aynı gün aynı birimde iki çizelgede görünse de bir kez sayılır. Haftalık 45/40 saat bilgi amaçlıdır.
 */
const GUNLUK_SAAT = 7.5;
const YEMEK_MOLASI = 1.0;
/** Bir nöbetlik (12 saatlik nöbet, yemek molası düşülmüş = 11 saat) farka kadar ay içinde denkleşmiş sayılır */
const DENK_SINIR = 11.0;
const CALISMA_TURU = ['isci' => 'İşçi (TİS)', 'memur' => 'Memur (657)', 'memur_mesai' => 'Memur (657), mesai usulü', 'mesai' => 'Mesai usulü'];
/** Mesai usulü çalışanın hafta içi bu birimlerdeki günleri normal mesaisidir (gereken saatin içinde) */
const NORMAL_MESAI_BIRIM = ['mesai', 'saraykoy'];

function vardiya_saat(string $aralik): float {
    if (!preg_match('/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', $aralik, $m)) return 0;
    $bas = $m[1] * 60 + $m[2]; $bit = $m[3] * 60 + $m[4];
    if ($bit <= $bas) $bit += 1440;
    return ($bit - $bas) / 60;
}
function ayar(string $k, $d = null) { $v = val('SELECT deger FROM ayar WHERE anahtar=?', [$k]); return $v === false ? $d : $v; }
function ayar_yaz(string $k, $v): void { q('INSERT INTO ayar(anahtar,deger) VALUES(?,?) ON CONFLICT(anahtar) DO UPDATE SET deger=excluded.deger', [$k, (string)$v]); }

/** Pazar (memurda Cumartesi de) ve resmi tatil hariç günler */
function is_gunleri(array $tarihler, array $tatil = [], bool $memur = false): array {
    return array_values(array_filter($tarihler, function ($t) use ($tatil, $memur) {
        $g = (int)date('w', strtotime($t));
        return $g !== 0 && !($memur && $g === 6) && !isset($tatil[$t]);
    }));
}

/**
 * İzin süresi ve işbaşı tarihi. Pazar (memurda Cumartesi de) ve resmi tatiller izin gününden sayılmaz.
 * İşbaşı = izin bitişinden sonraki ilk iş günü (Pazar / tatil ise bir sonraki iş gününe kayar).
 * Örn. 16.11 Pzt – 22.11 Paz: 6 gün izin, işbaşı 23.11 Pzt.
 */
function izin_hesap(array $iz): array {
    $memur = in_array((string)val('SELECT calisma_turu FROM personel WHERE kisa=?', [$iz['kisa']]), ['memur', 'memur_mesai'], true);
    $tatil = array_column(all("SELECT tarih, ad FROM tatil WHERE tarih BETWEEN ? AND date(?, '+30 day')", [$iz['bas'], $iz['bit']]), 'ad', 'tarih');
    $gunler = array_map(fn($x) => date('Y-m-d', $x), range(strtotime($iz['bas']), strtotime($iz['bit']), 86400));
    $isbasi = date('Y-m-d', strtotime($iz['bit'] . ' +1 day'));
    while (!is_gunleri([$isbasi], $tatil, $memur)) $isbasi = date('Y-m-d', strtotime("$isbasi +1 day"));
    return ['gun' => count(is_gunleri($gunler, $tatil, $memur)), 'isbasi' => $isbasi];
}

function donem_saatleri(string $donem): array {
    $gunler = donem_gunler($donem);
    [$bas, $bit] = [$gunler[0], end($gunler)];
    $tatil = array_column(all('SELECT tarih, ad FROM tatil WHERE tarih BETWEEN ? AND ?', [$bas, $bit]), 'ad', 'tarih');
    $isGun = ['isci' => is_gunleri($gunler, $tatil), 'memur' => is_gunleri($gunler, $tatil, true)];
    $kisiBilgi = [];
    foreach (all('SELECT kisa, ad_soyad, calisma_turu FROM personel') as $p) $kisiBilgi[$p['kisa']] = $p;

    $nobet = []; $sayfaKisi = [];
    foreach (SAYFALAR as $sayfa => $tanim) {
        foreach (nobet_hucreler($sayfa, $gunler) as $k => $deger) {
            if ($deger === '' || $deger === BOS) continue;
            [$tarih, $si] = explode('|', $k);
            $s = $tanim['sutunlar'][$si];
            $saat = $s[3] === 'mesai' ? 8.0 : vardiya_saat($s[1]);
            foreach (explode('/', $deger) as $kisi) {
                if ($kisi === '' || $kisi === BOS) continue;
                $nobet[$kisi]["$tarih|{$s[3]}"] = ['saat' => $saat, 'birim' => $s[3], 'gece' => (bool)preg_match('/(\d{1,2}):\d{2}\s*-\s*(\d{1,2}):\d{2}/', $s[1], $gm) && (int)$gm[2] <= (int)$gm[1]];
                if (!isset($s[4])) $sayfaKisi[$sayfa][$kisi] = true;
            }
        }
    }
    $izinler = all('SELECT * FROM izin WHERE bit >= ? AND bas <= ? ORDER BY bas', [$bas, $bit]);
    $sonuc = [];
    foreach ($nobet + array_fill_keys(array_column($izinler, 'kisa'), []) as $kisi => $liste) {
        $tip = $kisiBilgi[$kisi]['calisma_turu'] ?? 'isci';
        $memur = $tip === 'memur' || $tip === 'memur_mesai';
        $mesaiUsulu = $tip === 'mesai' || $tip === 'memur_mesai';
        $gunSaat = $memur ? 8.0 : GUNLUK_SAAT;
        $gunListe = $isGun[$memur ? 'memur' : 'isci'];
        $izinGun = 0;
        foreach ($izinler as $i) if ($i['kisa'] === $kisi) $izinGun += count(array_filter($gunListe, fn($t) => $t >= $i['bas'] && $t <= $i['bit']));
        $gereken = max(0, count($gunListe) - $izinGun) * $gunSaat;
        $tur = ['gunduz' => 0, 'gece' => 0, '12' => 0, '8' => 0, 'mesai' => 0]; $net = 0.0;
        foreach ($liste as $anahtar => $v) {
            if ($v['birim'] === 'mesai') $tur['mesai']++; elseif ($v['saat'] >= 11.5) { $tur['12']++; $tur[$v['gece'] ? 'gece' : 'gunduz']++; } else $tur['8']++;
            $haftaIci = (int)date('N', strtotime(explode('|', $anahtar)[0])) <= ($memur ? 5 : 6);
            if ($mesaiUsulu && $haftaIci && in_array($v['birim'], NORMAL_MESAI_BIRIM, true)) continue;   // normal mesaisi, gereken saatin içinde
            $net += $memur ? $v['saat'] : max(0, $v['saat'] - YEMEK_MOLASI);   // memurdan yemek molası düşülmez
        }
        if ($mesaiUsulu) $net += $gereken;
        $fark = $net - $gereken;
        if (abs($fark) < DENK_SINIR) { $calisilan = $gereken; $fazla = 0.0; }
        else { $calisilan = $net; $fazla = max(0, $fark); }
        $sonuc[$kisi] = [
            'kisa' => $kisi, 'ad' => $kisiBilgi[$kisi]['ad_soyad'] ?? $kisi, 'tip' => $tip, 'mesai_usulu' => $mesaiUsulu,
            'nobet' => count($liste), 'tur' => $tur, 'izin' => $izinGun, 'gereken' => $gereken, 'sinir' => DENK_SINIR,
            'net' => $net, 'fark' => $fark, 'calisilan' => $calisilan, 'fazla' => $fazla,
            'haftalik' => $net / (count($gunler) / 7),
        ];
    }
    $sira = ['mesai' => 0, 'isci' => 1, 'memur' => 2, 'memur_mesai' => 3];
    uasort($sonuc, fn($a, $b) => $sira[$a['tip']] <=> $sira[$b['tip']] ?: strcmp($a['ad'], $b['ad']));
    return ['kisiler' => $sonuc, 'sayfaKisi' => $sayfaKisi, 'isgunu' => count($isGun['isci']), 'memurGun' => count($isGun['memur']), 'tatil' => $tatil, 'izinler' => $izinler];
}
function saat_yaz(float $s): string { return rtrim(rtrim(number_format($s, 1, ',', '.'), '0'), ','); }
