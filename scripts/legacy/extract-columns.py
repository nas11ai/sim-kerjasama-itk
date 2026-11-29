#!/usr/bin/env python3
"""Ekstrak nama tabel dan kolom dari dump SQL v1 menjadi berkas PHP.

Pakai: python3 -I scripts/legacy/extract-columns.py <dump.sql> > tests/Fixtures/legacy/columns.php

Hanya nama tabel dan kolom yang dibaca dari blok CREATE TABLE. Baris data
dan nilai apa pun tidak pernah dicetak.
"""
import re
import sys

CREATE = re.compile(r"^CREATE TABLE `([^`]+)` \($")
COLUMN = re.compile(r"^\s+`([^`]+)` ")


def main(path):
    tables = {}
    current = None
    with open(path, encoding="utf-8", errors="replace") as dump:
        for line in dump:
            if current is None:
                m = CREATE.match(line)
                if m:
                    current = m.group(1)
                    tables[current] = []
                continue
            if line.startswith(")"):
                current = None
                continue
            m = COLUMN.match(line)
            if m:
                tables[current].append(m.group(1))

    out = ["<?php", "", "// Dihasilkan oleh scripts/legacy/extract-columns.py. Hanya nama tabel dan kolom.", "", "return ["]
    for table, columns in tables.items():
        cols = ", ".join("'" + c + "'" for c in columns)
        out.append("    '" + table + "' => [" + cols + "],")
    out.append("];")
    sys.stdout.write("\n".join(out) + "\n")


if __name__ == "__main__":
    main(sys.argv[1])
