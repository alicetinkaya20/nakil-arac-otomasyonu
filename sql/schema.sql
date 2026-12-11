CREATE TABLE kullanici (
  id INTEGER PRIMARY KEY,
  ad_soyad TEXT NOT NULL,
  kullanici_adi TEXT UNIQUE,
  tc_hash TEXT UNIQUE,
  sifre_hash TEXT NOT NULL,
  rol TEXT NOT NULL DEFAULT 'uye',
  unvan TEXT,
  telefon TEXT,
  aktif INTEGER NOT NULL DEFAULT 1,
  sifre_degisti INTEGER NOT NULL DEFAULT 0,
  olusturma TEXT, son_giris TEXT
);
CREATE TABLE arac (
  id INTEGER PRIMARY KEY,
  plaka TEXT UNIQUE NOT NULL,
  tur TEXT NOT NULL,
  marka TEXT, model TEXT, gorev_yeri TEXT,
  durum TEXT NOT NULL DEFAULT 'aktif',
  durum_not TEXT,
  guncel_km INTEGER NOT NULL DEFAULT 0,
  sira INTEGER DEFAULT 0,
  guncelleme TEXT
);
CREATE TABLE firma (id INTEGER PRIMARY KEY, ad TEXT NOT NULL, telefon TEXT);
CREATE TABLE belge (
  id INTEGER PRIMARY KEY,
  arac_id INTEGER NOT NULL REFERENCES arac(id),
  tur TEXT NOT NULL,
  son_tarih TEXT, hedef_km INTEGER, notlar TEXT,
  UNIQUE(arac_id, tur)
);
CREATE TABLE ariza (
  id INTEGER PRIMARY KEY,
  arac_id INTEGER NOT NULL REFERENCES arac(id),
  bildiren_id INTEGER REFERENCES kullanici(id),
  km INTEGER, aciklama TEXT NOT NULL, foto TEXT,
  firma_id INTEGER REFERENCES firma(id),
  kayit_no TEXT, servise_giris TEXT, tahmini_cikis TEXT, gercek_cikis TEXT,
  durum TEXT NOT NULL DEFAULT 'acik',
  maliyet REAL DEFAULT 0, yonetici_not TEXT,
  olusturma TEXT NOT NULL
);
CREATE INDEX ix_ariza_arac ON ariza(arac_id, olusturma);
CREATE TABLE gorev (
  id INTEGER PRIMARY KEY,
  arac_id INTEGER NOT NULL REFERENCES arac(id),
  sofor_id INTEGER REFERENCES kullanici(id),
  tarih TEXT NOT NULL,
  cikis_km INTEGER NOT NULL, donus_km INTEGER NOT NULL,
  yakit_litre REAL DEFAULT 0, yakit_tutar REAL DEFAULT 0,
  aciklama TEXT, olusturma TEXT
);
CREATE INDEX ix_gorev_arac ON gorev(arac_id, tarih);
CREATE TABLE personel (id INTEGER PRIMARY KEY, kisa TEXT UNIQUE NOT NULL, ad_soyad TEXT NOT NULL, sira INTEGER DEFAULT 0, aktif INTEGER DEFAULT 1);
CREATE TABLE nobet_hucre (
  sayfa TEXT NOT NULL, tarih TEXT NOT NULL, sutun INTEGER NOT NULL, deger TEXT,
  PRIMARY KEY (sayfa, tarih, sutun)
);
CREATE TABLE nobet_meta (
  donem TEXT NOT NULL, sayfa TEXT NOT NULL,
  notlar TEXT, ozet TEXT,
  surum INTEGER NOT NULL DEFAULT 1, guncelleyen TEXT, guncelleme TEXT,
  PRIMARY KEY (donem, sayfa)
);
CREATE TABLE giris_deneme (ip TEXT, zaman INTEGER);
CREATE TABLE bildirim_log (id INTEGER PRIMARY KEY, anahtar TEXT UNIQUE, mesaj TEXT, durum TEXT, zaman TEXT);
CREATE TABLE islem_log (id INTEGER PRIMARY KEY, kullanici_id INTEGER, islem TEXT, zaman TEXT);
