#!/usr/bin/env bash
#
# Offsite backup uploader for Cameroon Timber Hub.
#
# Takes the newest local backup set written by deploy/backup.sh
# (cth-db-<stamp>.dump, cth-files-<stamp>.tar.gz, optional
# cth-signing-key-<stamp>.json) and uploads it to an S3-compatible bucket,
# verifies each object, then prunes remote objects older than N days.
#
# INERT BY DEFAULT: if the env file below does not exist, the script prints a
# notice and exits 0 without touching anything. Create the file to enable it.
#
# Env file (root-only: chown timberhub:timberhub, chmod 600; never commit it).
# Default path /etc/cth/backup-offsite.env, override with BACKUP_OFFSITE_ENV_FILE.
# It is parsed as plain KEY=value lines (not sourced as shell). Keys:
#   BACKUP_S3_ENDPOINT        e.g. https://s3.eu-central-1.example.com  (required)
#   BACKUP_S3_BUCKET          bucket name                               (required)
#   BACKUP_S3_ACCESS_KEY      access key id                             (required)
#   BACKUP_S3_SECRET_KEY      secret access key                         (required)
#   BACKUP_S3_REGION          default "auto"
#   BACKUP_S3_PREFIX          key prefix inside the bucket, default "cth"
#   BACKUP_S3_RETENTION_DAYS  prune remote objects older than this, default 30
#   BACKUP_S3_TOOL            "rclone" (default if installed) or "aws"
#   BACKUP_ALERT_EMAIL        optional; failure mail via mail/sendmail
#   BACKUP_DIR                local backups, default /home/timberhub/backups
#
# Exit codes: 0 ok (or inert), 1 failure (logged to stderr and optionally
# mailed). Cron runs it after deploy/backup.sh (02:00), e.g. at 02:30, with
# MAILTO set so a non-zero exit is also mailed by cron itself.
set -euo pipefail

ENV_FILE="${BACKUP_OFFSITE_ENV_FILE:-/etc/cth/backup-offsite.env}"
LOG_PREFIX="[$(date -Is)] backup-offsite:"

if [ ! -f "${ENV_FILE}" ]; then
  echo "${LOG_PREFIX} ${ENV_FILE} not found - offsite backup disabled (inert). Exiting 0."
  exit 0
fi

# Refuse a group/world-readable credentials file.
perm="$(stat -c '%a' "${ENV_FILE}" 2>/dev/null || echo 600)"
case "${perm}" in
  600|400) ;;
  *) echo "${LOG_PREFIX} ${ENV_FILE} has mode ${perm}; must be 600 or 400" >&2; exit 1 ;;
esac

# Parse KEY=value lines for the keys we know; no shell evaluation.
envf() {
  grep -E "^$1=" "${ENV_FILE}" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'\$//" || true
}
ENDPOINT="$(envf BACKUP_S3_ENDPOINT)"
BUCKET="$(envf BACKUP_S3_BUCKET)"
ACCESS_KEY="$(envf BACKUP_S3_ACCESS_KEY)"
SECRET_KEY="$(envf BACKUP_S3_SECRET_KEY)"
REGION="$(envf BACKUP_S3_REGION)"; REGION="${REGION:-auto}"
PREFIX="$(envf BACKUP_S3_PREFIX)"; PREFIX="${PREFIX:-cth}"
RETENTION="$(envf BACKUP_S3_RETENTION_DAYS)"; RETENTION="${RETENTION:-30}"
TOOL="$(envf BACKUP_S3_TOOL)"
ALERT_EMAIL="$(envf BACKUP_ALERT_EMAIL)"
BACKUP_DIR="$(envf BACKUP_DIR)"; BACKUP_DIR="${BACKUP_DIR:-/home/timberhub/backups}"

if [ -z "${TOOL}" ]; then
  if command -v rclone >/dev/null 2>&1; then TOOL=rclone; else TOOL=aws; fi
fi

alert() {
  local msg="$1"
  echo "${LOG_PREFIX} FAILED: ${msg}" >&2
  if [ -n "${ALERT_EMAIL}" ]; then
    local subject="[CTH] offsite backup FAILED on $(hostname)"
    if command -v mail >/dev/null 2>&1; then
      printf '%s\n' "${msg}" | mail -s "${subject}" "${ALERT_EMAIL}" || true
    elif command -v sendmail >/dev/null 2>&1; then
      printf 'To: %s\nSubject: %s\n\n%s\n' "${ALERT_EMAIL}" "${subject}" "${msg}" | sendmail -t || true
    fi
  fi
}
fail() { alert "$1"; trap - ERR; exit 1; }
trap 'alert "unexpected error at line ${LINENO}"' ERR

[ -n "${ENDPOINT}" ] || fail "BACKUP_S3_ENDPOINT missing in ${ENV_FILE}"
[ -n "${BUCKET}" ] || fail "BACKUP_S3_BUCKET missing in ${ENV_FILE}"
[ -n "${ACCESS_KEY}" ] || fail "BACKUP_S3_ACCESS_KEY missing in ${ENV_FILE}"
[ -n "${SECRET_KEY}" ] || fail "BACKUP_S3_SECRET_KEY missing in ${ENV_FILE}"
command -v "${TOOL}" >/dev/null 2>&1 || fail "${TOOL} is not installed"
case "${RETENTION}" in ''|*[!0-9]*) fail "BACKUP_S3_RETENTION_DAYS must be an integer" ;; esac

