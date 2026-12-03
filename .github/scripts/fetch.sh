#!/usr/bin/env bash
# fetch.sh <url> <sha256> <target>: downloads a release asset and refuses it unless the checksum matches.
set -euo pipefail

url=$1
sha256=$2
target=$3

curl -fsSL --retry 3 -o "$target" "$url"
echo "${sha256}  ${target}" | sha256sum --check --strict -
