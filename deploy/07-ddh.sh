#!/usr/bin/env bash
# DDH Nakil Şoför ve Araç Otomasyonu -> https://(www.)example.com/ddh/
# Tekrar çalıştırılabilir. config/config.php ve storage/ (veritabanı + fotoğraflar) korunur.
set -euo pipefail
D=/root/deploy
source $D/secrets.env   # DDH_YONETICI1, DDH_YARDIMCI, DDH_YONETICI2 (ilk şifreler)
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')

# Sözdizimi hatalı PHP dosyası varsa yayına alma (site bozulmasın)
for f in $(find $D/ddh -name '*.php'); do php -l "$f" >/dev/null || { echo "PHP HATASI: $f"; exit 1; }; done

id ddh >/dev/null 2>&1 || useradd --system --no-create-home --shell /usr/sbin/nologin ddh
mkdir -p /srv/ddh/storage /srv/ddh/config
rsync -a --delete --exclude config/config.php --exclude storage/ --exclude '*.md' $D/ddh/ /srv/ddh/

if [ ! -f /srv/ddh/config/config.php ]; then
  PEP=$(openssl rand -hex 32) A="${DDH_YONETICI1:-}" F="${DDH_YARDIMCI:-}" L="${DDH_YONETICI2:-}" php -r '
    file_put_contents("/srv/ddh/config/config.php", "<?php\nreturn " . var_export([
      "base" => "/ddh", "tc_pepper" => getenv("PEP"),
      "ilk_sifreler" => ["ahmet" => getenv("A"), "mehmet" => getenv("F"), "can" => getenv("L")],
      "wa_telefon" => "", "wa_apikey" => ""], true) . ";\n");'
fi

chown -R root:ddh /srv/ddh && chmod -R u=rwX,g=rX,o= /srv/ddh
chmod o+x /srv/ddh && chmod -R o+rX /srv/ddh/public          # nginx (www-data) sadece public/ okur
chown -R ddh:ddh /srv/ddh/storage && chmod -R u=rwX,g=rwX,o= /srv/ddh/storage
chmod 640 /srv/ddh/config/config.php

cat > /etc/php/$PHPV/fpm/pool.d/ddh.conf <<EOF
[ddh]
user = ddh
group = ddh
listen = /run/php/ddh.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 4
pm.process_idle_timeout = 30s
php_admin_value[memory_limit] = 128M
php_admin_value[upload_max_filesize] = 16M
php_admin_value[post_max_size] = 20M
php_admin_value[expose_php] = Off
php_admin_value[session.save_path] = /srv/ddh/storage
php_admin_value[session.gc_maxlifetime] = 43200
EOF
systemctl reload php$PHPV-fpm

# SSL: sertifika webroot ile alınır (nginx dosyasına dokunmaz); alan adları bu sunucuyu gösteriyorsa eklenir
IP=$(curl -fs4 https://api.ipify.org || true)
DOMS=""
for d in example.com www.example.com; do
  [ "$(dig +short A $d | tail -n1)" = "$IP" ] && DOMS="$DOMS -d $d"
done
LIVE=/etc/letsencrypt/live/example.com/fullchain.pem
EKSIK=0
for d in $(echo $DOMS | sed 's/-d //g'); do
  [ -f $LIVE ] && openssl x509 -in $LIVE -noout -text | grep -q "DNS:$d\b" || EKSIK=1
done
if [ -n "$DOMS" ] && [ $EKSIK = 1 ]; then
  certbot certonly --webroot -w /srv/site --non-interactive --agree-tos --expand --cert-name example.com $DOMS || echo "SSL alınamadı"
fi
# nginx: depodaki dosya her zaman geçerlidir (sunucuda elle değiştirilmez)
CONF=/etc/nginx/sites-available/example.com
# Bakım sayfası (panelden "Bakıma Al" deyince /srv/bakim/ddh.on oluşur, nginx bu sayfayı gösterir)
mkdir -p /srv/bakim && chmod 755 /srv/bakim
[ -f $D/nginx/bakim-ddh.html ] && install -m 644 $D/nginx/bakim-ddh.html /srv/bakim/ddh.html
cp $D/nginx/example.com.conf $CONF
ln -sf $CONF /etc/nginx/sites-enabled/example.com
nginx -t && systemctl reload nginx

# İlk açılış: veritabanını oluştur (şema + başlangıç verisi)
sudo -u ddh php -r 'chdir("/srv/ddh"); $_SERVER["REMOTE_ADDR"]="kurulum"; session_save_path("/srv/ddh/storage"); require "/srv/ddh/app/boot.php"; echo "Araç: ", val("SELECT COUNT(*) FROM arac"), "\n";'

echo '0 8 * * * ddh php /srv/ddh/cron/bildirim.php >> /srv/ddh/storage/bildirim.log 2>&1' > /etc/cron.d/ddh-bildirim
echo "DDH OK"
