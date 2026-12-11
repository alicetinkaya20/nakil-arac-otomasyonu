<?php
/**
 * Başşoföre WhatsApp mesajı. Sağlayıcı: CallMeBot (ücretsiz).
 * Kurulum: Başşoför telefonuna +34 644 59 71 67 numarasını rehbere ekler ve WhatsApp'tan
 * "I allow callmebot to send me messages" yazar; gelen apikey config.php'ye wa_apikey olarak yazılır.
 * $anahtar verilirse aynı bildirim ikinci kez gönderilmez. Hata siteyi durdurmaz.
 */
function wa_gonder(string $mesaj, ?string $anahtar = null): bool {
    if ($anahtar && val('SELECT 1 FROM bildirim_log WHERE anahtar=? AND durum=?', [$anahtar, 'gonderildi'])) return true;
    $tel = preg_replace('/\D/', '', (string)cfg('wa_telefon'));
    $key = (string)cfg('wa_apikey');
    $durum = 'ayar_yok';
    if ($tel && $key) {
        $u = 'https://api.callmebot.com/whatsapp.php?' . http_build_query(['phone' => '+' . $tel, 'text' => $mesaj, 'apikey' => $key]);
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
        $r = @file_get_contents($u, false, $ctx);
        $durum = ($r !== false && stripos($r, 'error') === false) ? 'gonderildi' : 'hata';
    }
    q('INSERT OR REPLACE INTO bildirim_log(anahtar,mesaj,durum,zaman) VALUES(?,?,?,?)',
        [$anahtar ?? ('tek-' . bin2hex(random_bytes(6))), $mesaj, $durum, date('Y-m-d H:i:s')]);
    return $durum === 'gonderildi';
}
