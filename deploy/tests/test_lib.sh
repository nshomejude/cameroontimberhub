#!/usr/bin/env bash
# Run: bash deploy/tests/test_lib.sh
cd "$(dirname "${BASH_SOURCE[0]}")" && source ../lib.sh
fail=0
eq() { if [[ "$2" == "$3" ]]; then echo "ok   $1"; else echo "FAIL $1: expected '$3' got '$2'"; fail=1; fi; }
ok() { if "${@:2}"; then echo "ok   $1"; else echo "FAIL $1"; fail=1; fi; }
no() { if "${@:2}"; then echo "FAIL $1"; fail=1; else echo "ok   $1"; fi; }

eq version-from-comm "$(fpm_version_from_name php-fpm8.3)" 8.3
eq version-from-master "$(fpm_version_from_name 'php-fpm: master process (/etc/php/8.4/fpm/php-fpm.conf)')" 8.4
no version-garbage fpm_version_from_name nginx
eq unit "$(fpm_unit_for_version 8.3)" php8.3-fpm
no unit-bad fpm_unit_for_version "8.3; rm"
eq bin "$(php_bin_for_version 8.4)" /usr/bin/php8.4
conf='server {
  listen 443 ssl;
  location ~ \.php$ {
    # fastcgi_pass 127.0.0.1:9999;
    fastcgi_pass 127.0.0.1:18001;
  }
}'
t="$(fastcgi_target_from_conf <<<"$conf")"
eq target "$t" "127.0.0.1:18001"
eq port "$(port_from_target "$t")" 18001
no port-unix port_from_target unix:/run/php/x.sock
ss='State  Recv-Q Send-Q Local Address:Port Peer Address:Port Process
LISTEN 0 511 127.0.0.1:18001 0.0.0.0:* users:(("php-fpm8.3",pid=1,fd=8),("php-fpm8.3",pid=2,fd=8))
LISTEN 0 511 127.0.0.1:118001 0.0.0.0:* users:(("php-fpm8.4",pid=3,fd=8))'
eq proc "$(process_for_port 18001 <<<"$ss")" php-fpm8.3
eq proc-none "$(process_for_port 5555 <<<"$ss")" ""
ok gte-eq version_gte 8.3 8.3
ok gte-gt version_gte 8.4.1 8.3
no gte-lt version_gte 8.3.30 8.4.1
ok gte-minor version_gte 8.10 8.9
eq php-filter "$(printf 'a.php\nb.js\nc/d.php\n' | filter_php_files | tr '\n' ' ')" "a.php c/d.php "
ok composer-changed composer_changed $'app/x.php\ncomposer.lock'
no composer-unchanged composer_changed $'app/composer.lock.php\nvendor/composer.json'
exit $fail
