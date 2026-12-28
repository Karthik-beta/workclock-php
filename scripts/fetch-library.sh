#!/bin/sh
# SPDX-FileCopyrightText: 2026 Karthik P
# SPDX-License-Identifier: MIT
# Puts the C libraries of a workclock release, and their licence notices, where
# the package reads them. With VERIFY_ATTESTATION=1, the GitHub CLI also checks
# who built them. A new version needs new checksums in SHA256SUMS.
set -eu
cd "$(dirname "$0")/.."
version=0.6.0

root=$PWD
dir=$(mktemp -d)
trap 'rm -rf "$dir"' EXIT
sha256=sha256sum
command -v sha256sum >/dev/null || sha256="shasum -a 256"

while read -r _ archive; do
  curl -fsSL --retry 3 -o "$dir/$archive" \
    "https://github.com/Karthik-beta/workclock/releases/download/v$version/$archive"
done <scripts/SHA256SUMS
(cd "$dir" && $sha256 -c "$root/scripts/SHA256SUMS")

for archive in "$dir"/*.tar.gz; do
  if [ "${VERIFY_ATTESTATION:-}" = 1 ]; then
    gh attestation verify "$archive" --repo Karthik-beta/workclock \
      --signer-workflow Karthik-beta/workclock/.github/workflows/build.yml \
      --source-ref "refs/tags/v$version" --deny-self-hosted-runners
  fi
  tar -xzf "$archive" -C "$dir"
done

from="$dir/workclock-c-$version"

while read -r target library; do
  mkdir -p "lib/$target"
  cp "$from-$target/$library" "$from-$target/LICENSE-THIRD-PARTY.txt" "lib/$target/"
done <<'TARGETS'
x86_64-unknown-linux-gnu lib/libworkclock_ffi.so
aarch64-unknown-linux-gnu lib/libworkclock_ffi.so
aarch64-apple-darwin lib/libworkclock_ffi.dylib
x86_64-pc-windows-msvc bin/workclock_ffi.dll
TARGETS

# The standard library's notice is the same for every target.
for target in aarch64-unknown-linux-gnu aarch64-apple-darwin x86_64-pc-windows-msvc; do
  cmp "$from-x86_64-unknown-linux-gnu/LICENSE-RUST-STD.html" "$from-$target/LICENSE-RUST-STD.html"
done
cp "$from-x86_64-unknown-linux-gnu/LICENSE-RUST-STD.html" lib/
