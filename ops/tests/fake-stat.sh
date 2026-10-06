#!/usr/bin/env bash
# Fake `stat -c %a` for tests: prints the contents of "<file>.mode" (NTFS-safe).
cat "$1.mode"
