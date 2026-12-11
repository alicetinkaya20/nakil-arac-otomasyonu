# Nakil Şoför ve Araç Otomasyonu (PHP)

Bir hastanenin nakil ambulansı ve hizmet araçları birimi için geliştirdiğim web tabanlı yönetim paneli.
Kâğıt üzerinde tutulan araç defteri, nöbet çizelgesi ve arıza takibini tek bir mobil uyumlu panele taşır.

> Bu depodaki tüm kişi adları, plakalar, telefonlar ve kurum bilgileri **kurgusal örnek verilerdir**.

## Özellikler

- **Araç takibi:** Plaka, KM, vize / muayene / sigorta / kasko / bakım tarihleri; yaklaşan süreler için uyarı
- **Görev kaydı:** Çıkış-dönüş KM'si, eksik KM tespiti ve otomatik bildirim
- **Arıza ve servis:** Fotoğraflı arıza bildirimi, servis firması, tahmini çıkış ve gecikme takibi
- **Nöbet çizelgesi:** Aylık ambulans ve evde sağlık nöbetleri, çalışma saati özeti, yazdırılabilir A4 çıktı
- **Nöbet değişimi:** Talep → karşı taraf onayı → yönetici onayı akışı, PDF form çıktısı
- **Aylık defter kapatma** ve arşiv, raporlar, işlem logları
- **Rol tabanlı yetki:** yönetici, yardımcı, sürücü, salt-okur izleyici; izin dönemlerinde otomatik vekâlet
- **WhatsApp bildirimleri** (CallMeBot) ve her sabah cron ile hatırlatma özeti
- Bakım modu, PWA benzeri mobil arayüz, yazdırma stilleri

## Teknoloji

PHP 8 (framework'süz), SQLite (PDO), vanilla JS, CSS · Nginx + PHP-FPM, Let's Encrypt, cron

## Kurulum

```bash
cp config/config.example.php config/config.php   # gerçek değerleri buraya yaz (git'e girmez)
php -S localhost:8000 -t public                  # yerelde dene
```

Sunucu kurulumu için `deploy/07-ddh.sh` betiğine bakın (ayrı sistem kullanıcısı, PHP-FPM havuzu,
izinler, SSL ve cron otomatik kurulur). Gizli değerler sunucudaki `secrets.env` ve `config/config.php`
dosyalarında tutulur, depoda yer almaz.
