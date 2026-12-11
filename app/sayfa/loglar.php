<?php
log_gerek();
$filtreler = [
    'onemli' => '⚡ Önemli İşlemler',
    'hepsi' => '📋 Tüm Tıklama ve İşlemler',
    'giris' => '🔑 Giriş / Çıkışlar',
    'degisim' => '🔁 Nöbet & Değişim Talepleri',
    'sayfa' => '👁️ Sayfa Gezinmeleri',
];
$filtre = isset($filtreler[$_GET['f'] ?? '']) ? $_GET['f'] : 'onemli';
$kul = (int)($_GET['k'] ?? 0);

$w = ['1=1']; $p = [];
if ($kul > 0) { $w[] = 'l.kullanici_id = ?'; $p[] = $kul; }
if ($filtre === 'onemli') $w[] = "l.islem NOT LIKE 'Sayfaya geçti:%'";
elseif ($filtre === 'giris') $w[] = "(l.islem LIKE 'Sisteme giriş%' OR l.islem LIKE 'Sistemden çıkış%' OR l.islem LIKE 'Yeni üye%')";
elseif ($filtre === 'degisim') $w[] = "(l.islem LIKE 'Nöbet değişim%' OR l.islem LIKE 'Nöbet %')";
elseif ($filtre === 'sayfa') $w[] = "l.islem LIKE 'Sayfaya geçti:%'";

$kayitlar = all('SELECT l.id, l.islem, l.zaman, k.ad_soyad, k.unvan FROM islem_log l LEFT JOIN kullanici k ON k.id=l.kullanici_id WHERE ' . implode(' AND ', $w) . ' ORDER BY l.id DESC LIMIT 120', $p);
$kullanicilar = array_column(all('SELECT id, ad_soyad FROM kullanici ORDER BY ad_soyad'), 'ad_soyad', 'id');
$sonId = $kayitlar ? (int)$kayitlar[0]['id'] : 0;
$bugun = date('Y-m-d');

function log_rozet(string $m): array {
    if (str_starts_with($m, 'Sisteme giriş')) return ['🟢', 'yesil', 'Giriş'];
    if (str_starts_with($m, 'Sistemden çıkış')) return ['⚪', 'gri', 'Çıkış'];
    if (str_contains($m, 'geri çekti') || str_contains($m, 'reddetti') || str_contains($m, 'silindi')) return ['🔴', 'kirmizi', 'İptal / Ret'];
    if (str_starts_with($m, 'Nöbet değişim')) return ['🔁', 'turkuaz', 'Nöbet Değişim'];
    if (str_starts_with($m, 'Arıza')) return ['⚠️', 'turuncu', 'Arıza'];
    if (str_starts_with($m, 'Görev') || str_starts_with($m, 'Mazot') || str_starts_with($m, 'Eksik')) return ['🛣️', 'mavi', 'Görev / KM'];
    if (str_starts_with($m, 'Defter')) return ['📒', 'mor', 'Defter'];
    if (str_starts_with($m, 'Nöbet ') || str_starts_with($m, 'İzin')) return ['📅', 'mor', 'Nöbet'];
    if (str_starts_with($m, 'Sayfaya geçti:')) return ['🔎', 'gri', 'Gezinme'];
    return ['⚙️', 'mavi', 'İşlem'];
}
ust('Sistem Kayıtları', 'loglar');
?>
<div class="log-ust">
  <div>
    <h1 style="margin:0">🛡️ Sistem Hareket Kayıtları</h1>
    <p class="mini" style="margin:.25rem 0 0">Giriş-çıkışlar, nöbet değişim talepleri/iptalleri, KM kayıtları ve sayfa gezinmeleri anlık izlenir.</p>
  </div>
  <span class="canli-etiket" id="logDurum"><b></b>CANLI İZLEME</span>
</div>

<form class="filtre" method="get">
  <input type="hidden" name="p" value="loglar">
  <div class="sekme">
    <?php foreach ($filtreler as $fk => $fad): ?>
      <a href="<?= e(url('loglar', array_filter(['f' => $fk, 'k' => $kul ?: null]))) ?>" class="<?= $fk === $filtre ? 'on' : '' ?>"><?= e($fad) ?></a>
    <?php endforeach; ?>
  </div>
  <input type="hidden" name="f" value="<?= e($filtre) ?>">
  <select name="k" onchange="this.form.submit()">
    <option value="">Tüm kullanıcılar</option>
    <?= secenek($kullanicilar, $kul ?: '') ?>
  </select>
</form>

<section class="kutu log-kutu" id="logListe" data-son="<?= $sonId ?>" data-api="<?= e(url('api', ['t' => 'log', 'f' => $filtre, 'k' => $kul])) ?>">
  <?php if (!$kayitlar): ?>
    <p class="mini orta" id="logBos">Bu filtrede henüz kayıt bulunmuyor.</p>
  <?php endif; ?>
  <div class="log-satirlar" id="logSatirlar">
    <?php foreach ($kayitlar as $r):
      [$ik, $renk, $kat] = log_rozet($r['islem']);
      $z = substr($r['zaman'], 0, 10) === $bugun ? 'Bugün ' . date('H:i:s', strtotime($r['zaman'])) : date('d.m.Y H:i:s', strtotime($r['zaman'])); ?>
      <div class="log-satir lr-<?= $renk ?>" data-id="<?= (int)$r['id'] ?>">
        <span class="log-ik"><?= $ik ?></span>
        <div class="log-govde">
          <div class="log-kim"><b><?= e($r['ad_soyad'] ?: 'Sistem') ?></b> <small><?= e(gorunen_unvan_metin($r['unvan'] ?? '')) ?></small> <span class="log-kat lk-<?= $renk ?>"><?= e($kat) ?></span></div>
          <div class="log-islem"><?= e($r['islem']) ?></div>
        </div>
        <time class="log-zaman"><?= e($z) ?></time>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php alt();
