#!/usr/bin/env bash
# Pure helpers for deploy/release.sh. No side effects; safe to source in tests.

# "php-fpm8.3" / "php-fpm: master process (/etc/php/8.3/fpm/php-fpm.conf)" -> "8.3"
fpm_version_from_name() {
  local s="$1"
  if [[ "$s" =~ php-fpm([0-9]+\.[0-9]+) ]]; then echo "${BASH_REMATCH[1]}"; return 0; fi
  if [[ "$s" =~ /php/([0-9]+\.[0-9]+)/fpm ]]; then echo "${BASH_REMATCH[1]}"; return 0; fi
  return 1
}

# "8.3" -> "php8.3-fpm"
fpm_unit_for_version() { [[ "$1" =~ ^[0-9]+\.[0-9]+$ ]] || return 1; echo "php$1-fpm"; }

# "8.3" -> "/usr/bin/php8.3"
php_bin_for_version() { [[ "$1" =~ ^[0-9]+\.[0-9]+$ ]] || return 1; echo "/usr/bin/php$1"; }

# stdin: nginx conf text. stdout: first non-commented fastcgi_pass target.
fastcgi_target_from_conf() {
  sed -n 's/^[[:space:]]*fastcgi_pass[[:space:]]\+\([^;[:space:]]\+\)[[:space:]]*;.*/\1/p' | head -n1
}

# "127.0.0.1:18001" -> "18001"; anything else (unix socket) -> failure
port_from_target() { [[ "$1" =~ :([0-9]+)$ ]] && echo "${BASH_REMATCH[1]}"; }

# args: port; stdin: `ss -ltnp` output. stdout: process name listening on that port.
process_for_port() {
  local port="$1"
  awk -v p=":$port" '$4 ~ (p "$") {print}' | sed -n 's/.*users:(("\([^"]*\)".*/\1/p' | head -n1
}

# version_gte A B -> success when A >= B (dotted numeric versions)
version_gte() { [[ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | head -n1)" == "$2" ]]; }

# stdin: file list. stdout: only *.php entries.
filter_php_files() { grep -E '\.php$' || true; }

# composer_changed "<file list>" -> success if root composer.json/lock present
composer_changed() { grep -Eq '^composer\.(json|lock)$' <<<"$1"; }
