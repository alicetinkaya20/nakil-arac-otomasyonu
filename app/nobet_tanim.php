<?php
// Nöbet çizelgeleri: her dönem ayın 15'inden sonraki ayın 14'üne kadar, başladığı ayın adıyla anılır.
// sutunlar: [grup başlığı, saat, çoklu isim (Mesai gibi "A.YILMAZ/E.YILDIZ"), birim anahtarı, bağlı sütun [çizelge, sütun]: bu sütun oradan otomatik gelir, düzenlenmez]
const SAYFALAR = [
    'ambulans' => [
        'ad' => 'Ambulans Sürücüleri',
        'baslik' => 'ÖRNEK DEVLET HASTANESİ AMBULANS SÜRÜCÜSÜ NÖBET ÇİZELGESİ',
        'sutunlar' => [
            ['Nakil Ambulansı (1) · 34 ABC 103', '09:00-21:00', false, 'ag894-gunduz'],
            ['Nakil Ambulansı (1) · 34 ABC 103', '21:00-09:00', false, 'ag894-gece'],
            ['Nakil Ambulansı (2) · 34 ABC 102', '09:00-21:00', false, 'dh347-1'],
            ['Nakil Ambulansı (2) · 34 ABC 102', '21:00-09:00', false, 'dh347-2'],
            ['DDH Evde Sağlık · 34 ABC 104', '08:00-16:00', false, 'dh075'],
            ['DDH Mesai', '08:00-18:00', true, 'mesai'],
        ],
    ],
    'evde' => [
        'ad' => 'Evde Bakım Sürücüleri',
        'baslik' => 'ÖRNEK DEVLET HASTANESİ EVDE SAĞLIK SÜRÜCÜ NÖBET ÇİZELGESİ',
        'sutunlar' => [
            ['DDH Evde Sağlık · 34 ABC 104', '08:00-16:00', false, 'dh075', ['ambulans', 4]],
            ['DDH Evde Sağlık 2 · 34 ABC 105', '09:00-21:00', false, 'aph034'],
            ['ilçe Evde Bakım', '08:00-16:00', false, 'saraykoy'],
            ['Mesai', '08:00-18:00', true, 'mesai', ['ambulans', 5]],
        ],
    ],
];
const BOS = '*****';
const SURUCU_GRUP = ['ambulans' => 'Ambulans Sürücüsü', 'surucu' => 'Sürücü'];
/** Ambulans kullanılan birimler: buraya sadece "Ambulans Sürücüsü" grubu yazılabilir. Mesai, ABC 105 ve ilçe herkese açık. */
const AMBULANS_BIRIM = ['ag894-gunduz', 'ag894-gece', 'dh347-1', 'dh347-2', 'dh075'];

/** Çizelgenin hücreleri; bağlı sütunlar (ör. evde sağlık ABC 104 ve Mesai) ambulans çizelgesinden gelir. */
function nobet_hucreler(string $sayfa, array $gunler): array {
    $tum = [];
    foreach (all('SELECT sayfa, tarih, sutun, deger FROM nobet_hucre WHERE tarih BETWEEN ? AND ?', [$gunler[0], end($gunler)]) as $r) $tum[$r['sayfa']][$r['tarih'] . '|' . $r['sutun']] = $r['deger'];
    $h = [];
    foreach (SAYFALAR[$sayfa]['sutunlar'] as $si => $s) {
        [$kay, $ks] = isset($s[4]) ? $s[4] : [$sayfa, $si];
        foreach ($gunler as $t) $h["$t|$si"] = $tum[$kay]["$t|$ks"] ?? '';
    }
    return $h;
}

/** Bugünü içeren dönemin anahtarı (YYYY-MM = başladığı ay) */
function donem_simdi(): string { return (int)date('j') >= 15 ? date('Y-m') : date('Y-m', strtotime('first day of last month')); }
function donem_gecerli(string $d): bool { return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $d); }
function donem_kaydir(string $d, int $n): string { return date('Y-m', strtotime("$d-01 $n month")); }
function donem_gunler(string $d): array {
    $bas = new DateTime("$d-15"); $bit = (clone $bas)->modify('+1 month')->modify('-1 day');
    $g = []; for ($t = clone $bas; $t <= $bit; $t->modify('+1 day')) $g[] = $t->format('Y-m-d');
    return $g;
}
function donem_adi(string $d): string {
    $g = donem_gunler($d);
    return date('d.m.Y', strtotime($g[0])) . ' – ' . date('d.m.Y', strtotime(end($g)));
}
const GUN_ADI = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
