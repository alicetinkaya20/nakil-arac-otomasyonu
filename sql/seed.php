<?php
// İlk kurulum verisi. Yönetici şifreleri config/config.php -> ilk_sifreler içinden gelir (koda yazılmaz).
function seed(PDO $db): void {
    $now = date('Y-m-d H:i:s');
    $sif = cfg('ilk_sifreler', []);
    $u = $db->prepare('INSERT INTO kullanici(ad_soyad,kullanici_adi,sifre_hash,rol,unvan,olusturma) VALUES(?,?,?,?,?,?)');
    foreach ([['Ahmet Yılmaz', 'ahmet', 'admin', 'Başşoför'], ['Mehmet Demir', 'mehmet', 'yardimci', 'Yrd. Ambulans Sürücüsü'], ['Can Kaya', 'can', 'admin', 'Ambulans Sürücüsü']] as [$ad, $k, $rol, $unvan]) {
        $u->execute([$ad, $k, password_hash($sif[$k] ?? bin2hex(random_bytes(8)), PASSWORD_DEFAULT), $rol, $unvan, $now]);
    }
    $db->prepare('UPDATE kullanici SET telefon=? WHERE kullanici_adi=?')->execute([cfg('wa_telefon', ''), 'ahmet']);

    $a = $db->prepare('INSERT INTO arac(plaka,tur,marka,model,gorev_yeri,sira,guncelleme) VALUES(?,?,?,?,?,?,?)');
    $araclar = [
        ['34 ABC 101', 'ambulans', 'Ford', 'Transit', 'Nakil Ambulansı'],
        ['34 ABC 102', 'ambulans', 'Ford', 'Transit', 'Nakil Ambulansı (2)'],
        ['34 ABC 103', 'ambulans', 'Mercedes-Benz', 'Sprinter', 'Nakil Ambulansı (1)'],
        ['34 ABC 104', 'ambulans', 'Mercedes-Benz', 'Sprinter', 'Evde Sağlık 1'],
        ['34 ABC 105', 'hizmet', 'Opel', 'Combo', 'Evde Sağlık 2'],
        ['34 ABC 106', 'hizmet', 'Ford', 'Pikap', 'Hizmet Aracı'],
        ['34 ABC 107', 'hizmet', 'Ford', 'Pikap', 'Hizmet Aracı'],
    ];
    $b = $db->prepare('INSERT INTO belge(arac_id,tur) VALUES(?,?)');
    foreach ($araclar as $i => $r) {
        $a->execute([...$r, $i, $now]);
        $id = (int)$db->lastInsertId();
        foreach (array_keys(BELGE) as $t) $b->execute([$id, $t]);
    }
    $db->exec("INSERT INTO firma(ad,telefon) VALUES('Örnek Ford Servisi','+90 500 000 00 00'),('Mercedes-Benz Yetkili Servisi','')");

    $kod = [
        'HT' => ['B.ÇELİK', 'Burak Çelik'], 'OB' => ['S.AYDIN', 'Serkan Aydın'], 'UK' => ['K.ÖZTÜRK', 'Kerem Öztürk'],
        'MI' => ['O.ARSLAN', 'Onur Arslan'], 'FI' => ['M.DEMİR', 'Mehmet Demir'], 'NK' => ['H.DOĞAN', 'Hakan Doğan'],
        'AA' => ['T.KOÇ', 'Tolga Koç'], 'IA' => ['E.ŞAHİN', 'Emre Şahin'], 'AO' => ['A.YILMAZ', 'Ahmet Yılmaz'],
        'AC' => ['C.KAYA', 'Can Kaya'], 'GD' => ['E.YILDIZ', 'Elif Yıldız'], 'MS' => ['S.KURT', 'Selim Kurt'],
    ];
    $p = $db->prepare('INSERT INTO personel(kisa,ad_soyad,sira) VALUES(?,?,?)');
    $i = 0; foreach ($kod as [$k, $ad]) $p->execute([$k, $ad, $i++]);

    // Örnek nöbet dönemi (kurgusal demo verisi)
    $amb = 'HT,OB,*,*,*,*;UK,MI,FI,NK,AA,AO;AA,AA,OB,HT,UK,AO;NK,FI,MI,UK,OB,AO;HT,OB,AA,AA,NK,AO;MI,UK,NK,FI,HT,AO/AC;AA,AA,OB,HT,*,*;NK,FI,*,*,*,*;'
         . 'HT,OB,UK,MI,IA,AO/GD;AA,IA,NK,FI,MI,AO;UK,MI,OB,HT,NK,AO/AC;FI,NK,IA,AA,OB,AO;HT,OB,MI,UK,FI,AO;AA,IA,NK,FI,*,*;MI,UK,*,*,*,*;'
         . 'OB,HT,IA,AA,MI,AO/NK;FI,NK,UK,MI,OB,AO/IA;AA,IA,HT,OB,UK,AO/FI;MI,UK,FI,NK,HT,AO;OB,HT,IA,AA,FI,AO/MI;FI,NK,UK,MI,*,*;AA,IA,*,*,*,*;'
         . 'HT,OB,NK,FI,IA,AO/UK;MI,UK,IA,AA,NK,AO/HT;OB,HT,FI,NK,MI,AO/GD;AA,IA,UK,MI,FI,AO/OB;NK,FI,OB,HT,UK,AO;MI,UK,IA,AA,*,-;HT,OB,*,*,*,-;FI,IA,UK,MI,HT,AO';
    $evd = '*,GD,*,*;AA,AC,MS,AO;UK,GD,MS,AO;OB,AC,MS,AO;NK,AC,MS,AO;HT,GD,MS,AO/AC;*,GD,*,*;*,AC,*,*;IA,AC,MS,AO/GD;MI,GD,MS,AO;NK,GD,MS,AO/AC;'
         . 'OB,GD,MS,AO;FI,AC,MS,AO;*,AC,*,*;*,AC,*,*;MI,GD,MS,AO/NK;OB,GD,MS,AO/IA;UK,GD,MS,AO/FI;HT,AC,MS,AO;FI,AC,MS,AO/MI;*,AC,*,*;*,GD,*,*;'
         . 'IA,GD,MS,AO/UK;NK,GD,MS,AO/HT;MI,AC,MS,AO/GD;FI,AC,MS,AO/OB;UK,AC,MS,AO;*,GD,*,*;*,GD,*,*;HT,AC,MS,AO';
    $donem = '2026-11';
    $gunler = donem_gunler($donem);
    $h = $db->prepare('INSERT INTO nobet_hucre(sayfa,tarih,sutun,deger) VALUES(?,?,?,?)');
    $cevir = function (string $c) use ($kod): string {
        if ($c === '*') return BOS;
        if ($c === '-') return '';
        return implode('/', array_map(fn($x) => $kod[$x][0], explode('/', $c)));
    };
    foreach (['ambulans' => $amb, 'evde' => $evd] as $sayfa => $veri) {
        foreach (explode(';', $veri) as $gi => $satir) {
            foreach (explode(',', $satir) as $si => $c) $h->execute([$sayfa, $gunler[$gi], $si, $cevir($c)]);
        }
    }
    $ozet = [['AHMET YILMAZ', '187,5', '187,5', '0'], ['EMRE ŞAHİN', '142,5', '142,5', '0'], ['KEREM ÖZTÜRK', '187,5', '187,5', '0'],
        ['BURAK ÇELİK', '187,5', '187,5', '0'], ['ONUR ARSLAN', '187,5', '187,5', '0'], ['MEHMET DEMİR', '187,5', '187,5', '0'],
        ['HAKAN DOĞAN', '172,5', '172,5', '0'], ['SERKAN AYDIN', '187,5', '187,5', '0'], ['CAN KAYA', '187,5', '187,5', '0'],
        ['ELİF YILDIZ', '187,5', '187,5', '0']];
    $not = "NOT: 25 X 7,5 = 187,5 ÇALIŞMA SAATİ.\nNOT: NÖBET ÇİZELGESİ BİRİMLER ARASI, YILLIK VE RAPOR İZİNLERİNE GÖRE DEĞİŞİKLİK GÖSTEREBİLİR.";
    $m = $db->prepare('INSERT INTO nobet_meta(donem,sayfa,notlar,ozet,guncelleme) VALUES(?,?,?,?,?)');
    $m->execute([$donem, 'ambulans', $not, json_encode($ozet, JSON_UNESCAPED_UNICODE), $now]);
    $m->execute([$donem, 'evde', '', json_encode([['SELİM KURT', '', '', '']], JSON_UNESCAPED_UNICODE), $now]);
}
