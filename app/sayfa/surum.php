<?php
giris_gerek();
$surumler = [
    [
        'surum' => 'v1.0',
        'etiket' => 'BETA · İlk Yayın',
        'tarih' => '28.11.2026',
        'maddeler' => [
            'Anlık Araç Durum Ekranı ve üst bantta kapsül görünümünde canlı araç durum şeridi devreye alındı.',
            'Günün nöbetçi sürücülerini tek ekranda görme ve doğrudan telefonla arama özelliği eklendi.',
            'Fotoğraflı arıza bildirimi (otomatik boyut küçültme) ve servis giriş/çıkış takip ekranı oluşturuldu.',
            'Görev / KM ve bağımsız mazot kayıt sistemi; unutulan KM farkları için otomatik eksik kayıt takibi kuruldu.',
            'Ambulans ve Evde Sağlık birimleri için anlık senkronize olan aylık nöbet çizelgesi ve A4 yazdırma düzeni hazırlandı.',
            'Karşılıklı sürücü kabulü ve Başşoför onaylı elektronik Nöbet Değişim sistemi ve resmi A4 değişim formu eklendi.',
            'Vize, muayene, trafik sigortası, kasko tarihleri ve KM bazlı periyodik bakım uyarıları aktif edildi.',
            'Dönemsel araç, yakıt ve arıza özetlerini içeren kurumsal raporlama, araç bazlı filtreleme ve resmi A4 yazdırma düzeni eklendi.',
            'Başşoför izin dönemlerinde otomatik devreye giren vekâlet sistemi ve Üst Yönetim (Hastane Yöneticisi / Başhekim Yardımcısı) izleme yetkileri tanımlandı.',
        ],
    ],
];
ust('Sürüm Notları', 'surum');
?>
<div class="dar" style="max-width:680px">
  <section class="kutu beta-kutu">
    <div class="surum-rozet"><span>BETA SÜRÜM</span><b><?= SURUM ?></b></div>
    <h1 style="margin:.6rem 0 .4rem">📋 Sürüm Notları ve Bilgilendirme</h1>
    <p style="margin:0;color:#33475b;font-size:.92rem">DDH Nakil Şoför ve Araç Otomasyonu şu anda <b>Beta (test ve saha geri bildirimi)</b> sürecindedir. Sahadaki kullanım deneyimine ve geri bildirimlere göre sistem düzenli olarak iyileştirilmektedir.</p>
  </section>

  <?php foreach ($surumler as $s): ?>
  <article class="kutu surum-kart">
    <header class="surum-bas">
      <div><b><?= e($s['surum']) ?></b> <span class="etiket e-turuncu"><?= e($s['etiket']) ?></span></div>
      <small><?= e($s['tarih']) ?></small>
    </header>
    <ul class="surum-liste">
      <?php foreach ($s['maddeler'] as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
    </ul>
  </article>
  <?php endforeach; ?>
</div>
<?php alt();