# Newest DB dump defines the set; the files archive and key share its stamp.
DB_FILE="$(ls -1t "${BACKUP_DIR}"/cth-db-*.dump 2>/dev/null | head -n1 || true)"
[ -n "${DB_FILE}" ] || fail "no cth-db-*.dump in ${BACKUP_DIR} (did deploy/backup.sh run?)"
STAMP="$(basename "${DB_FILE}" .dump)"; STAMP="${STAMP#cth-db-}"
FILES_FILE="${BACKUP_DIR}/cth-files-${STAMP}.tar.gz"
KEY_FILE="${BACKUP_DIR}/cth-signing-key-${STAMP}.json"
[ -s "${DB_FILE}" ] || fail "${DB_FILE} is empty"
[ -s "${FILES_FILE}" ] || fail "${FILES_FILE} missing or empty"
# A set older than 26h means local backup.sh stalled: alert instead of silently re-uploading it.
if [ -n "$(find "${DB_FILE}" -mmin +1560 2>/dev/null)" ]; then
  fail "newest local backup (${STAMP}) is older than 26h - deploy/backup.sh is not running"
fi

SET=("${DB_FILE}" "${FILES_FILE}")
if [ -s "${KEY_FILE}" ]; then SET+=("${KEY_FILE}"); fi

export AWS_ACCESS_KEY_ID="${ACCESS_KEY}" AWS_SECRET_ACCESS_KEY="${SECRET_KEY}" AWS_DEFAULT_REGION="${REGION}"
export RCLONE_CONFIG_CTHOFF_TYPE=s3 RCLONE_CONFIG_CTHOFF_PROVIDER=Other \
  RCLONE_CONFIG_CTHOFF_ENDPOINT="${ENDPOINT}" RCLONE_CONFIG_CTHOFF_REGION="${REGION}" \
  RCLONE_CONFIG_CTHOFF_ACCESS_KEY_ID="${ACCESS_KEY}" RCLONE_CONFIG_CTHOFF_SECRET_ACCESS_KEY="${SECRET_KEY}"
RC_DEST="CTHOFF:${BUCKET}/${PREFIX}"

echo "${LOG_PREFIX} uploading set ${STAMP} via ${TOOL} to ${BUCKET}/${PREFIX}/"

for f in "${SET[@]}"; do
  name="$(basename "${f}")"
  local_size="$(stat -c '%s' "${f}")"
  remote_size=""
  if [ "${TOOL}" = "rclone" ]; then
    rclone copyto "${f}" "${RC_DEST}/${name}" --checksum --s3-no-check-bucket \
      || fail "upload of ${name} failed"
    # Verify: hash compare where the backend supports it, else size.
    rclone check "${BACKUP_DIR}" "${RC_DEST}" --one-way --include "/${name}" >/dev/null 2>&1 \
      || fail "verification (rclone check) failed for ${name}"
    remote_size="$(rclone lsjson "${RC_DEST}/${name}" 2>/dev/null | grep -o '"Size":[0-9]*' | head -n1 | cut -d: -f2 || true)"
  else
    aws --endpoint-url "${ENDPOINT}" s3 cp "${f}" "s3://${BUCKET}/${PREFIX}/${name}" --only-show-errors \
      || fail "upload of ${name} failed"
    remote_size="$(aws --endpoint-url "${ENDPOINT}" s3api head-object --bucket "${BUCKET}" --key "${PREFIX}/${name}" \
      --query ContentLength --output text 2>/dev/null || true)"
  fi
  [ "${remote_size}" = "${local_size}" ] \
    || fail "size mismatch for ${name}: local ${local_size}, remote ${remote_size:-unknown}"
  echo "${LOG_PREFIX} ok ${name} (${local_size} bytes, verified)"
done

# Prune only after the new set verified.
echo "${LOG_PREFIX} pruning remote objects older than ${RETENTION} days"
if [ "${TOOL}" = "rclone" ]; then
  rclone delete "${RC_DEST}" --min-age "${RETENTION}d" --include 'cth-*' \
    || fail "remote prune failed"
else
  cutoff="$(date -u -d "-${RETENTION} days" +%Y-%m-%dT%H:%M:%SZ)"
  old_keys="$(aws --endpoint-url "${ENDPOINT}" s3api list-objects-v2 --bucket "${BUCKET}" --prefix "${PREFIX}/cth-" \
    --query "Contents[?LastModified<'${cutoff}'].Key" --output text 2>/dev/null | tr '\t' '\n' | grep -v '^None$' || true)"
  for key in ${old_keys}; do
    aws --endpoint-url "${ENDPOINT}" s3 rm "s3://${BUCKET}/${key}" --only-show-errors || fail "prune of ${key} failed"
  done
fi

echo "${LOG_PREFIX} done set=${STAMP}"
