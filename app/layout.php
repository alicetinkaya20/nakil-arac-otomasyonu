<?php
function menu_listesi(): array {
    if (izleyici()) {
        return [
            'durum' => ['Durum', '🚑', 'saha'],
            'nobet' => ['Nöbet Listesi', '📅', 'saha'],
            'degisim' => ['Nöbet Değişim Formu', '🔁', 'saha'],
            'arizalar' => ['Arızalar', '🔧', 'saha'],
            'rapor' => ['Raporlar', '📊', 'yonetim'],
            'defter' => ['Defter Arşivi', '📒', 'yonetim'],
        ];
    }
    $m = [
        'durum' => ['Durum', '🚑', 'saha'],
        'ariza' => ['Arıza Bildir', '⚠️', 'saha'],
        'gorev' => ['Görev / KM', '🛣️', 'saha'],
        'nobet' => ['Nöbet Listesi', '📅', 'saha'],
        'degisim' => ['Nöbet Değişim Formu', '🔁', 'saha'],
        'arizalar' => ['Arızalar', '🔧', 'saha'],
    ];
    if ($n = degisim_bekleyen()) $m['degisim'][0] .= ' <em class="sayi">' . $n . '</em>';
    if ($n = eksik_kayit_sayisi()) $m['gorev'][0] .= ' <em class="sayi">' . $n . '</em>';
    if (yetki_vekalet()) $m['araclar'] = ['Araçlar', '🚐', 'yonetim'];
    if (yetki_rapor()) $m['rapor'] = ['Raporlar', '📊', 'yonetim'];
    if (yetki_defter()) $m['defter'] = ['Defter Kapatma', '📒', 'yonetim'];
    if (admin()) $m['kullanicilar'] = ['Kullanıcılar', '👥', 'yonetim'];
    if (yetki_log()) $m['loglar'] = ['Sistem Kayıtları', '🛡️', 'yonetim'];
    return $m;
}
/** Üst şerit: ambulans ve evde sağlık araçlarının anlık durumu (hizmet araçları hariç) */
function durum_seridi(): string {
    $a = all("SELECT plaka, gorev_yeri, durum FROM arac WHERE tur='ambulans' OR gorev_yeri LIKE 'Evde%' ORDER BY sira");
    $h = '';
    foreach ($a as $r) $h .= '<span class="s-kapsul s-' . e($r['durum']) . '"><b></b><strong>' . e($r['plaka']) . '</strong><em>' . e($r['gorev_yeri']) . '</em><i>' . e(DURUM[$r['durum']]) . '</i></span>';
    return $h;
}
function ust(string $baslik, string $aktif = ''): void {
    $u = ben();
    ?><!doctype html>
<html lang="tr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0a3d6b">
<title><?= e($baslik) ?> · DDH Nakil</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE ?>/assets/app.css?v=43">
<link rel="icon" href="<?= BASE ?>/assets/ikon.svg">
</head><body class="<?= $u ? 'girisli' : 'misafir' ?>">
<?php if ($u): $menu = menu_listesi(); $unvan = gorunen_unvan($u); $vk = vekalet_bilgi();
$acilListe = all("SELECT ad, telefon FROM firma WHERE telefon IS NOT NULL AND trim(telefon)<>'' ORDER BY id");
$telGoster = $u['telefon'] ? preg_replace('/^0(\d{3})(\d{3})(\d{2})(\d{2})$/', '0$1 $2 $3 $4', '0' . substr($u['telefon'], 3)) : ''; ?>
<header class="ust">
  <a class="logo" href="<?= url() ?>"><img src="<?= BASE ?>/assets/ikon.svg" alt="Kurum logosu"><span><small>ÖRNEK DEVLET HASTANESİ</small>NAKİL ŞOFÖR VE ARAÇ OTOMASYONU <b class="ust-beta">BETA · <?= SURUM ?></b></span></a>
  <div class="ust-sag">
    <details class="acil-menu">
      <summary class="ust-acil" title="Acil Durum ve Servis Numaraları">
        <b class="acil-nabiz"></b>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.58 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        <span class="ust-acil-yazi"><strong>Acil & Servisler</strong><small><?= count($acilListe) ?: 1 ?> numara · Tıkla ara</small></span>
        <span class="ust-acil-kisa">ACİL</span>
        <em class="kim-ok" aria-hidden="true">▾</em>
      </summary>
      <div class="acil-panel">
        <div class="acil-panel-bas">🚨 Acil Durum ve Anlaşmalı Servisler</div>
        <?php if ($acilListe): foreach ($acilListe as $af): $href = tel_href($af['telefon']); ?>
          <a class="acil-satir" href="tel:<?= e($href) ?>">
            <div><b><?= e($af['ad']) ?></b><small><?= e($af['telefon']) ?></small></div>
            <span class="acil-ara-rozet">📞 Ara</span>
          </a>
        <?php endforeach; else: ?>
          <a class="acil-satir" href="tel:<?= ACIL_TEL ?>">
            <div><b>Örnek Servis</b><small>+90 500 000 00 00</small></div>
            <span class="acil-ara-rozet">📞 Ara</span>
          </a>
        <?php endif; ?>
        <?php if (yetki_vekalet()): ?>
          <a class="acil-duzenle-link" href="<?= url('araclar') ?>#servisler">⚙️ Numaraları düzenle / ekle</a>
        <?php endif; ?>
      </div>
    </details>
    <details class="kim-menu">
      <summary class="kim">
        <i><?= e(mb_substr($u['ad_soyad'], 0, 1)) ?></i>
        <span><?= e($u['ad_soyad']) ?><small><?= e($unvan) ?></small></span>
        <em class="kim-ok" aria-hidden="true">▾</em>
      </summary>
      <div class="kim-panel">
        <div class="kim-bas">
          <b><?= e($u['ad_soyad']) ?></b>
          <small><?= e($unvan) ?></small>
          <?php if ($telGoster): ?><small><?= e($telGoster) ?></small><?php endif; ?>
        </div>
        <a href="<?= url('sifre', ['sekme' => 'profil']) ?>"><i>👤</i>Profil Ayarları</a>
        <a href="<?= url('sifre', ['sekme' => 'sifre']) ?>"><i>🔑</i>Şifre Değiştir</a>
        <a href="<?= url('degisim') ?>"><i>🔁</i>Nöbet Değişim Formu<?= ($nbk = degisim_bekleyen()) ? '<em class="sayi">' . $nbk . '</em>' : '' ?></a>
        <a href="<?= url('surum') ?>"><i>📋</i>Sürüm Notları <small class="menu-surum"><?= SURUM ?></small></a>
        <hr>
        <a href="<?= url('cikis') ?>" class="kim-cikis"><i>🚪</i>Çıkış Yap</a>
      </div>
    </details>
  </div>
</header>
<div class="serit" aria-label="Araç durumları"><div class="serit-ic" id="seritIc"><?php $s = durum_seridi(); echo $s, $s, $s, $s; ?></div></div>
<script>(function(){var e=document.getElementById('seritIc');if(e)e.style.animationDelay='-'+((Date.now()%42000)/1000).toFixed(3)+'s';})();</script>
<div class="duzen">
<nav class="yan">
  <div class="yan-baslik">OPERASYON</div>
  <?php $yonetimBaslik = false; foreach ($menu as $k => [$ad, $ik, $grp]):
    if ($grp === 'yonetim' && !$yonetimBaslik) { $yonetimBaslik = true; echo '<div class="yan-baslik yan-ayir">YÖNETİM</div>'; } ?>
    <a href="<?= url($k) ?>" class="yan-link m-<?= $k ?><?= $k === $aktif ? ' on' : '' ?>"><i class="yan-ik"><?= $ik ?></i><span class="yan-ad"><?= $ad ?></span></a>
  <?php endforeach; ?>
</nav>
<nav class="alt-menu">
  <?php foreach (array_slice($menu, 0, 4, true) as $k => [$ad, $ik]): ?><a href="<?= url($k) ?>" class="m-<?= $k ?><?= $k === $aktif ? ' on' : '' ?>"><i><?= $ik ?></i><?= $ad ?></a><?php endforeach; ?>
  <details class="daha"><summary class="<?= in_array($aktif, array_slice(array_keys($menu), 4), true) ? 'on' : '' ?>"><i>☰</i>Menü<?= degisim_bekleyen() ? '<em class="sayi">' . degisim_bekleyen() . '</em>' : '' ?></summary>
    <div class="daha-panel"><?php foreach (array_slice($menu, 4, null, true) as $k => [$ad, $ik]): ?><a href="<?= url($k) ?>" class="m-<?= $k ?><?= $k === $aktif ? ' on' : '' ?>"><i><?= $ik ?></i><?= $ad ?></a><?php endforeach; ?></div>
  </details>
</nav>
<main>
<?php if (!$u['sifre_degisti'] && $aktif !== 'sifre'): ?>
  <div class="uyari">🔒 Güvenliğiniz için ilk şifrenizi değiştirin. <a href="<?= url('sifre') ?>">Şifreyi değiştir</a></div>
<?php endif; ?>
<?php if ($vk['aktif'] && $vk['yardimci']):
    $vkSure = $vk['izin'] ? (tarih($vk['izin']['bas']) . ' – ' . tarih($vk['izin']['bit']) . ' izin süresince') : 'manuel vekâlet süresince';
    if (($u['kullanici_adi'] ?? '') === 'ahmetyilmaz'): ?>
  <div class="vekalet-bant vb-mavi ekranda">🔔 <div><b>Vekâlet Bilgilendirmesi:</b> <?= e($vkSure) ?> senin adına <b><?= e($vk['yardimci']['ad_soyad']) ?></b> yetkili olarak atandı. <a href="<?= url('kullanicilar') ?>">Yönet</a></div></div>
    <?php elseif (ben_vekil()): ?>
  <div class="vekalet-bant vb-yesil ekranda">✅ <div><b>Yetkileriniz Aktifleşmiştir:</b> Başşoför (Ahmet Yılmaz) <?= e($vkSure) ?> vekâlet yetkileriniz devrededir (Nöbet, Değişim Onayı, Arızalar, Araçlar ve Raporlar).</div></div>
<?php endif; endif; ?>
<?php else: ?>
<div class="giris-zemin">
<main>
<?php endif; ?>
<?php if ($f = flash()): ?><div class="flash <?= e($f[1]) ?>"><?= e($f[0]) ?></div><?php endif;
}
function alt(): void { ?>
</main>
</div>
<footer class="alt">Örnek Devlet Hastanesi · Nakil ve Hizmet Araçları · <?php if (ben()): ?><a class="alt-surum" href="<?= url('surum') ?>">BETA <?= SURUM ?> · Sürüm Notları</a><?php else: ?><span class="alt-surum">BETA <?= SURUM ?></span><?php endif; ?></footer>
<script src="<?= BASE ?>/assets/app.js?v=41"></script>
</body></html><?php }

