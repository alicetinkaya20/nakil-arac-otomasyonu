<?php
giris_gerek();
$sayfa = isset(SAYFALAR[$_GET['s'] ?? '']) ? $_GET['s'] : 'ambulans';
$donem = donem_gecerli($_GET['d'] ?? '') ? $_GET['d'] : donem_simdi();
$tanim = SAYFALAR[$sayfa];
$gunler = donem_gunler($donem);

function meta_hazirla(string $donem, string $sayfa): array {
    $m = one('SELECT * FROM nobet_meta WHERE donem=? AND sayfa=?', [$donem, $sayfa]);
    if ($m) return $m;
    $onceki = one('SELECT ozet FROM nobet_meta WHERE sayfa=? AND donem<? ORDER BY donem DESC LIMIT 1', [$sayfa, $donem]);
    $ozet = array_map(fn($r) => [$r[0], '', '', ''], json_decode($onceki['ozet'] ?? '[]', true) ?: []);
    q('INSERT OR IGNORE INTO nobet_meta(donem,sayfa,notlar,ozet,guncelleme) VALUES(?,?,?,?,?)',
        [$donem, $sayfa, '', json_encode($ozet, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
    return one('SELECT * FROM nobet_meta WHERE donem=? AND sayfa=?', [$donem, $sayfa]);
}
function surum_artir(string $donem, string $sayfa): int {
    q('UPDATE nobet_meta SET surum=surum+1, guncelleyen=?, guncelleme=? WHERE donem=? AND sayfa=?', ['Ahmet Yılmaz', date('Y-m-d H:i:s'), $donem, $sayfa]);
    return (int)val('SELECT SUM(surum) FROM nobet_meta WHERE donem=?', [$donem]);
}
foreach (array_keys(SAYFALAR) as $sy) meta_hazirla($donem, $sy);
$meta = meta_hazirla($donem, $sayfa);
$meta['surum'] = (int)val('SELECT SUM(surum) FROM nobet_meta WHERE donem=?', [$donem]);
$personel = array_column(all('SELECT kisa, ad_soyad FROM personel WHERE aktif=1 ORDER BY sira, kisa'), 'ad_soyad', 'kisa');
// Ambulans birimlerinin kutularında sadece Ambulans Sürücüsü grubu listelenir
$ambPersonel = array_column(all("SELECT kisa, ad_soyad FROM personel WHERE aktif=1 AND grup='ambulans' ORDER BY sira, kisa"), 'ad_soyad', 'kisa');

// ---- Yönetici / Nöbet sorumlusu değişiklikleri ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    giris_gerek();
    if (!yetki_nobet()) { http_response_code(403); exit('Yetkiniz yok.'); }
    $islem = $_POST['islem'] ?? '';
    if ($islem === 'hucre') {
        $t = $_POST['tarih'] ?? ''; $s = (int)($_POST['sutun'] ?? -1);
        $deger = mb_substr(trim($_POST['deger'] ?? ''), 0, 60);
        $izinListe = in_array($tanim['sutunlar'][$s][3] ?? '', AMBULANS_BIRIM, true) ? $ambPersonel : $personel;
        $izinli = $deger === '' || $deger === BOS || !array_diff(explode('/', $deger), array_keys($izinListe));
        if (!in_array($t, $gunler, true) || !isset($tanim['sutunlar'][$s]) || isset($tanim['sutunlar'][$s][4]) || !$izinli) { http_response_code(400); exit('{"hata":"Bu kişi bu kutuya yazılamaz."}'); }
        // Aynı gün evde bakım nöbeti (ABC 105 / ilçe) olan kişi ambulans / mesai tarafına yazılamaz (ve tersi)
        $engel = cakisma_engelleri($sayfa, $s, $t);
        foreach (explode('/', $deger) as $kisi) if (isset($engel[$kisi])) {
            http_response_code(409); header('Content-Type: application/json');
            exit(json_encode(['hata' => "⛔ $kisi " . tarih($t) . " günü {$engel[$kisi]}. Bu kutuya eklenemez."], JSON_UNESCAPED_UNICODE));
        }
        q('INSERT INTO nobet_hucre(sayfa,tarih,sutun,deger) VALUES(?,?,?,?) ON CONFLICT(sayfa,tarih,sutun) DO UPDATE SET deger=excluded.deger', [$sayfa, $t, $s, $deger]);
        logla("Nöbet $sayfa $t sütun $s → $deger");
        header('Content-Type: application/json');
        exit(json_encode(['surum' => surum_artir($donem, $sayfa)]));
    }
    $gecerliTarih = fn($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST[$k] ?? '') ? $_POST[$k] : null;
    if ($islem === 'notlar') {
        q('UPDATE nobet_meta SET notlar=? WHERE donem=? AND sayfa=?', [mb_substr(trim($_POST['notlar'] ?? ''), 0, 3000), $donem, $sayfa]);
        surum_artir($donem, $sayfa); flash('Notlar kaydedildi.');
    }
    if ($islem === 'izin_ekle') {
        [$b, $s] = [$gecerliTarih('bas'), $gecerliTarih('bit')];
        if (isset($personel[$_POST['kisa'] ?? '']) && $b && $s && $s >= $b) {
            q('INSERT INTO izin(kisa,bas,bit,aciklama) VALUES(?,?,?,?)', [$_POST['kisa'], $b, $s, trim($_POST['aciklama'] ?? '') ?: 'İzin']);
            $ih = izin_hesap(['kisa' => $_POST['kisa'], 'bas' => $b, 'bit' => $s]);
            logla("İzin eklendi {$_POST['kisa']} $b-$s"); surum_artir($donem, $sayfa);
            flash("İzin eklendi: {$ih['gun']} gün (Pazar ve resmi tatiller sayılmadı). İşbaşı: " . tarih($ih['isbasi']) . ' ' . GUN_ADI[(int)date('w', strtotime($ih['isbasi']))] . '. Saatler yeniden hesaplandı.');
        } else flash('İzin için kişi ve tarihleri doğru seçin.', 'hata');
    }
    if ($islem === 'izin_sil') { q('DELETE FROM izin WHERE id=?', [(int)$_POST['id']]); surum_artir($donem, $sayfa); flash('İzin silindi.'); }
    if ($islem === 'tatil_ekle' && ($t = $gecerliTarih('tarih'))) {
        q('INSERT OR REPLACE INTO tatil(tarih,ad) VALUES(?,?)', [$t, trim($_POST['ad'] ?? '') ?: 'Resmi tatil']);
        surum_artir($donem, $sayfa); flash('Resmi tatil eklendi.');
    }
    if ($islem === 'tatil_sil') { q('DELETE FROM tatil WHERE tarih=?', [$_POST['tarih'] ?? '']); surum_artir($donem, $sayfa); flash('Tatil silindi.'); }
    if ($islem === 'grup' && isset(SURUCU_GRUP[$_POST['grup'] ?? ''])) { q('UPDATE personel SET grup=? WHERE kisa=?', [$_POST['grup'], $_POST['kisa'] ?? '']); flash('Sürücü grubu değiştirildi.'); }
    if ($islem === 'calisma_turu' && isset(CALISMA_TURU[$_POST['tur'] ?? ''])) { q('UPDATE personel SET calisma_turu=? WHERE kisa=?', [$_POST['tur'], $_POST['kisa'] ?? '']); surum_artir($donem, $sayfa); flash('Çalışma usulü değiştirildi.'); }
    if ($islem === 'personel_ekle') {
        $k = tr_buyuk(trim($_POST['kisa'] ?? '')); $ad = trim($_POST['ad_soyad'] ?? '');
        if ($k && $ad && !str_contains($k, '/')) {
            q('INSERT INTO personel(kisa,ad_soyad,sira,aktif,grup) VALUES(?,?,99,1,?) ON CONFLICT(kisa) DO UPDATE SET ad_soyad=excluded.ad_soyad, aktif=1, grup=excluded.grup', [$k, $ad, isset(SURUCU_GRUP[$_POST['grup'] ?? '']) ? $_POST['grup'] : 'ambulans']);
            flash("$k listeye eklendi.");
        }
    }
    if ($islem === 'personel_tel') {
        $tel = preg_replace('/[^\d+ ]/', '', $_POST['telefon'] ?? '');
        if (preg_match('/^0?5\d{9}$/', str_replace(' ', '', $tel))) $tel = '+90' . substr(str_replace(' ', '', $tel), -10);
        q('UPDATE personel SET telefon=? WHERE kisa=?', [trim($tel) ?: null, $_POST['kisa'] ?? '']);
        flash('Telefon kaydedildi.');
    }
    if ($islem === 'personel_cikar') { q('UPDATE personel SET aktif=0 WHERE kisa=?', [$_POST['kisa'] ?? '']); flash('Kişi seçim listesinden çıkarıldı.'); }
    git('nobet', ['s' => $sayfa, 'd' => $donem]);
}

$hucre = nobet_hucreler($sayfa, $gunler);
$hs = donem_saatleri($donem);
$buSayfa = $hs['sayfaKisi'][$sayfa] ?? [];
$ozet = array_filter($hs['kisiler'], fn($k) => isset($buSayfa[$k['kisa']]) || ($k['izin'] > 0 && $k['nobet'] === 0 && $sayfa === 'ambulans'));
const AYLAR = ['', 'OCAK', 'ŞUBAT', 'MART', 'NİSAN', 'MAYIS', 'HAZİRAN', 'TEMMUZ', 'AĞUSTOS', 'EYLÜL', 'EKİM', 'KASIM', 'ARALIK'];
$trTarih = fn($t) => (int)date('j', strtotime($t)) . ' ' . AYLAR[(int)date('n', strtotime($t))];
$otoNot = ['NOT: ' . $hs['isgunu'] . ' GÜN X 7,5 = ' . saat_yaz($hs['isgunu'] * GUNLUK_SAAT) . ' ÇALIŞMA SAATİ (Pazar ve resmi tatiller hariç).', 'MEMUR (657): ' . $hs['memurGun'] . ' GÜN X 8 = ' . saat_yaz($hs['memurGun'] * 8) . ' SAAT (haftada 40 saat, hafta sonu tatil).'];
foreach ($hs['izinler'] as $i => $iz) {
    $ih = izin_hesap($iz); $gun = $ih['gun'];
    $ad = tr_buyuk($personel[$iz['kisa']] ?? $iz['kisa']);
    $otoNot[] = 'NOT ' . ($i + 1) . ": $ad " . $trTarih($iz['bas']) . ' - ' . $trTarih($iz['bit']) . ' ' . date('Y', strtotime($iz['bit'])) . " TARİHLERİNDE $gun GÜN İZİNLİDİR" . (($iz['aciklama'] ?? 'İzin') !== 'İzin' ? ' (' . tr_buyuk($iz['aciklama']) . ')' : '')
        . ', ' . $trTarih($ih['isbasi']) . ' ' . date('Y', strtotime($ih['isbasi'])) . ' ' . tr_buyuk(GUN_ADI[(int)date('w', strtotime($ih['isbasi']))]) . ' İŞBAŞI YAPACAKTIR.';
}
foreach ($hs['tatil'] as $t => $ad) $otoNot[] = 'RESMİ TATİL: ' . date('d.m.Y', strtotime($t)) . " $ad";
$duzenle = yetki_nobet();
$bugun = date('Y-m-d');

// Grup başlıkları (colspan)
$gruplar = [];
foreach ($tanim['sutunlar'] as [$g]) { $son = array_key_last($gruplar); if ($son !== null && $gruplar[$son][0] === $g) $gruplar[$son][1]++; else $gruplar[] = [$g, 1]; }

/**
 * O gün o kutuya yazılamayacak kişiler: [kısa ad => neden]
 *  - Ambulans çizelgesindeki her kutu (nakil, ABC 104, DDH Mesai): aynı gün evde bakım nöbeti (ABC 105 / ilçe) olanlar
 *  - Evde bakım kutuları: aynı gün ambulans çizelgesinde (nakil / mesai) nöbeti olanlar
 */
function cakisma_engelleri(string $sayfa, int $sutun, string $tarih): array {
    static $gun = [];
    $evdeBakim = ['aph034' => 'ABC 105', 'saraykoy' => 'ilçe evde bakım'];
    if (!isset($gun[$tarih])) {
        $gun[$tarih] = ['evde' => [], 'amb' => []];
        foreach (all('SELECT sayfa, sutun, deger FROM nobet_hucre WHERE tarih=?', [$tarih]) as $r) {
            $s = SAYFALAR[$r['sayfa']]['sutunlar'][$r['sutun']] ?? null;
            if (!$s || isset($s[4])) continue;
            foreach (explode('/', (string)$r['deger']) as $k) {
                if ($k === '' || $k === BOS) continue;
                if (isset($evdeBakim[$s[3]])) $gun[$tarih]['evde'][$k] = $evdeBakim[$s[3]] . ' nöbetinde';
                elseif ($r['sayfa'] === 'ambulans') $gun[$tarih]['amb'][$k] = ($s[3] === 'mesai' ? 'DDH mesaide' : 'ambulans nöbetinde');
            }
        }
    }
    $birim = SAYFALAR[$sayfa]['sutunlar'][$sutun][3] ?? '';
    if ($sayfa === 'ambulans') return $gun[$tarih]['evde'];
    if (isset($evdeBakim[$birim])) return $gun[$tarih]['amb'];
    return [];
}
function hucre_html(string $deger, bool $coklu, array $personel, bool $duzenle, array $engel = []): string {
    if (!$duzenle) return '<span class="ad">' . e($deger) . '</span>';
    $parcalar = $coklu ? array_pad(explode('/', $deger), 2, '') : [$deger];
    if (!$coklu && $deger === BOS) $parcalar = [BOS];
    $h = '<span class="yazdir">' . e($deger) . '</span>';   // yazdırırken kutucuk yerine düz yazı
    foreach ($parcalar as $i => $p) {
        if ($i > 1) break;
        $h .= '<select class="nsec" aria-label="Nöbetçi">' . '<option value=""></option><option value="' . BOS . '"' . ($p === BOS ? ' selected' : '') . '>' . BOS . '</option>';
        foreach ($personel as $k => $ad) {
            // Evde bakım nöbeti olan kişi: kırmızı ve seçilemez (zaten yazılıysa seçili kalır, hücre kırmızı görünür)
            if (isset($engel[$k])) $h .= '<option value="' . e($k) . '" class="engelli"' . ($p === $k ? ' selected' : ' disabled') . ' title="' . e($engel[$k]) . '">⛔ ' . e($k) . ' – ' . e($engel[$k]) . '</option>';
            else $h .= '<option value="' . e($k) . '"' . ($p === $k ? ' selected' : '') . '>' . e($k) . '</option>';
        }
        if ($p !== '' && $p !== BOS && !isset($personel[$p])) $h .= '<option selected>' . e($p) . '</option>';
        $h .= '</select>';
    }
    return $h;
}
$kisiDetay = [];
foreach (all('SELECT kisa, ad_soyad, grup, telefon FROM personel WHERE aktif=1') as $pr) {
    $telFmt = $pr['telefon'] ? preg_replace('/^\+90(\d{3})(\d{3})(\d{2})(\d{2})$/', '0$1 $2 $3 $4', (string)$pr['telefon']) : '';
    $kisiDetay[$pr['kisa']] = ['ad' => $pr['ad_soyad'], 'grup' => SURUCU_GRUP[$pr['grup'] ?? 'ambulans'] ?? 'Ambulans Sürücüsü', 'tel' => $telFmt];
}
$sekmeAlt = [
    'ambulans' => ['🚑', 'Nakil Ambulansları · Evde Sağlık 1 · Mesai'],
    'evde' => ['🏥', 'Evde Sağlık Araçları · ilçe Evde Bakım · Mesai'],
];
ust('Nöbet Listesi', 'nobet');
?>
<style>@page { size: A4 portrait; margin: 7mm 8mm; }</style>
<div class="nobet-ust ekranda">
  <div class="nobet-gecis" role="tablist">
    <?php foreach (SAYFALAR as $k => $s): [$ik, $altYazi] = $sekmeAlt[$k] ?? ['📅', '']; ?>
    <a href="<?= url('nobet', ['s' => $k, 'd' => $donem]) ?>" class="ngecis-kart g-<?= $k ?><?= $k === $sayfa ? ' on' : '' ?>">
      <i aria-hidden="true"><?= $ik ?></i>
      <span><b><?= e($s['ad']) ?></b><small><?= e($altYazi) ?></small></span>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="donem-sec">
    <a class="btn kucuk ikincil" href="<?= url('nobet', ['s' => $sayfa, 'd' => donem_kaydir($donem, -1)]) ?>">‹ Önceki</a>
    <b><?= donem_adi($donem) ?></b>
    <a class="btn kucuk ikincil" href="<?= url('nobet', ['s' => $sayfa, 'd' => donem_kaydir($donem, 1)]) ?>">Sonraki ›</a>
  </div>
  <div class="arac-sat">
    <label class="benim">Şu adı vurgula <select id="benimAd"><option value="">— Seçin —</option><?= secenek(array_combine(array_keys($personel), array_keys($personel)), '') ?></select></label>
    <button class="btn kucuk" onclick="window.print()">🖨️ Yazdır</button>
    <?php if (date('Y-m-d') >= $gunler[0] && date('Y-m-d') <= end($gunler)): ?><a class="btn kucuk ikincil" href="#bugun">Bugüne git</a><?php endif; ?>
  </div>
  <?php if ($duzenle): ?><p class="bilgi">✏️ Düzenleme açık: kutudan ismi seçin, otomatik kaydedilir ve herkesin ekranına anında yansır.</p><?php endif; ?>
  <p class="mini" id="nobetBilgi">Son güncelleme: Ahmet Yılmaz<?= $meta['guncelleme'] ? ' · ' . date('d.m.Y H:i', strtotime($meta['guncelleme'])) : '' ?></p>
<?php if ($duzenle):
  // Dönem nöbet dağılımı (iki çizelge birlikte, aynı nöbet bir kez): gece nöbetleri ücreti farklı olduğu için eşit dağıtılsın
  $dag = [];
  foreach (SAYFALAR as $sy => $tn) foreach (nobet_hucreler($sy, $gunler) as $k => $v) {
      [$tt, $si] = explode('|', $k); $s = $tn['sutunlar'][(int)$si];
      if (isset($s[4]) || $v === '' || $v === BOS) continue;
      $gece = preg_match('/(\d{1,2}):\d{2}\s*-\s*(\d{1,2}):\d{2}/', $s[1], $m) && (int)$m[2] <= (int)$m[1];
      $tur = $s[3] === 'mesai' ? 'mesai' : ($gece ? 'gece' : (vardiya_saat($s[1]) >= 11.5 ? 'gunduz' : 'sekiz'));
      foreach (explode('/', $v) as $kisi) if ($kisi !== '' && $kisi !== BOS) $dag[$kisi]["$tt|{$s[3]}"] = $tur;
  }
  $sayim = [];
  foreach ($dag as $kisi => $l) { $c = array_count_values($l); $sayim[$kisi] = ['gunduz' => $c['gunduz'] ?? 0, 'gece' => $c['gece'] ?? 0, 'sekiz' => $c['sekiz'] ?? 0, 'mesai' => $c['mesai'] ?? 0]; $sayim[$kisi]['toplam'] = array_sum($sayim[$kisi]); }
  // Gece nöbeti tutanlar arasında ortalama, en az / en çok
  $geceler = array_filter(array_column($sayim, 'gece'));
  $ort = $geceler ? array_sum($geceler) / count($geceler) : 0;
  uasort($sayim, fn($a, $b) => $b['gece'] <=> $a['gece'] ?: $b['toplam'] <=> $a['toplam']);
  if ($sayim): ?>
  <details class="kutu nobet-sayim" id="nobetSayim" open><summary>📊 Bu dönem kim kaç nöbet tutuyor (gece / gündüz)</summary>
    <div class="kaydir"><table class="tablo">
      <tr><th>Kişi</th><th>Toplam</th><th>🌙 Gece<br><small>21:00-09:00</small></th><th>☀️ Gündüz<br><small>12 saat</small></th><th>8 saat<br><small>08-16</small></th><th>Mesai</th></tr>
      <?php foreach ($sayim as $kisi => $c): $fark = $c['gece'] && $ort ? $c['gece'] - $ort : 0; ?>
      <tr><td><b><?= e($kisi) ?></b> <small><?= e($personel[$kisi] ?? '') ?></small></td><td><b><?= $c['toplam'] ?></b></td>
        <td class="<?= $c['gece'] && $fark >= 1 ? 'fm-arti' : ($c['gece'] && $fark <= -1 ? 'fm-eksi' : '') ?>"><b><?= $c['gece'] ?: '–' ?></b></td>
        <td><?= $c['gunduz'] ?: '–' ?></td><td><?= $c['sekiz'] ?: '–' ?></td><td><?= $c['mesai'] ?: '–' ?></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?php if ($geceler): ?><p class="mini">Gece nöbeti tutanlarda ortalama <b><?= number_format($ort, 1, ',', '') ?></b> gece (en az <?= min($geceler) ?>, en çok <?= max($geceler) ?>). Ortalamadan 1 ve daha fazla <span class="fm-arti">fazla</span> / <span class="fm-eksi">az</span> olanlar renkli. Sadece yöneticiler görür.</p><?php endif; ?>
  </details>
<?php endif; endif; ?>
</div>

<div class="cizelge" id="cizelge" data-surum="<?= (int)$meta['surum'] ?>" data-api="<?= e(url('api', ['t' => 'nobet', 's' => $sayfa, 'd' => $donem])) ?>"
     data-post="<?= e(url('nobet', ['s' => $sayfa, 'd' => $donem])) ?>" data-csrf="<?= csrf() ?>" data-duzenle="<?= $duzenle ? 1 : 0 ?>"
     data-kisiler="<?= e(json_encode($kisiDetay, JSON_UNESCAPED_UNICODE)) ?>">
  <div class="baski-baslik">
    <img src="<?= BASE ?>/assets/ikon.svg" alt="" class="bl">
    <div><b><?= e($tanim['baslik']) ?></b><br><?= donem_adi($donem) ?></div>
    <img src="<?= BASE ?>/assets/ikon.svg" alt="" class="br">
  </div>
  <table class="ntablo">
    <thead>
      <tr><th rowspan="2" class="t">TARİH</th><?php foreach ($gruplar as [$g, $n]): ?><th colspan="<?= $n ?>"><?= e($g) ?></th><?php endforeach; ?></tr>
      <tr><?php foreach ($tanim['sutunlar'] as [, $saat]): ?><th class="saat"><?= e($saat) ?></th><?php endforeach; ?></tr>
    </thead>
    <tbody>
    <?php foreach ($gunler as $t): $gn = (int)date('w', strtotime($t)); $tarihTam = date('d.m.Y', strtotime($t)) . ' ' . GUN_ADI[$gn]; ?>
      <?php $tatilAd = $hs['tatil'][$t] ?? null; // Yılbaşı ve resmi tatiller hafta sonu gibi gri ?>
      <tr class="<?= in_array($gn, [0, 6], true) || $tatilAd ? 'hs' : '' ?><?= $tatilAd ? ' tatil' : '' ?><?= $t === $bugun ? ' bugun' : '' ?>" <?= $t === $bugun ? 'id="bugun"' : '' ?><?= $tatilAd ? ' title="' . e($tatilAd) . '"' : '' ?>>
        <th class="t"><?= date('d.m.Y', strtotime($t)) ?><small><?= $tatilAd ? '🎌 ' . e($tatilAd) : GUN_ADI[$gn] ?></small></th>
        <?php foreach ($tanim['sutunlar'] as $si => $sut):
            [$g, $saat, $coklu] = $sut; $bagli = isset($sut[4]); $v = $hucre["$t|$si"] ?? '';
            $parcaG = explode(' · ', $g, 2);
            $birimAd = $parcaG[0]; $plakaAd = $parcaG[1] ?? ''; ?>
          <td data-k="<?= "$t|$si" ?>" data-etiket="<?= e("$g · $saat") ?>" data-tarih="<?= e($tarihTam) ?>" data-birim="<?= e($birimAd) ?>" data-plaka="<?= e($plakaAd) ?>" data-saat="<?= e($saat) ?>" <?php $engel = $duzenle && !$bagli ? cakisma_engelleri($sayfa, $si, $t) : []; $cak = array_intersect(explode('/', $v), array_keys($engel)); ?>class="<?= $v === BOS || $v === '' ? 'bos' : '' ?><?= $bagli ? ' bagli' : '' ?><?= $cak ? ' cakisma' : '' ?>"<?= $cak ? ' title="' . e(implode(', ', array_map(fn($k) => "$k: {$engel[$k]}", $cak))) . '"' : '' ?>><?= hucre_html($v, $coklu, in_array($sut[3], AMBULANS_BIRIM, true) ? $ambPersonel : $personel, $duzenle && !$bagli, $engel) ?></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php ob_start(); ?>
  <div id="saatOzet">
  <div class="nnot"><?= implode('<br>', array_map('e', $otoNot)) ?><?= trim((string)$meta['notlar']) !== '' ? '<br>' . nl2br(e($meta['notlar'])) : '' ?></div>
  <?php if ($ozet): ?>
  <div class="kaydir"><table class="tablo ozet-tablo">
    <tr><th>ADI SOYADI</th><th class="ekranda-h">☀️ GÜNDÜZ<br><small>12 saat</small></th><th class="ekranda-h">🌙 GECE<br><small>21:00-09:00</small></th><th class="ekranda-h">8 SAAT /<br>MESAİ</th><th class="ekranda-h">İZİN<br>(GÜN)</th><th>Ç. GEREKEN</th><th class="ekranda-h">NÖBET SAATİ<br><small>yemek molası düşülmüş</small></th><th>T. ÇALIŞILAN</th><th>F. MESAİ</th><th class="ekranda-h">HAFTALIK<br>ORT.</th></tr>
    <?php foreach ($ozet as $r): $eksik = $r['fark'] <= -$r['sinir']; ?>
    <tr><td><?= e(tr_buyuk($r['ad'])) ?><?= $r['tip'] !== 'isci' ? ' <small class="ekranda-h">(' . e(CALISMA_TURU[$r['tip']]) . ')</small>' : '' ?></td>
      <td class="ekranda-h"><?= $r['tur']['gunduz'] ?: '–' ?></td><td class="ekranda-h gece-hucre"><b><?= $r['tur']['gece'] ?: '–' ?></b></td><td class="ekranda-h"><?= $r['tur']['8'] ?> / <?= $r['tur']['mesai'] ?></td><td class="ekranda-h"><?= $r['izin'] ?: '' ?></td>
      <td><?= saat_yaz($r['gereken']) ?></td>
      <td class="ekranda-h"><?= saat_yaz($r['net']) ?> <small>(<?= ($r['fark'] > 0 ? '+' : '') . saat_yaz($r['fark']) ?>)</small></td>
      <td class="<?= $eksik ? 'fm-eksi' : '' ?>"><?= saat_yaz($r['calisilan']) ?></td>
      <td class="<?= $r['fazla'] > 0 ? 'fm-arti' : '' ?>"><?= saat_yaz($r['fazla']) ?></td>
      <td class="ekranda-h"><?= saat_yaz($r['haftalik']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <p class="mini ekranda yetkili">Hesap: İşçi (TİS) Ç. gereken = (Pazar ve resmi tatil hariç gün − izin) × 7,5 saat; memur (657) = (hafta içi gün − izin) × 8 saat. Nöbet saati: her vardiyadan 1 saat yemek molası düşülür (12 saat → 11, 8 saat → 7; mesaiye gelen sürücü 8 saat → 7). Mesai usulü çalışanın normal mesaisi gereken saati karşılar. Bir nöbetlik (11 saat) farka kadar ay içinde denkleşmiş sayılır; fazlası fazla mesai, eksiği kırmızı yazılır. Haftalık ortalama 45 saat için bilgi amaçlıdır.</p>
  <?php endif; ?>
  </div>
<?php
  // Hesap ayrıntıları (nöbet sayıları, yemek molası, haftalık ortalama, çalışma türü, hesap notları) sadece yöneticilere
  $ozetHtml = ob_get_clean();
  if (!yetki_nobet() && !izleyici()) {
      $ozetHtml = preg_replace(['#<(td|th|small) class="ekranda-h[^"]*">.*?</\1>#s', '#<p class="mini ekranda yetkili">.*?</p>#s'], '', $ozetHtml);
      $ozetHtml = preg_replace('#(<div class="nnot">)NOT: [^<]*<br>MEMUR \(657\)[^<]*(?:<br>)?#u', '$1', $ozetHtml);
  }
  echo $ozetHtml;
?>
</div>

<div class="ekranda">
<?php if ($duzenle): ?>
  <details class="kutu"><summary>İzinler (saat hesabına otomatik yansır)</summary>
    <ul class="personel"><?php foreach (all('SELECT * FROM izin ORDER BY bas DESC LIMIT 30') as $iz): ?>
      <?php $ih = izin_hesap($iz); ?><li><b><?= e($iz['kisa']) ?></b> <?= tarih($iz['bas']) ?> – <?= tarih($iz['bit']) ?> · <b><?= $ih['gun'] ?> gün</b> · işbaşı <?= tarih($ih['isbasi']) ?> <small><?= e($iz['aciklama']) ?></small>
        <form method="post" class="satir-ici" onsubmit="return confirm('İzin silinsin mi?')"><?= csrf_input() ?><input type="hidden" name="islem" value="izin_sil"><button name="id" value="<?= $iz['id'] ?>" class="sil">✕</button></form></li>
    <?php endforeach; ?></ul>
    <form method="post" class="izgara"><?= csrf_input() ?><input type="hidden" name="islem" value="izin_ekle">
      <label>Kişi<select name="kisa" required><?= secenek(array_combine(array_keys($personel), array_map(fn($k, $a) => "$k · $a", array_keys($personel), $personel)), '', true) ?></select></label>
      <label>Başlangıç<input type="date" name="bas" required></label>
      <label>Bitiş<input type="date" name="bit" required></label>
      <label>Tür<select name="aciklama"><?= secenek(['Yıllık izin' => 'Yıllık izin', 'Rapor' => 'Rapor', 'Mazeret izni' => 'Mazeret izni', 'İzin' => 'Diğer'], '') ?></select></label>
      <button class="btn">İzin ekle</button>
    </form>
  </details>
  <details class="kutu"><summary>Resmi tatiller</summary>
    <ul class="personel"><?php foreach (all('SELECT * FROM tatil WHERE tarih >= ? ORDER BY tarih LIMIT 30', [$gunler[0]]) as $t): ?>
      <li><b><?= tarih($t['tarih']) ?></b> <?= e($t['ad']) ?>
        <form method="post" class="satir-ici"><?= csrf_input() ?><input type="hidden" name="islem" value="tatil_sil"><button name="tarih" value="<?= e($t['tarih']) ?>" class="sil">✕</button></form></li>
    <?php endforeach; ?></ul>
    <form method="post" class="iki"><?= csrf_input() ?><input type="hidden" name="islem" value="tatil_ekle">
      <label>Tarih<input type="date" name="tarih" required></label><label>Adı<input name="ad" placeholder="Örn. Ramazan Bayramı"></label>
      <button class="btn">Tatil ekle</button>
    </form>
  </details>
  <details class="kutu"><summary>Ek notlar</summary>
    <form method="post"><?= csrf_input() ?><input type="hidden" name="islem" value="notlar">
      <label>Çizelgenin altına yazılacak notlar (izin ve saat notları otomatik eklenir)<textarea name="notlar" rows="3"><?= e($meta['notlar']) ?></textarea></label>
      <button class="btn">Kaydet</button>
    </form>
  </details>
  <details class="kutu" id="personel"><summary>Seçim listesindeki isimler, telefonlar ve çalışma usulü</summary>
    <ul class="personel-liste"><?php $mu = array_column(all('SELECT kisa, calisma_turu FROM personel'), 'calisma_turu', 'kisa'); $gr = array_column(all('SELECT kisa, grup FROM personel'), 'grup', 'kisa'); $tl = array_column(all('SELECT kisa, telefon FROM personel'), 'telefon', 'kisa'); foreach ($personel as $k => $ad): ?>
      <li>
        <div class="p-kim"><b><?= e($k) ?></b><span><?= e($ad) ?></span></div>
        <form method="post" class="p-tel"><?= csrf_input() ?><input type="hidden" name="islem" value="personel_tel"><input type="hidden" name="kisa" value="<?= e($k) ?>">
          <input name="telefon" type="tel" inputmode="tel" value="<?= e($tl[$k] ?? '') ?>" placeholder="05xx xxx xx xx" aria-label="Telefon"><button class="btn kucuk ikincil" title="Telefonu kaydet">✓</button></form>
        <form method="post" class="p-sec"><?= csrf_input() ?><input type="hidden" name="islem" value="calisma_turu"><input type="hidden" name="kisa" value="<?= e($k) ?>">
          <select name="tur" aria-label="Çalışma usulü" onchange="this.form.submit()"><?= secenek(CALISMA_TURU, $mu[$k] ?? 'isci') ?></select></form>
        <form method="post" class="p-sec"><?= csrf_input() ?><input type="hidden" name="islem" value="grup"><input type="hidden" name="kisa" value="<?= e($k) ?>">
          <select name="grup" aria-label="Sürücü grubu" onchange="this.form.submit()"><?= secenek(SURUCU_GRUP, $gr[$k] ?? 'ambulans') ?></select></form>
        <form method="post" class="p-sil" onsubmit="return confirm('Listeden çıkarılsın mı?')"><?= csrf_input() ?><input type="hidden" name="islem" value="personel_cikar"><button name="kisa" value="<?= e($k) ?>" class="sil" title="Listeden çıkar">✕</button></form>
      </li>
    <?php endforeach; ?></ul>
    <form method="post" class="izgara"><?= csrf_input() ?><input type="hidden" name="islem" value="personel_ekle">
      <label>Kısa ad (listede görünen)<input name="kisa" placeholder="Örn. A.YILMAZ" required></label>
      <label>Ad Soyad<input name="ad_soyad" placeholder="Ahmet Yılmaz" required></label>
      <label>Grup<select name="grup"><?= secenek(SURUCU_GRUP, 'ambulans') ?></select></label>
      <button class="btn">Ekle</button>
    </form>
  </details>
<?php endif; ?>
</div>
<?php alt();
