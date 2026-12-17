#!/bin/sh
# Membuat database dan akun database service WhatsApp [D-736, D-738]. Aman diulang; tidak pernah menghapus apa pun.
#
# Dibaca lewat stdin oleh `sh` DI DALAM container MySQL, karena init MySQL hanya berjalan di volume kosong.
# Variabel WHATSAPP_DB_* (database, akun, sandi) diambil dari berkas env service lewat --env-file;
# sandi root dari MYSQL_ROOT_PASSWORD (lokal) atau DB_ROOT_PASSWORD (staging) yang sudah ada di container.
# Argumen tambahan = nama database ekstra yang dibuat dan diberi hak ke akun yang sama (mis. database testing).
#
# Lokal (sekaligus database testing):
#   docker exec -i --env-file whatsapp-service/.env toothfairy-mysql sh -s -- toothfairy_whatsapp_testing < docker/mysql/whatsapp-database.sh
# Staging:
#   docker exec -i --env-file whatsapp-service/.env.staging toothfairy_staging-mysql-1 sh < docker/mysql/whatsapp-database.sh
#
# Nilai sandi tidak pernah ditampilkan. Langkah lengkap: project_doc/07-environments-whatsapp.md.
set -eu

fail() {
    echo "whatsapp-database: $1" >&2
    exit 1
}

# Nama hanya huruf, angka, dan garis bawah (panjang dibatasi MySQL: database 64, akun 32).
check_name() {
    case $2 in
        '' | *[!A-Za-z0-9_]*) fail "$1 kosong atau berisi karakter selain huruf, angka, dan garis bawah." ;;
    esac
    [ "${#2}" -le "$3" ] || fail "$1 lebih dari $3 karakter."
}

DATABASE=${WHATSAPP_DB_DATABASE:-}
USERNAME=${WHATSAPP_DB_USERNAME:-}
PASSWORD=${WHATSAPP_DB_PASSWORD:-}
ROOT_PASSWORD=${MYSQL_ROOT_PASSWORD:-${DB_ROOT_PASSWORD:-}}

check_name WHATSAPP_DB_DATABASE "$DATABASE" 64
check_name WHATSAPP_DB_USERNAME "$USERNAME" 32

case $PASSWORD in
    '' | *[!A-Za-z0-9]*) fail "WHATSAPP_DB_PASSWORD kosong atau berisi karakter selain huruf dan angka. Jalankan php artisan app:whatsapp-setup." ;;
esac

[ -n "$ROOT_PASSWORD" ] || fail "Sandi root MySQL tidak tersedia di container (MYSQL_ROOT_PASSWORD atau DB_ROOT_PASSWORD)."

for name in "$@"; do
    check_name "Nama database tambahan" "$name" 64
done

SQL="CREATE USER IF NOT EXISTS '$USERNAME'@'%' IDENTIFIED BY '$PASSWORD';
ALTER USER '$USERNAME'@'%' IDENTIFIED BY '$PASSWORD';"

for name in "$DATABASE" "$@"; do
    # Garis bawah di GRANT adalah pola satu karakter: di-escape agar hak tidak meluas ke database lain.
    escaped=$(printf '%s' "$name" | sed 's/_/\\_/g')
    SQL="$SQL
CREATE DATABASE IF NOT EXISTS \`$name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`$escaped\`.* TO '$USERNAME'@'%';"
done

printf '%s\n' "$SQL" | MYSQL_PWD="$ROOT_PASSWORD" mysql --batch -uroot

echo "whatsapp-database: akun $USERNAME dan database $DATABASE${*:+ $*} siap."