function rozet(string $durum): string {
    return '<span class="rozet d-' . e($durum) . '"><b></b>' . e(DURUM[$durum] ?? $durum) . '</span>';
}
function secenek(array $liste, $secili, bool $bos = false): string {
    $h = $bos ? '<option value="">— Seçin —</option>' : '';
    foreach ($liste as $k => $v) $h .= '<option value="' . e($k) . '"' . ((string)$k === (string)$secili ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h;
}
/** Ford → Kardeş Oto, Mercedes → Mercedes-Benz yetkili servis */
function servis_adi(string $marka): string { return stripos($marka, 'ford') !== false ? 'Örnek Ford Servisi' : (stripos($marka, 'mercedes') !== false ? 'Mercedes-Benz yetkili servisi' : 'yetkili servis'); }

/**
 * Aracın vize, muayene, sigorta, kasko ve bakım uyarıları: [seviye (kirmizi|turuncu|gri), metin]
 * Bitti / 30 gün içinde bitiyor / bakım KM'si 1.000 km içinde. Tarihi girilmemiş belgeler sadece yöneticiye gri uyarı olur.
 */
function arac_uyarilari(array $a, bool $eksikleriGoster = false): array {
    static $belgeler;
    if ($belgeler === null) { $belgeler = []; foreach (all('SELECT * FROM belge') as $b) $belgeler[$b['arac_id']][$b['tur']] = $b; }
    $bugun = date('Y-m-d'); $u = []; $eksik = [];
    foreach (BELGE as $tur => $ad) {
        $b = $belgeler[$a['id']][$tur] ?? null;
        if (!empty($b['son_tarih'])) {
            $k = (int)floor((strtotime($b['son_tarih']) - strtotime($bugun)) / 86400);
            if ($k < 0) $u[] = ['kirmizi', "$ad BİTTİ (" . tarih($b['son_tarih']) . ')'];
            elseif ($k === 0) $u[] = ['kirmizi', "$ad BUGÜN bitiyor"];
            elseif ($k <= 30) $u[] = [$k <= 7 ? 'kirmizi' : 'turuncu', "$ad bitmek üzere: $k gün kaldı (" . tarih($b['son_tarih']) . ')'];
        } elseif ($eksikleriGoster) $eksik[] = $ad;
    }
    // Bakım sadece KM ile takip edilir: tekrar bakıma gideceği KM'ye 1.000 km kala uyarı
    $bk = $belgeler[$a['id']]['bakim'] ?? null;
    if (!empty($bk['hedef_km'])) {
        $kalan = (int)$bk['hedef_km'] - (int)$a['guncel_km'];
        if ($kalan <= 0) $u[] = ['kirmizi', 'Bakım KM\'si geçti (' . sayi($bk['hedef_km']) . ' km), bakıma gitmeli'];
        elseif ($kalan <= 1000) $u[] = ['turuncu', 'Bakım yaklaştı: ' . sayi($kalan) . ' km kaldı'];
    } elseif ($eksikleriGoster) $eksik[] = 'Bakım KM';
    if ($eksik) $u[] = ['gri', 'Girilmemiş: ' . implode(', ', $eksik)];
    return $u;
}
function bakim_bilgisi(int $aracId): array {
    $b = one("SELECT hedef_km FROM belge WHERE arac_id=? AND tur='bakim'", [$aracId]) ?: [];
    return ['tarih' => '', 'km' => (int)($b['hedef_km'] ?? 0)];
}
function arac_listesi(): array { return array_column(all("SELECT id, plaka || ' · ' || COALESCE(gorev_yeri, marka) AS ad FROM arac ORDER BY sira"), 'ad', 'id'); }
